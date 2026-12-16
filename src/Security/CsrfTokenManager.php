<?php

namespace RedeLivre\Security;

use RuntimeException;

final class CsrfTokenManager
{
    private SessionManager $session;
    private string $tokenName;

    public function __construct(SessionManager $session, string $tokenName)
    {
        $this->session = $session;
        $this->tokenName = $tokenName;
    }

    public function getOrCreateToken(): string
    {
        $this->session->start();
        $token = $this->session->get('_csrf_' . $this->tokenName);
        if (!$token) {
            $token = bin2hex(random_bytes(64));
            $this->session->set('_csrf_' . $this->tokenName, $token);
        }
        return $token;
    }

    public function validateRequest(array $source): bool
    {
        $this->session->start();
        $token = $source[$this->tokenName] ?? null;
        if (!is_string($token)) {
            return false;
        }
        $sessionToken = $this->session->get('_csrf_' . $this->tokenName);
        if (!$sessionToken) {
            return false;
        }
        $isValid = hash_equals($sessionToken, $token);
        if ($isValid) {
            // Rotate token after successful validation to limit replay.
            $this->session->set('_csrf_' . $this->tokenName, bin2hex(random_bytes(64)));
        }
        return $isValid;
    }

    public function enforce(array $source): void
    {
        if (!$this->validateRequest($source)) {
            throw new RuntimeException('Invalid or missing CSRF token.');
        }
    }
}
