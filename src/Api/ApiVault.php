<?php
/**
 * AI Creative Studio — API Vault Service
 * Stores and retrieves API keys encrypted with AES-256-CBC via EncryptionService.
 * Keys are decrypted only in memory; never persisted in plaintext.
 */
declare(strict_types=1);

namespace App\Api;

use App\Database\Database;
use App\Encryption\EncryptionService;

class ApiVault
{
    private Database          $db;
    private EncryptionService $crypto;

    public function __construct(Database $db)
    {
        $this->db     = $db;
        $this->crypto = EncryptionService::forVault();
    }

    // ── Write ─────────────────────────────────────────────────────────────────

    /**
     * Store (insert or replace) an API key for the given provider.
     *
     * @throws \InvalidArgumentException if provider slug is unknown
     */
    public function storeKey(int $userId, string $provider, string $label, string $plaintextKey): int
    {
        $this->validateProvider($provider);

        if (strlen(trim($plaintextKey)) < 8) {
            throw new \InvalidArgumentException('API key appears too short to be valid.');
        }

        $encrypted = $this->crypto->encrypt(trim($plaintextKey));

        $existing = $this->db->fetchOne(
            'SELECT id FROM api_vault WHERE user_id = :u AND provider = :p',
            [':u' => $userId, ':p' => $provider]
        );

        if ($existing) {
            $this->db->execute(
                'UPDATE api_vault SET encrypted_key = :k, label = :l, updated_at = datetime("now")
                  WHERE user_id = :u AND provider = :p',
                [':k' => $encrypted, ':l' => $label, ':u' => $userId, ':p' => $provider]
            );
            return (int) $existing['id'];
        }

        $this->db->execute(
            'INSERT INTO api_vault (user_id, provider, label, encrypted_key)
             VALUES (:u, :p, :l, :k)',
            [':u' => $userId, ':p' => $provider, ':l' => $label, ':k' => $encrypted]
        );
        return $this->db->lastInsertId();
    }

    // ── Read ──────────────────────────────────────────────────────────────────

    /**
     * Retrieve and decrypt an API key in memory.
     * Returns null if not found or if decryption fails.
     */
    public function getKey(int $userId, string $provider): ?string
    {
        $row = $this->db->fetchOne(
            'SELECT encrypted_key FROM api_vault WHERE user_id = :u AND provider = :p AND is_active = 1',
            [':u' => $userId, ':p' => $provider]
        );

        if (!$row) {
            return null;
        }

        $plaintext = $this->crypto->decrypt($row['encrypted_key']);
        return $plaintext === false ? null : $plaintext;
    }

    /**
     * List all vault entries for a user (WITHOUT decrypted keys — metadata only).
     * @return array<int,array{id:int,provider:string,label:string,is_active:int,updated_at:string}>
     */
    public function listKeys(int $userId): array
    {
        return $this->db->fetchAll(
            'SELECT id, provider, label, is_active, updated_at
               FROM api_vault WHERE user_id = :u ORDER BY provider',
            [':u' => $userId]
        );
    }

    /**
     * Return only the providers for which the user has an active key.
     * Used to populate the model selection dropdown.
     * @return string[]
     */
    public function activeProviders(int $userId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT provider FROM api_vault WHERE user_id = :u AND is_active = 1',
            [':u' => $userId]
        );
        return array_column($rows, 'provider');
    }

    // ── Manage ────────────────────────────────────────────────────────────────

    public function toggleActive(int $userId, int $vaultId, bool $active): void
    {
        $this->db->execute(
            'UPDATE api_vault SET is_active = :a WHERE id = :id AND user_id = :u',
            [':a' => (int) $active, ':id' => $vaultId, ':u' => $userId]
        );
    }

    public function deleteKey(int $userId, int $vaultId): void
    {
        $this->db->execute(
            'DELETE FROM api_vault WHERE id = :id AND user_id = :u',
            [':id' => $vaultId, ':u' => $userId]
        );
    }

    /**
     * Rotate all keys: re-encrypt every key with the current MASTER_KEY.
     * Call after a MASTER_KEY rotation (decrypt with old service, re-encrypt).
     */
    public function rotateAll(int $userId): int
    {
        $rows  = $this->db->fetchAll(
            'SELECT id, encrypted_key FROM api_vault WHERE user_id = :u',
            [':u' => $userId]
        );
        $count = 0;
        foreach ($rows as $row) {
            $rotated = $this->crypto->reEncrypt($row['encrypted_key']);
            if ($rotated !== false) {
                $this->db->execute(
                    'UPDATE api_vault SET encrypted_key = :k, updated_at = datetime("now") WHERE id = :id',
                    [':k' => $rotated, ':id' => $row['id']]
                );
                $count++;
            }
        }
        return $count;
    }

    // ── Validation ────────────────────────────────────────────────────────────

    private function validateProvider(string $provider): void
    {
        $known = array_values(AI_PROVIDERS);
        if (!in_array($provider, $known, true)) {
            throw new \InvalidArgumentException(
                "Unknown provider '$provider'. Valid: " . implode(', ', $known)
            );
        }
    }
}
