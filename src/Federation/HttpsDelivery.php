<?php

declare(strict_types=1);

namespace RedeLivre\Federation;

use RuntimeException;

/** The operator names one peer. Never follow URLs supplied in a peer's response. */
final class HttpsDelivery
{
    private array $addresses = [];

    public static function validDomain(string $domain): bool
    {
        return strlen($domain) <= 100 && str_contains($domain, '.') && !str_ends_with($domain, '.')
            && filter_var($domain, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            && !filter_var($domain, FILTER_VALIDATE_IP);
    }

    public function __invoke(string $domain, array $headers, string $json): void
    {
        if (!self::validDomain($domain)) throw new RuntimeException('Check the peer hostname.');
        $address = $this->addresses[$domain] ??= $this->resolve($domain);
        $client = curl_init("https://$domain/federation/inbox");
        $body = '';
        curl_setopt_array($client, [
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => $json,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROXY => '',
            CURLOPT_RESOLVE => ["$domain:443:$address"],
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_WRITEFUNCTION => static function ($handle, string $data) use (&$body): int {
                if (strlen($body) + strlen($data) > 16384) return 0;
                $body .= $data;
                return strlen($data);
            },
        ]);
        if (!curl_exec($client) || curl_getinfo($client, CURLINFO_RESPONSE_CODE) !== 200
            || (json_decode($body, true)['status'] ?? '') !== 'accepted') {
            throw new RuntimeException('No confirmation from peer. The next run will retry this event.');
        }
    }

    private function resolve(string $domain): string
    {
        foreach (gethostbynamel($domain) ?: [] as $address) {
            if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE)) return $address;
        }
        throw new RuntimeException('Peer needs a public IPv4 address.');
    }
}
