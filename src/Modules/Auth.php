<?php

declare(strict_types=1);

namespace Skhoolar\SchoolKit\Modules;

use InvalidArgumentException;
use RuntimeException;
use DateTime;
use DateInterval;
use Skhoolar\SchoolKit\Core\DB;
use Skhoolar\SchoolKit\Core\Events;
use Skhoolar\SchoolKit\Core\CSRF;
use Skhoolar\SchoolKit\Core\Validate;

class Auth
{
    private $db;
    private $events;
    private $csrf;
    private array $config;
    private const REMEMBER_TOKEN_LENGTH = 32;
    private const PASSWORD_RESET_TOKEN_LENGTH = 64;
    private const EMAIL_VERIFY_TOKEN_LENGTH = 64;
    private const MAX_LOGIN_ATTEMPTS = 5;
    private const THROTTLE_WINDOW_MINUTES = 15;

    public function __construct($db, $events, $csrf, array $config = [])
    {
        $this->db = $db;
        $this->events = $events;
        $this->csrf = $csrf;
        $this->config = $config;
        
        // Only start sessions for web requests, not CLI
        if (php_sapi_name() !== 'cli' && session_status() === PHP_SESSION_NONE) {
            if (!headers_sent()) {
                $this->initializeSession();
                if (!session_start()) {
                    throw new RuntimeException('Failed to start session for authentication');
                }
            }
        }
    }

    public function register(array $data): int
    {
        // SECURITY FIX: Enforce CSRF protection on registration
        if (!$this->isCommandLine() && !$this->config['skip_csrf'] ?? false) {
            $this->csrf->requireValidFromGlobals();
        }

        $validated = Validate::validate($data, [
            'email' => 'required|email|max:190',
            'password' => 'required|string|min:8',
            'first_name' => 'required|string|min:1|max:100',
            'last_name' => 'required|string|min:1|max:100',
            'role' => 'in:admin,staff,guardian,student'
        ]);

        // Check if email already exists
        $existingUser = $this->db->get('users', ['email' => $validated['email']]);
        if ($existingUser) {
            throw new InvalidArgumentException('Email address is already registered');
        }

        $passwordHash = password_hash($validated['password'], PASSWORD_ARGON2ID);

        $userData = [
            'email' => $validated['email'],
            'pass_hash' => $passwordHash,
            'first_name' => $validated['first_name'],
            'last_name' => $validated['last_name'],
            'role' => $validated['role'] ?? 'staff',
            'is_active' => 1,
            'created_at' => date('Y-m-d H:i:s')
        ];

        $userId = $this->db->insert('users', $userData);

        $this->events->emit('Auth.UserRegistered', [
            'user_id' => $userId,
            'email' => $validated['email'],
            'role' => $userData['role']
        ]);

        return $userId;
    }

    public function login(string $email, string $password, bool $remember = false): bool
    {
        // SECURITY FIX: Enforce CSRF protection on login
        if (!$this->isCommandLine() && !$this->config['skip_csrf'] ?? false) {
            $this->csrf->requireValidFromGlobals();
        }

        Validate::validate(['email' => $email], ['email' => 'required|email']);

        if (empty($password)) {
            throw new InvalidArgumentException('Password is required');
        }

        $ip = $this->getClientIp();

        // Check throttling
        if ($this->isThrottled($email, $ip)) {
            $this->logAttempt($email, $ip, false);
            throw new RuntimeException('Too many failed login attempts. Please try again later.');
        }

        $user = $this->db->get('users', ['email' => $email]);
        
        if (!$user || !$user['is_active']) {
            $this->logAttempt($email, $ip, false);
            return false;
        }

        // Verify password
        if (!password_verify($password, $user['pass_hash'])) {
            $this->logAttempt($email, $ip, false);
            return false;
        }

        // Check if password needs rehashing
        if (password_needs_rehash($user['pass_hash'], PASSWORD_ARGON2ID)) {
            $newHash = password_hash($password, PASSWORD_ARGON2ID);
            $this->db->update('users', ['pass_hash' => $newHash], ['id' => $user['id']]);
        }

        // Successful login
        $this->logAttempt($email, $ip, true);
        $this->startSession($user);

        if ($remember) {
            $this->createRememberToken($user['id']);
        }

        $this->events->emit('Auth.UserLoggedIn', [
            'user_id' => $user['id'],
            'email' => $user['email'],
            'remember' => $remember
        ]);

        return true;
    }

    public function logout(): void
    {
        $userId = $_SESSION['auth_user_id'] ?? null;

        // Clear remember token if exists
        if (isset($_COOKIE['remember_token'])) {
            $this->clearRememberToken($_COOKIE['remember_token']);
            // SECURITY FIX: Use secure cookie settings matching createRememberToken()
            setcookie('remember_token', '', [
                'expires' => time() - 3600,
                'path' => '/',
                'secure' => isset($_SERVER['HTTPS']),
                'httponly' => true,
                'samesite' => 'Strict'
            ]);
        }

        // Clear session
        $_SESSION = [];
        session_destroy();

        if ($userId) {
            $this->events->emit('Auth.UserLoggedOut', ['user_id' => $userId]);
        }
    }

    public function check(): bool
    {
        // Check session first
        if (isset($_SESSION['auth_user_id']) && isset($_SESSION['auth_user_email'])) {
            $user = $this->db->get('users', [
                'id' => $_SESSION['auth_user_id'],
                'email' => $_SESSION['auth_user_email']
            ]);
            
            if ($user && $user['is_active']) {
                return true;
            } else {
                // Invalid session, clear it
                unset($_SESSION['auth_user_id'], $_SESSION['auth_user_email'], $_SESSION['auth_user_role']);
            }
        }

        // Check remember token
        if (isset($_COOKIE['remember_token']) && !empty($_COOKIE['remember_token'])) {
            return $this->loginFromRememberToken($_COOKIE['remember_token']);
        }

        return false;
    }

    public function user(): ?array
    {
        if (!$this->check()) {
            return null;
        }

        $user = $this->db->get('users', ['id' => $_SESSION['auth_user_id']]);
        
        if (!$user) {
            return null;
        }

        // Remove sensitive data
        unset($user['pass_hash']);
        
        return $user;
    }

    public function hasRole(string $role): bool
    {
        if (!$this->check()) {
            return false;
        }

        $validRoles = ['admin', 'staff', 'guardian', 'student'];
        if (!in_array($role, $validRoles)) {
            throw new InvalidArgumentException("Invalid role: {$role}");
        }

        return $_SESSION['auth_user_role'] === $role;
    }

    public function requireRole(string $role): void
    {
        if (!$this->hasRole($role)) {
            throw new RuntimeException("Access denied. Required role: {$role}");
        }
    }

    public function beginPasswordReset(string $email): ?string
    {
        Validate::validate(['email' => $email], ['email' => 'required|email']);

        $user = $this->db->get('users', ['email' => $email]);
        
        if (!$user || !$user['is_active']) {
            // Don't reveal whether email exists
            return null;
        }

        // Clear existing reset tokens
        $this->db->delete('auth_tokens', [
            'user_id' => $user['id'],
            'type' => 'password_reset'
        ]);

        $token = bin2hex(random_bytes(self::PASSWORD_RESET_TOKEN_LENGTH));
        $hashedToken = hash('sha256', $token);
        
        $expiresAt = new DateTime();
        $expiresAt->add(new DateInterval('PT1H')); // 1 hour

        $this->db->insert('auth_tokens', [
            'user_id' => $user['id'],
            'type' => 'password_reset',
            'selector' => substr($token, 0, 12),
            'validator_hash' => $hashedToken,
            'expires_at' => $expiresAt->format('Y-m-d H:i:s')
        ]);

        $this->events->emit('Auth.PasswordResetRequested', [
            'user_id' => $user['id'],
            'email' => $user['email'],
            'token' => $token
        ]);

        return $token;
    }

    public function completePasswordReset(string $token, string $newPassword): bool
    {
        // SECURITY FIX: Enforce CSRF protection on password reset completion
        if (!$this->isCommandLine() && !$this->config['skip_csrf'] ?? false) {
            $this->csrf->requireValidFromGlobals();
        }

        if (strlen($token) < 12) {
            return false;
        }

        Validate::validate(['password' => $newPassword], ['password' => 'required|string|min:8']);

        $selector = substr($token, 0, 12);
        $validator = substr($token, 12);

        $tokenRecord = $this->db->get('auth_tokens', [
            'selector' => $selector,
            'type' => 'password_reset'
        ]);

        if (!$tokenRecord) {
            return false;
        }

        // Check if token is expired
        if (new DateTime($tokenRecord['expires_at']) < new DateTime()) {
            $this->db->delete('auth_tokens', ['id' => $tokenRecord['id']]);
            return false;
        }

        // Verify validator
        $expectedHash = hash('sha256', $token);
        if (!hash_equals($tokenRecord['validator_hash'], $expectedHash)) {
            return false;
        }

        // Update password
        $passwordHash = password_hash($newPassword, PASSWORD_ARGON2ID);
        $this->db->update('users', ['pass_hash' => $passwordHash], ['id' => $tokenRecord['user_id']]);

        // Clear the token
        $this->db->delete('auth_tokens', ['id' => $tokenRecord['id']]);

        // Clear all remember tokens for this user
        $this->db->delete('auth_tokens', [
            'user_id' => $tokenRecord['user_id'],
            'type' => 'remember'
        ]);

        $this->events->emit('Auth.PasswordReset', [
            'user_id' => $tokenRecord['user_id']
        ]);

        return true;
    }

    public function emailVerificationLink(int $userId): string
    {
        if ($userId <= 0) {
            throw new InvalidArgumentException('User ID must be positive');
        }

        $user = $this->db->get('users', ['id' => $userId]);
        if (!$user) {
            throw new InvalidArgumentException('User not found');
        }

        // Clear existing verification tokens
        $this->db->delete('auth_tokens', [
            'user_id' => $userId,
            'type' => 'email_verify'
        ]);

        $token = bin2hex(random_bytes(self::EMAIL_VERIFY_TOKEN_LENGTH));
        $hashedToken = hash('sha256', $token);
        
        $expiresAt = new DateTime();
        $expiresAt->add(new DateInterval('P7D')); // 7 days

        $this->db->insert('auth_tokens', [
            'user_id' => $userId,
            'type' => 'email_verify',
            'selector' => substr($token, 0, 12),
            'validator_hash' => $hashedToken,
            'expires_at' => $expiresAt->format('Y-m-d H:i:s')
        ]);

        return $token;
    }

    public function verifyEmail(string $token): bool
    {
        if (strlen($token) < 12) {
            return false;
        }

        $selector = substr($token, 0, 12);
        $validator = substr($token, 12);

        $tokenRecord = $this->db->get('auth_tokens', [
            'selector' => $selector,
            'type' => 'email_verify'
        ]);

        if (!$tokenRecord) {
            return false;
        }

        // Check if token is expired
        if (new DateTime($tokenRecord['expires_at']) < new DateTime()) {
            $this->db->delete('auth_tokens', ['id' => $tokenRecord['id']]);
            return false;
        }

        // Verify validator
        $expectedHash = hash('sha256', $token);
        if (!hash_equals($tokenRecord['validator_hash'], $expectedHash)) {
            return false;
        }

        // Mark email as verified
        $this->db->update('users', [
            'email_verified_at' => date('Y-m-d H:i:s')
        ], ['id' => $tokenRecord['user_id']]);

        // Clear the token
        $this->db->delete('auth_tokens', ['id' => $tokenRecord['id']]);

        $this->events->emit('Auth.EmailVerified', [
            'user_id' => $tokenRecord['user_id']
        ]);

        return true;
    }

    public function deactivateUser(int $userId): bool
    {
        if ($userId <= 0) {
            throw new InvalidArgumentException('User ID must be positive');
        }

        $result = $this->db->update('users', ['is_active' => 0], ['id' => $userId]);

        if ($result) {
            // Clear all tokens for this user
            $this->db->delete('auth_tokens', ['user_id' => $userId]);

            $this->events->emit('Auth.UserDeactivated', ['user_id' => $userId]);
        }

        return $result;
    }

    public function setRole(int $userId, string $role): bool
    {
        if ($userId <= 0) {
            throw new InvalidArgumentException('User ID must be positive');
        }

        $validRoles = ['admin', 'staff', 'guardian', 'student'];
        if (!in_array($role, $validRoles)) {
            throw new InvalidArgumentException("Invalid role: {$role}");
        }

        $result = $this->db->update('users', ['role' => $role], ['id' => $userId]);

        if ($result) {
            // Update session if this is the current user
            if (isset($_SESSION['auth_user_id']) && $_SESSION['auth_user_id'] == $userId) {
                $_SESSION['auth_user_role'] = $role;
            }

            $this->events->emit('Auth.UserRoleChanged', [
                'user_id' => $userId,
                'new_role' => $role
            ]);
        }

        return $result;
    }

    public function impersonate(int $adminId, int $targetUserId): bool
    {
        if ($adminId <= 0 || $targetUserId <= 0) {
            throw new InvalidArgumentException('User IDs must be positive');
        }

        $admin = $this->db->get('users', ['id' => $adminId]);
        $target = $this->db->get('users', ['id' => $targetUserId]);

        if (!$admin || $admin['role'] !== 'admin' || !$admin['is_active']) {
            throw new RuntimeException('Only active admin users can impersonate');
        }

        if (!$target || !$target['is_active']) {
            throw new InvalidArgumentException('Target user not found or inactive');
        }

        if ($adminId === $targetUserId) {
            throw new InvalidArgumentException('Cannot impersonate yourself');
        }

        // End any existing impersonations for this admin
        $this->db->update('auth_impersonations', 
            ['ended_at' => date('Y-m-d H:i:s')],
            ['admin_id' => $adminId, 'ended_at' => null]
        );

        // Start new impersonation
        $this->db->insert('auth_impersonations', [
            'admin_id' => $adminId,
            'target_id' => $targetUserId,
            'started_at' => date('Y-m-d H:i:s')
        ]);

        // Update session
        $_SESSION['auth_original_user_id'] = $adminId;
        $_SESSION['auth_user_id'] = $targetUserId;
        $_SESSION['auth_user_email'] = $target['email'];
        $_SESSION['auth_user_role'] = $target['role'];
        $_SESSION['auth_impersonating'] = true;

        $this->events->emit('Auth.ImpersonationStarted', [
            'admin_id' => $adminId,
            'target_id' => $targetUserId
        ]);

        return true;
    }

    public function stopImpersonating(): bool
    {
        if (!$this->isImpersonating()) {
            return false;
        }

        $adminId = $_SESSION['auth_original_user_id'];
        $targetId = $_SESSION['auth_user_id'];

        // End impersonation in database
        $this->db->update('auth_impersonations',
            ['ended_at' => date('Y-m-d H:i:s')],
            ['admin_id' => $adminId, 'target_id' => $targetId, 'ended_at' => null]
        );

        // Restore original admin session
        $admin = $this->db->get('users', ['id' => $adminId]);
        if ($admin && $admin['is_active']) {
            $_SESSION['auth_user_id'] = $adminId;
            $_SESSION['auth_user_email'] = $admin['email'];
            $_SESSION['auth_user_role'] = $admin['role'];
        }

        unset($_SESSION['auth_original_user_id'], $_SESSION['auth_impersonating']);

        $this->events->emit('Auth.ImpersonationEnded', [
            'admin_id' => $adminId,
            'target_id' => $targetId
        ]);

        return true;
    }

    public function isImpersonating(): bool
    {
        return isset($_SESSION['auth_impersonating']) && $_SESSION['auth_impersonating'] === true;
    }

    // Private helper methods
    private function isThrottled(string $email, string $ip): bool
    {
        $since = new DateTime();
        $since->sub(new DateInterval('PT' . self::THROTTLE_WINDOW_MINUTES . 'M'));

        // Check for throttling by either email OR IP for better protection
        $emailAttempts = $this->db->query(
            'SELECT COUNT(*) as count FROM auth_attempts 
             WHERE email = ? AND success = 0 AND occurred_at > ?',
            [$email, $since->format('Y-m-d H:i:s')]
        )->fetch();
        
        $ipAttempts = $this->db->query(
            'SELECT COUNT(*) as count FROM auth_attempts 
             WHERE ip = ? AND success = 0 AND occurred_at > ?',
            [$ip, $since->format('Y-m-d H:i:s')]
        )->fetch();
        
        $maxAttempts = max($emailAttempts['count'], $ipAttempts['count']);
        $attempts = ['count' => $maxAttempts];

        return $attempts['count'] >= self::MAX_LOGIN_ATTEMPTS;
    }

    private function logAttempt(string $email, string $ip, bool $success): void
    {
        $this->db->insert('auth_attempts', [
            'email' => $email,
            'ip' => $ip,
            'success' => $success ? 1 : 0,
            'occurred_at' => date('Y-m-d H:i:s')
        ]);

        // Clean up old attempts (older than 24 hours)
        $cleanupDate = new DateTime();
        $cleanupDate->sub(new DateInterval('P1D'));
        
        $this->db->query(
            'DELETE FROM auth_attempts WHERE occurred_at < ?',
            [$cleanupDate->format('Y-m-d H:i:s')]
        );
    }

    private function startSession(array $user): void
    {
        $_SESSION['auth_user_id'] = $user['id'];
        $_SESSION['auth_user_email'] = $user['email'];
        $_SESSION['auth_user_role'] = $user['role'];
        
        // Regenerate session ID for security
        session_regenerate_id(true);
    }

    private function createRememberToken(int $userId): void
    {
        // Clear existing remember tokens
        $this->db->delete('auth_tokens', [
            'user_id' => $userId,
            'type' => 'remember'
        ]);

        $selector = bin2hex(random_bytes(6)); // 12 chars
        $validator = bin2hex(random_bytes(16)); // 32 chars
        $token = $selector . $validator;

        $validatorHash = hash('sha256', $validator);
        
        $expiresAt = new DateTime();
        $expiresAt->add(new DateInterval('P30D')); // 30 days

        $this->db->insert('auth_tokens', [
            'user_id' => $userId,
            'type' => 'remember',
            'selector' => $selector,
            'validator_hash' => $validatorHash,
            'expires_at' => $expiresAt->format('Y-m-d H:i:s')
        ]);

        // Set cookie
        setcookie('remember_token', $token, [
            'expires' => $expiresAt->getTimestamp(),
            'path' => '/',
            'secure' => isset($_SERVER['HTTPS']),
            'httponly' => true,
            'samesite' => 'Strict'
        ]);
    }

    private function loginFromRememberToken(string $token): bool
    {
        if (strlen($token) !== 44) { // 12 + 32 chars
            return false;
        }

        $selector = substr($token, 0, 12);
        $validator = substr($token, 12);

        $tokenRecord = $this->db->get('auth_tokens', [
            'selector' => $selector,
            'type' => 'remember'
        ]);

        if (!$tokenRecord) {
            return false;
        }

        // Check if token is expired
        if (new DateTime($tokenRecord['expires_at']) < new DateTime()) {
            $this->db->delete('auth_tokens', ['id' => $tokenRecord['id']]);
            return false;
        }

        // Verify validator
        $expectedHash = hash('sha256', $validator);
        if (!hash_equals($tokenRecord['validator_hash'], $expectedHash)) {
            // Possible token theft, delete all remember tokens for this user
            $this->db->delete('auth_tokens', [
                'user_id' => $tokenRecord['user_id'],
                'type' => 'remember'
            ]);
            return false;
        }

        $user = $this->db->get('users', ['id' => $tokenRecord['user_id']]);
        
        if (!$user || !$user['is_active']) {
            $this->db->delete('auth_tokens', ['id' => $tokenRecord['id']]);
            return false;
        }

        // Rotate the token
        $this->db->delete('auth_tokens', ['id' => $tokenRecord['id']]);
        $this->createRememberToken($user['id']);

        // Start session
        $this->startSession($user);

        return true;
    }

    private function clearRememberToken(string $token): void
    {
        if (strlen($token) !== 44) {
            return;
        }

        $selector = substr($token, 0, 12);
        
        $this->db->delete('auth_tokens', [
            'selector' => $selector,
            'type' => 'remember'
        ]);
    }

    private function initializeSession(): void
    {
        $secure = $this->config['cookie_secure'] ?? isset($_SERVER['HTTPS']);
        $sameSite = $this->config['cookie_samesite'] ?? 'Lax';
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => $this->config['cookie_domain'] ?? '',
            'secure'   => (bool)$secure,
            'httponly' => true,
            'samesite' => $sameSite,
        ]);
        ini_set('session.cookie_httponly', '1');
        ini_set('session.cookie_secure', $secure ? '1' : '0');
        ini_set('session.cookie_samesite', $sameSite);
    }

    private function getClientIp(): string
    {
        $trusted = $this->config['trusted_proxies'] ?? [];
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR']) && in_array($ip, $trusted, true)) {
            $forwarded = array_map('trim', explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']));
            
            // Work backwards through forwarded IPs to find first non-trusted IP
            for ($i = count($forwarded) - 1; $i >= 0; $i--) {
                $candidate = $forwarded[$i];
                if (filter_var($candidate, FILTER_VALIDATE_IP) && !in_array($candidate, $trusted, true)) {
                    return $candidate;
                }
            }
        }
        
        return $ip;
    }

    /**
     * SECURITY: Helper to detect command line usage for CSRF bypass
     */
    private function isCommandLine(): bool
    {
        return php_sapi_name() === 'cli' || !isset($_SERVER['HTTP_HOST']);
    }
}