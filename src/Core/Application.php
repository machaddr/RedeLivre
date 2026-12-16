<?php

namespace RedeLivre\Core;

use PDO;
use RedeLivre\Database\Connection;
use RedeLivre\Http\Request;
use RedeLivre\Http\Response;
use RedeLivre\Http\Router;
use RedeLivre\Security\AuthManager;
use RedeLivre\Security\ApiRateLimiter;
use RedeLivre\Security\ApiTokenGuard;
use RedeLivre\Security\CsrfTokenManager;
use RedeLivre\Security\LoginThrottler;
use RedeLivre\Security\PasswordHasher;
use RedeLivre\Security\SessionManager;
use RedeLivre\Support\AuditLogger;
use RedeLivre\Models\InstanceBanRepository;
use RedeLivre\Models\InstanceSettingsRepository;
use RedeLivre\Support\Timezones;
use RedeLivre\Support\Translator;
use RedeLivre\Support\View;
use Throwable;
use RedeLivre\Models\ApiTokenRepository;
use RedeLivre\Models\UserRepository;

final class Application
{
    private static ?self $instance = null;

    private array $config;
    private PDO $pdo;
    private SessionManager $sessionManager;
    private CsrfTokenManager $csrfTokenManager;
    private LoginThrottler $loginThrottler;
    private AuditLogger $auditLogger;
    private AuthManager $authManager;
    private View $view;
    private Router $router;
    private PasswordHasher $passwordHasher;
    private ApiTokenGuard $apiTokenGuard;
    private ApiRateLimiter $apiRateLimiter;
    private Translator $translator;
    private InstanceSettingsRepository $instanceSettings;
    private InstanceBanRepository $instanceBans;

    public function __construct(array $config)
    {
        $this->config = $config;
        self::$instance = $this;

        $defaultTimezone = $config['app']['default_timezone'] ?? 'UTC';
        if (!is_string($defaultTimezone) || !Timezones::isValid($defaultTimezone)) {
            $defaultTimezone = 'UTC';
        }
        date_default_timezone_set($defaultTimezone);
        if (!empty($config['app']['debug'])) {
            error_reporting(E_ALL);
            ini_set('display_errors', '1');
        } else {
            error_reporting(E_ALL & ~E_NOTICE);
            ini_set('display_errors', '0');
        }

        $this->pdo = Connection::make($config['database']);

        $sessionName = $config['security']['session_name'] ?? 'rede_session';
        $sessionPathConfig = $config['security']['session_path'] ?? base_path('storage/sessions');
        $sessionPath = is_string($sessionPathConfig) && $sessionPathConfig !== '' ? $sessionPathConfig : null;
        $csrfTokenName = $config['security']['csrf_token_name'] ?? '_rede_csrf';
        $maxAttempts = (int)($config['security']['max_login_attempts'] ?? 5);
        $window = (int)($config['security']['login_attempt_window_seconds'] ?? 900);

        $https = parse_url((string)($config['app']['base_url'] ?? ''), PHP_URL_SCHEME) === 'https';
        $this->sessionManager = new SessionManager($sessionName, $sessionPath, $https);
        $this->sessionManager->start();
        $this->csrfTokenManager = new CsrfTokenManager($this->sessionManager, $csrfTokenName);
        $this->auditLogger = new AuditLogger($this->pdo);
        $this->loginThrottler = new LoginThrottler($this->pdo, $maxAttempts, $window);
        $this->passwordHasher = new PasswordHasher($config['security']['password_algo'] ?? PASSWORD_DEFAULT, $config['security']);
        $this->view = new View(base_path('src/Views'));
        $this->router = new Router();
        $this->instanceSettings = new InstanceSettingsRepository($this->pdo);
        $this->instanceBans = new InstanceBanRepository($this->pdo);
        $this->authManager = new AuthManager($this->pdo, $this->sessionManager, $this->loginThrottler, $this->auditLogger, $this->passwordHasher, $this->instanceBans);
        $this->translator = $this->bootstrapTranslator($config);
        $this->applyConfiguredTimezone($defaultTimezone);

        $apiConfig = $config['api'] ?? [];
        $tokenSecret = $this->resolveApiTokenSecret((string)($apiConfig['token_secret'] ?? ''));
        $tokenTtl = (int)($apiConfig['token_ttl_hours'] ?? 720);
        $maxTokens = (int)($apiConfig['max_tokens_per_user'] ?? 5);
        $rateLimit = (int)($apiConfig['requests_per_minute'] ?? 120);
        $rateStorage = $apiConfig['rate_limit_storage'] ?? base_path('storage/cache/api_rate');
        if (!is_string($rateStorage) || $rateStorage === '') {
            $rateStorage = base_path('storage/cache/api_rate');
        }

        $apiTokenRepository = new ApiTokenRepository($this->pdo);
        $this->apiRateLimiter = new ApiRateLimiter($rateStorage);
        $this->apiTokenGuard = new ApiTokenGuard(
            $apiTokenRepository,
            new UserRepository($this->pdo),
            $this->instanceBans,
            $this->apiRateLimiter,
            $tokenSecret,
            $tokenTtl,
            $maxTokens,
            $rateLimit
        );
    }

    public static function getInstance(): self
    {
        if (!self::$instance) {
            throw new \RuntimeException('Application has not been bootstrapped.');
        }
        return self::$instance;
    }

    public function config(string $key, mixed $default = null): mixed
    {
        $segments = explode('.', $key);
        $value = $this->config;
        foreach ($segments as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }
            $value = $value[$segment];
        }
        return $value;
    }

    public function db(): PDO
    {
        return $this->pdo;
    }

    public function session(): SessionManager
    {
        return $this->sessionManager;
    }

    public function csrf(): CsrfTokenManager
    {
        return $this->csrfTokenManager;
    }

    public function auth(): AuthManager
    {
        return $this->authManager;
    }

    public function passwords(): PasswordHasher
    {
        return $this->passwordHasher;
    }

    public function loginThrottler(): LoginThrottler
    {
        return $this->loginThrottler;
    }

    public function view(): View
    {
        return $this->view;
    }

    public function router(): Router
    {
        return $this->router;
    }

    public function audit(): AuditLogger
    {
        return $this->auditLogger;
    }

    public function apiTokens(): ApiTokenGuard
    {
        return $this->apiTokenGuard;
    }

    public function translator(): Translator
    {
        return $this->translator;
    }

    public function instanceSettings(): InstanceSettingsRepository
    {
        return $this->instanceSettings;
    }

    public function instanceBans(): InstanceBanRepository
    {
        return $this->instanceBans;
    }

    public function run(): void
    {
        try {
            $request = new Request();
            if ($this->instanceBans->isIpBanned($request->ip())) {
                $message = ['error' => 'Access from this IP address has been banned.'];
                if ($request->wantsJson() || str_starts_with($request->path(), '/api')) {
                    Response::json($message, 403)->send();
                } else {
                    Response::make('<h1>Access blocked</h1><p>Access from this IP address has been banned.</p>', 403)
                        ->header('Content-Type', 'text/html; charset=UTF-8')
                        ->send();
                }
                return;
            }
            if ($this->tryServeUploadedAsset($request)) {
                return;
            }
            $configuredTimezone = $this->instanceSettings()->get('instance_timezone', $this->config('app.default_timezone', 'UTC'));
            if (!is_string($configuredTimezone) || !Timezones::isValid($configuredTimezone)) {
                $configuredTimezone = 'UTC';
            }
            $activeTimezone = $configuredTimezone;
            $user = $this->auth()->user();
            if ($user && !empty($user['timezone']) && Timezones::isValid((string)$user['timezone'])) {
                $activeTimezone = (string)$user['timezone'];
            }
            date_default_timezone_set($activeTimezone);
            $guestLocale = $this->session()->get('guest_locale');
            $resolvedLocale = $this->translator->instanceLocale();
            if ($user && !empty($user['locale']) && $this->translator->hasLocale($user['locale'])) {
                $resolvedLocale = $user['locale'];
            } elseif (!$user && $this->translator->hasLocale($guestLocale)) {
                $resolvedLocale = $guestLocale;
            } else {
                $headerLocale = $this->translator->resolveFromHeader($request->header('Accept-Language'));
                if ($headerLocale) {
                    $resolvedLocale = $headerLocale;
                }
            }
            $this->translator->setLocale($resolvedLocale);
            $response = $this->router->dispatch($request);
            \RedeLivre\Live\LiveUpdates::signal($this->config('live', []), $request->method());
            if (!$response instanceof Response) {
                $response = Response::make((string)$response);
            }
            $response->send();
        } catch (Throwable $exception) {
            $this->handleException($exception);
        }
    }

    private function bootstrapTranslator(array $config): Translator
    {
        $supported = $config['app']['supported_locales'] ?? ['en' => 'English'];
        if (!is_array($supported) || empty($supported)) {
            $supported = ['en' => 'English'];
        }
        $fallback = (string)($config['app']['default_locale'] ?? 'en');
        if ($fallback === '') {
            $fallback = 'en';
        }
        $instanceLocale = $this->instanceSettings->get('instance_locale', $fallback) ?? $fallback;
        return new Translator($supported, $instanceLocale, $fallback, base_path('lang'));
    }

    /**
     * Serve uploaded images directly when the web server forwards the request to PHP.
     * This keeps profile and post images working even without dedicated static file handling.
     */
    private function tryServeUploadedAsset(Request $request): bool
    {
        $path = ltrim($request->path(), '/');
        if (!str_starts_with($path, 'uploads/')) {
            return false;
        }

        $uploadsRoot = base_path('public/uploads');
        $fullPath = base_path('public/' . $path);
        $realRoot = realpath($uploadsRoot) ?: $uploadsRoot;
        $realPath = realpath($fullPath);

        if (!$realPath || !is_file($realPath)) {
            return false;
        }

        if (!str_starts_with($realPath, rtrim($realRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR)) {
            return false;
        }

        $mime = mime_content_type($realPath) ?: 'application/octet-stream';
        http_response_code(200);
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string)filesize($realPath));
        header('Cache-Control: public, max-age=86400');
        readfile($realPath);
        return true;
    }

    private function resolveApiTokenSecret(string $candidate): string
    {
        $normalized = trim($candidate);
        if ($normalized !== '' && strlen($normalized) >= 32 && !str_contains($normalized, 'CHANGE_ME')) {
            return $normalized;
        }

        $fallbackPieces = [
            trim((string)($this->config['federation']['shared_secret'] ?? '')),
            trim((string)($this->config['app']['base_url'] ?? '')),
            trim((string)($this->config['security']['session_name'] ?? '')),
        ];

        $fallback = implode('|', array_filter($fallbackPieces, static fn ($piece) => $piece !== ''));
        if ($fallback === '') {
            $fallback = base_path() . '|' . php_uname();
        }

        return hash('sha3-512', $fallback);
    }

    private function handleException(Throwable $exception): void
    {
        $this->auditLogger->log($this->auth()->id(), 'app.exception', [
            'message' => $exception->getMessage(),
        ]);

        if (!empty($this->config['app']['debug'])) {
            http_response_code(500);
            echo '<pre>' . e($exception->getMessage()) . "\n" . e($exception->getTraceAsString()) . '</pre>';
            return;
        }

        http_response_code(500);
        echo $this->view->render('errors/500', ['message' => 'Unexpected server error.']);
    }

    private function applyConfiguredTimezone(string $fallback): void
    {
        $resolved = $this->instanceSettings->get('instance_timezone', $fallback) ?? $fallback;
        if (!is_string($resolved) || !Timezones::isValid($resolved)) {
            $resolved = $fallback;
        }
        date_default_timezone_set($resolved);
    }
}
