<?php

declare(strict_types=1);

namespace RedeLivre\Live;

use RedeLivre\Database\Connection;
use RedeLivre\Models\NotificationRepository;
use Workerman\Connection\TcpConnection;
use Workerman\Timer;
use Workerman\Worker;

/**
 * Single-host relay. A burst of writes triggers one pass over active accounts.
 * A socket never receives content, user IDs, counts or API credentials.
 */
final class UpdateHub
{
    /** @var array<int, array<int, TcpConnection>> */
    private array $clients = [];
    private array $snapshots = [];
    private array $pending = [];
    private string $version = '';

    public function __construct(private array $settings, private array $database)
    {
    }

    public function attach(Worker $worker): void
    {
        $worker->onConnect = static function (TcpConnection $connection): void {
            $connection->maxPackageSize = 4096;
            $connection->context->expires = time() + 8;
        };
        $worker->onMessage = function (TcpConnection $connection, string $ticket): void {
            $user = LiveUpdates::verify($ticket, $this->settings);
            if (!$user || isset($connection->context->user)) {
                $connection->close();
                return;
            }
            $connection->context->user = $user;
            $connection->context->expires = (int)explode('.', $ticket)[1];
            $this->clients[$user][$connection->id] = $connection;
            $this->pending[$user] = true;
            $connection->send('ready');
        };
        $worker->onClose = function (TcpConnection $connection): void {
            $user = $connection->context->user ?? null;
            if ($user === null) {
                return;
            }
            unset($this->clients[$user][$connection->id]);
            if (empty($this->clients[$user])) {
                unset($this->clients[$user], $this->snapshots[$user], $this->pending[$user]);
            }
        };
        $worker->onWorkerStart = function () use ($worker): void {
            Timer::add(0.25, $this->tick(...));
            Timer::add(5, static function () use ($worker): void {
                foreach ($worker->connections as $connection) {
                    if ($connection->context->expires <= time()) {
                        $connection->close();
                    }
                }
            });
            Timer::add(25, function (): void {
                // Reconcile changes made by CLI jobs and keep idle proxies alive.
                foreach ($this->clients as $user => $connections) {
                    $this->pending[$user] = true;
                    foreach ($connections as $connection) {
                        $connection->send('heartbeat');
                    }
                }
            });
        };
    }

    private function tick(): void
    {
        if (!$this->clients) {
            return;
        }
        $version = (string)@file_get_contents($this->settings['marker']);
        if ($version !== $this->version) {
            $this->version = $version;
            $this->pending += array_fill_keys(array_keys($this->clients), true);
        }
        if (!$this->pending) {
            return;
        }

        try {
            $pdo = Connection::make($this->database);
            $notifications = new NotificationRepository($pdo);
            $chats = $pdo->prepare(
                'SELECT cp.chat_id, (SELECT MAX(id) FROM chat_messages WHERE chat_id = cp.chat_id) AS latest
                 FROM chat_participants cp WHERE cp.user_id = ? ORDER BY cp.chat_id'
            );
            // Block changes must reach an open chat even when no messages arrive.
            $blocks = $pdo->prepare(
                'SELECT id FROM user_blocks WHERE blocker_id = ? OR blocked_user_id = ? ORDER BY id'
            );
            // Bound work per tick and share snapshots across tabs and devices.
            foreach (array_slice(array_keys($this->pending), 0, 20) as $user) {
                unset($this->pending[$user]);
                $chats->execute([$user]);
                $blocks->execute([$user, $user]);
                $snapshot = [
                    'chat' => [$chats->fetchAll(\PDO::FETCH_KEY_PAIR), $blocks->fetchAll(\PDO::FETCH_COLUMN)],
                    'notifications' => $notifications->unreadCounts($user),
                ];
                foreach ($snapshot as $event => $value) {
                    if (($this->snapshots[$user][$event] ?? null) !== $value) {
                        foreach ($this->clients[$user] as $connection) {
                            $connection->send($event);
                        }
                    }
                }
                $this->snapshots[$user] = $snapshot;
            }
        } catch (\Throwable $error) {
            Connection::disconnect();
            error_log('Live synchronization failed: ' . $error->getMessage());
            $this->pending = [];
            // HTTP polling covers transient database failures.
            foreach ($this->clients as $connections) {
                foreach ($connections as $connection) {
                    $connection->close();
                }
            }
        }
    }
}
