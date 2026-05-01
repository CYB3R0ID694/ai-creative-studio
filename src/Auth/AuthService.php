<?php
/**
 * AI Creative Studio — Authentication Service
 * Handles registration, login, 2FA (TOTP), session management, and rate limiting.
 */
declare(strict_types=1);

namespace App\Auth;

use App\Database\Database;

class AuthService
{
    private Database $db;
    private const MAX_ATTEMPTS = 5;
    private const LOCKOUT_MINUTES = 15;

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    // ── Registration ──────────────────────────────────────────────────────────

    /**
     * Register a new user.
     * @throws \InvalidArgumentException on validation failure
     * @throws \RuntimeException on duplicate email
     * @return int  New user ID
     */
    public function register(string $name, string $email, string $password): int
    {
        $name  = trim($name);
        $email = strtolower(trim($email));

        if (strlen($name) < 2 || strlen($name) > 100) {
            throw new \InvalidArgumentException('Name must be 2–100 characters.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('Invalid email address.');
        }
        if (!$this->isStrongPassword($password)) {
            throw new \InvalidArgumentException(
                'Password must be at least 12 characters and include uppercase, lowercase, a digit, and a symbol.'
            );
        }

        $existing = $this->db->fetchOne('SELECT id FROM users WHERE email = :e', [':e' => $email]);
        if ($existing) {
            throw new \RuntimeException('Email is already registered.');
        }

        $hash = password_hash($password, PASSWORD_ARGON2ID, [
            'memory_cost' => 65536,
            'time_cost'   => 4,
            'threads'     => 2,
        ]);

        $this->db->execute(
            'INSERT INTO users (name, email, password_hash) VALUES (:n, :e, :h)',
            [':n' => $name, ':e' => $email, ':h' => $hash]
        );

        return $this->db->lastInsertId();
    }

    // ── Login ─────────────────────────────────────────────────────────────────

    /**
     * Validate credentials.
     * @return array{id:int,name:string,email:string,totp_enabled:int}|false
     */
    public function verifyCredentials(string $email, string $password, string $ip): array|false
    {
        $email = strtolower(trim($email));

        if ($this->isLockedOut($ip, $email)) {
            throw new \RuntimeException('Too many failed attempts. Try again in ' . self::LOCKOUT_MINUTES . ' minutes.');
        }

        $user = $this->db->fetchOne(
            'SELECT id, name, email, password_hash, totp_enabled, is_active FROM users WHERE email = :e',
            [':e' => $email]
        );

        $valid = $user && password_verify($password, $user['password_hash']) && $user['is_active'];

        $this->logAttempt($ip, $email, $valid);

        if (!$valid) {
            return false;
        }

        if (password_needs_rehash($user['password_hash'], PASSWORD_ARGON2ID)) {
            $newHash = password_hash($password, PASSWORD_ARGON2ID, [
                'memory_cost' => 65536, 'time_cost' => 4, 'threads' => 2,
            ]);
            $this->db->execute('UPDATE users SET password_hash = :h WHERE id = :id', [
                ':h' => $newHash, ':id' => $user['id'],
            ]);
        }

        return [
            'id'           => (int) $user['id'],
            'name'         => $user['name'],
            'email'        => $user['email'],
            'totp_enabled' => (int) $user['totp_enabled'],
        ];
    }

    // ── TOTP 2FA ──────────────────────────────────────────────────────────────

    /**
     * Generate a random base32 TOTP secret and save it (unenrolled until verified).
     */
    public function generateTotpSecret(int $userId): string
    {
        $secret = $this->randomBase32(20); // 160-bit secret
        $this->db->execute(
            'UPDATE users SET totp_secret = :s, totp_enabled = 0 WHERE id = :id',
            [':s' => $secret, ':id' => $userId]
        );
        return $secret;
    }

    /**
     * Build the otpauth:// URI for QR code generation.
     */
    public function getTotpUri(int $userId): ?string
    {
        $user = $this->db->fetchOne(
            'SELECT email, totp_secret FROM users WHERE id = :id',
            [':id' => $userId]
        );
        if (!$user || !$user['totp_secret']) {
            return null;
        }
        $issuer  = rawurlencode(TOTP_ISSUER);
        $account = rawurlencode($user['email']);
        $secret  = $user['totp_secret'];

        return "otpauth://totp/{$issuer}:{$account}?secret={$secret}&issuer={$issuer}&digits=" . TOTP_DIGITS . "&period=" . TOTP_PERIOD;
    }

    /**
     * Verify a TOTP code and — if this is the enrollment step — mark 2FA as enabled.
     */
    public function verifyTotp(int $userId, string $code, bool $isEnrollment = false): bool
    {
        $user = $this->db->fetchOne(
            'SELECT totp_secret FROM users WHERE id = :id',
            [':id' => $userId]
        );
        if (!$user || !$user['totp_secret']) {
            return false;
        }

        $valid = $this->checkTotpCode($user['totp_secret'], trim($code));

        if ($valid && $isEnrollment) {
            $this->db->execute(
                'UPDATE users SET totp_enabled = 1 WHERE id = :id',
                [':id' => $userId]
            );
        }

        return $valid;
    }

    /**
     * Compute a TOTP code for the given secret and time window.
     * Checks current window ± 1 (±30 seconds) for clock drift.
     */
    private function checkTotpCode(string $base32Secret, string $inputCode): bool
    {
        if (!preg_match('/^\d{6}$/', $inputCode)) {
            return false;
        }
        $key       = $this->base32Decode($base32Secret);
        $timestamp = (int) floor(time() / TOTP_PERIOD);

        for ($drift = -1; $drift <= 1; $drift++) {
            $counter  = pack('J', $timestamp + $drift);   // big-endian 64-bit
            $hmac     = hash_hmac('sha1', $counter, $key, true);
            $offset   = ord($hmac[19]) & 0x0F;
            $code     = (
                ((ord($hmac[$offset])   & 0x7F) << 24) |
                ((ord($hmac[$offset+1]) & 0xFF) << 16) |
                ((ord($hmac[$offset+2]) & 0xFF) <<  8) |
                 (ord($hmac[$offset+3]) & 0xFF)
            ) % (10 ** TOTP_DIGITS);

            if (hash_equals(str_pad((string)$code, TOTP_DIGITS, '0', STR_PAD_LEFT), $inputCode)) {
                return true;
            }
        }

        return false;
    }

    // ── Session Management ────────────────────────────────────────────────────

    /**
     * Create a new authenticated session after full login (credentials + TOTP).
     */
    public function createSession(int $userId): void
    {
        session_regenerate_id(true);

        $_SESSION['user_id']      = $userId;
        $_SESSION['authenticated'] = true;
        $_SESSION['created_at']   = time();
        $_SESSION['csrf_token']   = bin2hex(random_bytes(32));

        $this->db->execute(
            'UPDATE users SET last_login_at = datetime("now") WHERE id = :id',
            [':id' => $userId]
        );
    }

    /**
     * Store partial auth state (post-password, pre-TOTP).
     */
    public function createPendingSession(int $userId): void
    {
        session_regenerate_id(true);
        $_SESSION['pending_user_id'] = $userId;
        $_SESSION['pending_at']      = time();
    }

    public function isAuthenticated(): bool
    {
        if (!isset($_SESSION['user_id'], $_SESSION['authenticated'])) {
            return false;
        }
        // Session lifetime check
        if (time() - ($_SESSION['created_at'] ?? 0) > SESSION_LIFETIME) {
            $this->destroySession();
            return false;
        }
        return true;
    }

    public function currentUserId(): ?int
    {
        return $this->isAuthenticated() ? (int) $_SESSION['user_id'] : null;
    }

    public function destroySession(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $params['path'], $params['domain'],
                $params['secure'], $params['httponly']
            );
        }
        session_destroy();
    }

    public function getCsrfToken(): string
    {
        return $_SESSION['csrf_token'] ?? '';
    }

    public function validateCsrf(string $token): bool
    {
        return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
    }

    // ── Rate Limiting ─────────────────────────────────────────────────────────

    private function isLockedOut(string $ip, string $email): bool
    {
        $window = date('Y-m-d H:i:s', time() - self::LOCKOUT_MINUTES * 60);

        $count = (int) $this->db->fetchScalar(
            'SELECT COUNT(*) FROM login_attempts
             WHERE (ip_address = :ip OR email = :e)
               AND success = 0
               AND attempted > :w',
            [':ip' => $ip, ':e' => $email, ':w' => $window]
        );

        return $count >= self::MAX_ATTEMPTS;
    }

    private function logAttempt(string $ip, string $email, bool $success): void
    {
        $this->db->execute(
            'INSERT INTO login_attempts (ip_address, email, success) VALUES (:ip, :e, :s)',
            [':ip' => $ip, ':e' => $email, ':s' => (int) $success]
        );
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function isStrongPassword(string $password): bool
    {
        return strlen($password) >= 12
            && preg_match('/[A-Z]/', $password)
            && preg_match('/[a-z]/', $password)
            && preg_match('/[0-9]/', $password)
            && preg_match('/[\W_]/', $password);
    }

    private function randomBase32(int $bytes = 20): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $raw      = random_bytes($bytes);
        $bits     = '';
        foreach (str_split($raw) as $byte) {
            $bits .= str_pad(decbin(ord($byte)), 8, '0', STR_PAD_LEFT);
        }
        $result = '';
        foreach (str_split($bits, 5) as $chunk) {
            $result .= $alphabet[bindec(str_pad($chunk, 5, '0'))];
        }
        return $result;
    }

    private function base32Decode(string $base32): string
    {
        $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $base32   = strtoupper(rtrim($base32, '='));
        $bits     = '';
        foreach (str_split($base32) as $char) {
            $pos   = strpos($alphabet, $char);
            if ($pos === false) continue;
            $bits .= str_pad(decbin($pos), 5, '0', STR_PAD_LEFT);
        }
        $raw = '';
        foreach (str_split($bits, 8) as $chunk) {
            if (strlen($chunk) === 8) {
                $raw .= chr(bindec($chunk));
            }
        }
        return $raw;
    }
}
