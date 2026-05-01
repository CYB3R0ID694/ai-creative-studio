<?php
/**
 * AI Creative Studio — Encryption Service
 *
 * Provides AES-256-CBC encryption with HMAC-SHA256 integrity verification.
 * The MASTER_KEY never leaves server memory; encrypted blobs stored in SQLite.
 *
 * Envelope format (base64url of binary):
 *   [4 bytes: version magic]
 *   [16 bytes: IV]
 *   [32 bytes: HMAC-SHA256 of (version|IV|ciphertext)]
 *   [N bytes: ciphertext]
 */
declare(strict_types=1);

namespace App\Encryption;

class EncryptionService
{
    private const VERSION_MAGIC = "\xAI\xCS\x02\x00"; // "AICS" v2
    private const IV_LENGTH     = 16;
    private const HMAC_LENGTH   = 32;
    private const CIPHER        = 'aes-256-cbc';

    private string $key;   // Raw 32-byte derived key

    /**
     * @param string $masterKey  Hex-encoded master key from .env (≥ 32 hex chars → 16 bytes minimum; 64 → 32 bytes ideal)
     * @param string $context    Domain-separation label (e.g. 'api_vault', 'user_data')
     */
    public function __construct(string $masterKey, string $context = 'api_vault')
    {
        if (!extension_loaded('openssl')) {
            throw new \RuntimeException('OpenSSL extension is required.');
        }

        $rawMaster = hex2bin($masterKey);
        if ($rawMaster === false || strlen($rawMaster) < 16) {
            throw new \InvalidArgumentException('MASTER_KEY must be a valid hex string of at least 32 characters.');
        }

        // Derive a context-specific 32-byte key via HKDF-SHA256
        $this->key = $this->hkdf($rawMaster, $context, 32);
    }

    // ── Public API ────────────────────────────────────────────────────────────

    /**
     * Encrypt plaintext and return a portable base64url string.
     */
    public function encrypt(string $plaintext): string
    {
        $iv = random_bytes(self::IV_LENGTH);

        $ciphertext = openssl_encrypt(
            $plaintext,
            self::CIPHER,
            $this->key,
            OPENSSL_RAW_DATA,
            $iv
        );

        if ($ciphertext === false) {
            throw new \RuntimeException('Encryption failed: ' . openssl_error_string());
        }

        $payload = self::VERSION_MAGIC . $iv . $ciphertext;
        $hmac    = hash_hmac('sha256', $payload, $this->key, true);

        $envelope = self::VERSION_MAGIC . $iv . $hmac . $ciphertext;

        return $this->base64urlEncode($envelope);
    }

    /**
     * Decrypt a base64url envelope. Returns false on any integrity failure
     * (do NOT throw — callers must handle gracefully without leaking info).
     */
    public function decrypt(string $encoded): string|false
    {
        $envelope = $this->base64urlDecode($encoded);
        if ($envelope === false) {
            return false;
        }

        $magicLen = strlen(self::VERSION_MAGIC);
        $minLen   = $magicLen + self::IV_LENGTH + self::HMAC_LENGTH;

        if (strlen($envelope) < $minLen) {
            return false;
        }

        $magic      = substr($envelope, 0, $magicLen);
        $iv         = substr($envelope, $magicLen, self::IV_LENGTH);
        $storedHmac = substr($envelope, $magicLen + self::IV_LENGTH, self::HMAC_LENGTH);
        $ciphertext = substr($envelope, $magicLen + self::IV_LENGTH + self::HMAC_LENGTH);

        // Validate version magic
        if (!hash_equals(self::VERSION_MAGIC, $magic)) {
            return false;
        }

        // Verify HMAC over (magic | iv | ciphertext)
        $payload     = self::VERSION_MAGIC . $iv . $ciphertext;
        $computedHmac = hash_hmac('sha256', $payload, $this->key, true);

        if (!hash_equals($computedHmac, $storedHmac)) {
            // Constant-time comparison; do not log the stored/computed values
            return false;
        }

        $plaintext = openssl_decrypt(
            $ciphertext,
            self::CIPHER,
            $this->key,
            OPENSSL_RAW_DATA,
            $iv
        );

        return $plaintext === false ? false : $plaintext;
    }

    /**
     * Re-encrypt a value (useful for key rotation).
     */
    public function reEncrypt(string $encoded): string|false
    {
        $plaintext = $this->decrypt($encoded);
        if ($plaintext === false) {
            return false;
        }
        return $this->encrypt($plaintext);
    }

    /**
     * Constant-time check: is this ciphertext decryptable?
     */
    public function isValid(string $encoded): bool
    {
        return $this->decrypt($encoded) !== false;
    }

    // ── Key Derivation ────────────────────────────────────────────────────────

    /**
     * HKDF-SHA256 — RFC 5869 (extract+expand).
     */
    private function hkdf(string $ikm, string $info, int $length): string
    {
        // Extract
        $salt = str_repeat("\x00", 32); // zero salt → deterministic
        $prk  = hash_hmac('sha256', $ikm, $salt, true);

        // Expand
        $okm    = '';
        $prev   = '';
        $blocks = (int) ceil($length / 32);

        for ($i = 1; $i <= $blocks; $i++) {
            $prev  = hash_hmac('sha256', $prev . $info . chr($i), $prk, true);
            $okm  .= $prev;
        }

        return substr($okm, 0, $length);
    }

    // ── Encoding Helpers ──────────────────────────────────────────────────────

    private function base64urlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private function base64urlDecode(string $data): string|false
    {
        $padded = strtr($data, '-_', '+/');
        $mod    = strlen($padded) % 4;
        if ($mod !== 0) {
            $padded .= str_repeat('=', 4 - $mod);
        }
        $decoded = base64_decode($padded, strict: true);
        return $decoded;
    }

    // ── Static Factory ────────────────────────────────────────────────────────

    /**
     * Convenience factory using the global MASTER_KEY constant.
     */
    public static function forVault(): static
    {
        if (!defined('MASTER_KEY')) {
            throw new \RuntimeException('MASTER_KEY constant not defined. Ensure config.php is loaded.');
        }
        return new static(MASTER_KEY, 'api_vault');
    }

    public static function forUserData(): static
    {
        if (!defined('MASTER_KEY')) {
            throw new \RuntimeException('MASTER_KEY constant not defined.');
        }
        return new static(MASTER_KEY, 'user_data');
    }
}
