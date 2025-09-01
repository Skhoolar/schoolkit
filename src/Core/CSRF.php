<?php

declare(strict_types=1);

namespace Skhoolar\SchoolKit\Core;

use RuntimeException;

class CSRF
{
    private const TOKEN_LENGTH = 32;
    private const TOKEN_LIFETIME = 3600; // 1 hour
    private array $config;

    public function __construct(array $config = [])
    {
        $this->config = $config;
        
        // Only start sessions for web requests, not CLI
        if (php_sapi_name() !== 'cli' && session_status() === PHP_SESSION_NONE) {
            if (headers_sent()) {
                // Headers already sent - skip session for this request
                return;
            }
            if (!session_start()) {
                throw new RuntimeException('Failed to start session for CSRF protection');
            }
        }
    }

    public function token(): string
    {
        // For CLI mode or when sessions aren't available, return a dummy token
        if (php_sapi_name() === 'cli' || session_status() === PHP_SESSION_NONE) {
            return bin2hex(random_bytes(self::TOKEN_LENGTH));
        }
        
        $this->cleanExpiredTokens();

        $token = bin2hex(random_bytes(self::TOKEN_LENGTH));
        $timestamp = time();

        if (!isset($_SESSION['_csrf_tokens'])) {
            $_SESSION['_csrf_tokens'] = [];
        }

        $_SESSION['_csrf_tokens'][$token] = $timestamp;

        return $token;
    }

    public function verify(string $token): bool
    {
        if (!isset($_SESSION['_csrf_tokens'])) {
            return false;
        }

        if (!isset($_SESSION['_csrf_tokens'][$token])) {
            return false;
        }

        $timestamp = $_SESSION['_csrf_tokens'][$token];
        
        if (time() - $timestamp > self::TOKEN_LIFETIME) {
            unset($_SESSION['_csrf_tokens'][$token]);
            return false;
        }

        unset($_SESSION['_csrf_tokens'][$token]);
        return true;
    }

    public function verifyAndKeep(string $token): bool
    {
        if (!isset($_SESSION['_csrf_tokens'])) {
            return false;
        }

        if (!isset($_SESSION['_csrf_tokens'][$token])) {
            return false;
        }

        $timestamp = $_SESSION['_csrf_tokens'][$token];
        
        if (time() - $timestamp > self::TOKEN_LIFETIME) {
            unset($_SESSION['_csrf_tokens'][$token]);
            return false;
        }

        return true;
    }

    public function getTokenFromRequest(): ?string
    {
        if (isset($_POST['_token'])) {
            return $_POST['_token'];
        }

        if (isset($_GET['_token'])) {
            return $_GET['_token'];
        }

        $headers = function_exists('getallheaders') ? (getallheaders() ?: []) : [];
        $headers = array_change_key_case($headers, CASE_LOWER);
        
        if (isset($headers['x-csrf-token'])) {
            return $headers['x-csrf-token'];
        }

        if (isset($headers['x-xsrf-token'])) {
            return $headers['x-xsrf-token'];
        }

        return null;
    }

    public function validateRequest(): bool
    {
        $token = $this->getTokenFromRequest();
        
        if ($token === null) {
            return false;
        }

        return $this->verify($token);
    }

    public function generateField(): string
    {
        $token = $this->token();
        return '<input type="hidden" name="_token" value="' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '">';
    }

    public function generateMetaTag(): string
    {
        $token = $this->token();
        return '<meta name="csrf-token" content="' . htmlspecialchars($token, ENT_QUOTES, 'UTF-8') . '">';
    }

    private function cleanExpiredTokens(): void
    {
        if (!isset($_SESSION['_csrf_tokens'])) {
            return;
        }

        $currentTime = time();
        $expiredTokens = [];

        foreach ($_SESSION['_csrf_tokens'] as $token => $timestamp) {
            if ($currentTime - $timestamp > self::TOKEN_LIFETIME) {
                $expiredTokens[] = $token;
            }
        }

        foreach ($expiredTokens as $token) {
            unset($_SESSION['_csrf_tokens'][$token]);
        }
    }

    public function clearTokens(): void
    {
        if (isset($_SESSION['_csrf_tokens'])) {
            unset($_SESSION['_csrf_tokens']);
        }
    }

    public function getActiveTokenCount(): int
    {
        $this->cleanExpiredTokens();
        return isset($_SESSION['_csrf_tokens']) ? count($_SESSION['_csrf_tokens']) : 0;
    }

    public function requireValidFromGlobals(): void
    {
        $headers = function_exists('getallheaders') ? (getallheaders() ?: []) : [];
        $headers = array_change_key_case($headers, CASE_LOWER);
        $token = $_POST['csrf_token'] ?? $_POST['_token'] ?? $headers['x-csrf-token'] ?? $headers['x-xsrf-token'] ?? null;
        if (!$this->verifyAndKeep((string)($token ?? ''))) {
            throw new \RuntimeException('Invalid CSRF token');
        }
    }
}