<?php
/**
 * AI Creative Studio — Database Layer
 * SQLite3 wrapper with schema migrations and typed query helpers.
 */
declare(strict_types=1);

namespace App\Database;

class Database
{
    private static ?Database $instance = null;
    private \SQLite3 $db;
    private int $schemaVersion = 8; // Increment when adding migrations

    private function __construct(string $path)
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0750, true)) {
            throw new \RuntimeException("Cannot create database directory: $dir");
        }

        $this->db = new \SQLite3($path);
        $this->db->enableExceptions(true);
        $this->configure();
        $this->migrate();
    }

    public static function getInstance(): static
    {
        if (static::$instance === null) {
            if (!defined('DB_PATH')) {
                throw new \RuntimeException('DB_PATH constant not defined.');
            }
            static::$instance = new static(DB_PATH);
        }
        return static::$instance;
    }

    // ── SQLite Configuration ──────────────────────────────────────────────────

    private function configure(): void
    {
        $this->db->exec('PRAGMA journal_mode = WAL');
        $this->db->exec('PRAGMA synchronous  = NORMAL');
        $this->db->exec('PRAGMA foreign_keys = ON');
        $this->db->exec('PRAGMA temp_store   = MEMORY');
        $this->db->exec('PRAGMA mmap_size    = 67108864'); // 64 MB
    }

    // ── Schema Migrations ─────────────────────────────────────────────────────

    private function migrate(): void
    {
        $this->db->exec('CREATE TABLE IF NOT EXISTS schema_versions (
            version   INTEGER PRIMARY KEY,
            applied   TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )');

        $current = (int) ($this->db->querySingle('SELECT MAX(version) FROM schema_versions') ?? 0);

        $migrations = [
            1 => [$this, 'migration1_users'],
            2 => [$this, 'migration2_api_vault'],
            3 => [$this, 'migration3_projects'],
            4 => [$this, 'migration4_generations'],
            5 => [$this, 'migration5_captcha_and_sessions'],
            6 => [$this, 'migration6_brand_kits'],
            7 => [$this, 'migration7_marketing_scores'],
            8 => [$this, 'migration8_roles_and_tokens'],
        ];

        foreach ($migrations as $ver => $fn) {
            if ($ver > $current) {
                $this->db->exec('BEGIN');
                try {
                    $fn();
                    $stmt = $this->db->prepare('INSERT INTO schema_versions (version) VALUES (:v)');
                    $stmt->bindValue(':v', $ver, SQLITE3_INTEGER);
                    $stmt->execute();
                    $this->db->exec('COMMIT');
                } catch (\Exception $e) {
                    $this->db->exec('ROLLBACK');
                    throw new \RuntimeException("Migration $ver failed: " . $e->getMessage());
                }
            }
        }
    }

    private function migration1_users(): void
    {
        $this->db->exec('CREATE TABLE users (
            id            INTEGER PRIMARY KEY AUTOINCREMENT,
            name          TEXT    NOT NULL,
            email         TEXT    NOT NULL UNIQUE COLLATE NOCASE,
            password_hash TEXT    NOT NULL,
            totp_secret   TEXT,                         -- NULL until 2FA enrolled
            totp_enabled  INTEGER NOT NULL DEFAULT 0,
            is_active     INTEGER NOT NULL DEFAULT 1,
            created_at    TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP,
            last_login_at TEXT
        )');

        $this->db->exec('CREATE INDEX idx_users_email ON users(email)');
    }

    private function migration2_api_vault(): void
    {
        $this->db->exec('CREATE TABLE api_vault (
            id            INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id       INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            provider      TEXT    NOT NULL,              -- gemini_flash, openai_gpt4o, etc.
            label         TEXT    NOT NULL,              -- user-friendly name
            encrypted_key TEXT    NOT NULL,              -- AES-256-CBC blob
            is_active     INTEGER NOT NULL DEFAULT 1,
            created_at    TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at    TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE(user_id, provider)
        )');

        $this->db->exec('CREATE INDEX idx_vault_user ON api_vault(user_id)');
    }

    private function migration3_projects(): void
    {
        $this->db->exec('CREATE TABLE projects (
            id          INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id     INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            name        TEXT    NOT NULL,
            type        TEXT    NOT NULL CHECK(type IN ("image","video")),
            description TEXT,
            created_at  TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at  TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
        )');

        $this->db->exec('CREATE INDEX idx_projects_user ON projects(user_id)');
    }

    private function migration4_generations(): void
    {
        $this->db->exec('CREATE TABLE generations (
            id            INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id       INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            project_id    INTEGER NOT NULL REFERENCES projects(id) ON DELETE CASCADE,
            provider      TEXT    NOT NULL,
            model         TEXT    NOT NULL,
            prompt        TEXT    NOT NULL,
            neg_prompt    TEXT,
            aspect_ratio  TEXT,
            width         INTEGER,
            height        INTEGER,
            ref_image     TEXT,                          -- relative path to uploaded reference
            output_path   TEXT,                          -- relative path to generated asset
            output_type   TEXT    NOT NULL DEFAULT "image" CHECK(output_type IN ("image","video")),
            status        TEXT    NOT NULL DEFAULT "pending" CHECK(status IN ("pending","processing","done","failed")),
            error_msg     TEXT,
            expires_at    TEXT    NOT NULL,              -- auto-delete after 6 months
            created_at    TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
        )');

        $this->db->exec('CREATE INDEX idx_gen_user    ON generations(user_id)');
        $this->db->exec('CREATE INDEX idx_gen_project ON generations(project_id)');
        $this->db->exec('CREATE INDEX idx_gen_expires ON generations(expires_at)');
    }

    private function migration5_captcha_and_sessions(): void
    {
        $this->db->exec('CREATE TABLE captcha_tokens (
            token      TEXT    PRIMARY KEY,
            answer     TEXT    NOT NULL,
            expires_at TEXT    NOT NULL
        )');

        $this->db->exec('CREATE TABLE login_attempts (
            id         INTEGER PRIMARY KEY AUTOINCREMENT,
            ip_address TEXT    NOT NULL,
            email      TEXT,
            attempted  TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP,
            success    INTEGER NOT NULL DEFAULT 0
        )');

        $this->db->exec('CREATE INDEX idx_attempts_ip  ON login_attempts(ip_address, attempted)');
    }

    private function migration6_brand_kits(): void
    {
        $this->db->exec('CREATE TABLE brand_kits (
            id           INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id      INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
            name         TEXT    NOT NULL,
            logo_path    TEXT,
            hex_colors   TEXT,                          -- comma-separated
            primary_font TEXT,
            brand_voice  TEXT,                          -- system prompt context
            created_at   TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at   TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
        )');
        
        $this->db->exec('CREATE INDEX idx_brand_kits_user ON brand_kits(user_id)');
        
        // Add brand_kit_id to projects
        $this->db->exec('ALTER TABLE projects ADD COLUMN brand_kit_id INTEGER REFERENCES brand_kits(id) ON DELETE SET NULL');
    }

    private function migration7_marketing_scores(): void
    {
        $this->db->exec('CREATE TABLE marketing_scores (
            id                 INTEGER PRIMARY KEY AUTOINCREMENT,
            gen_id             INTEGER NOT NULL REFERENCES generations(id) ON DELETE CASCADE,
            overall_score      INTEGER NOT NULL,
            hook_strength      INTEGER,
            cta_visibility     INTEGER,
            brand_consistency  INTEGER,
            emotional_appeal   INTEGER,
            suggestions        TEXT,
            created_at         TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
        )');
        
        $this->db->exec('CREATE INDEX idx_marketing_scores_gen ON marketing_scores(gen_id)');
    }

    private function migration8_roles_and_tokens(): void
    {
        // Add role and tokens columns to users
        $this->db->exec('ALTER TABLE users ADD COLUMN role TEXT NOT NULL DEFAULT "user" CHECK(role IN ("user", "admin"))');
        $this->db->exec('ALTER TABLE users ADD COLUMN tokens INTEGER NOT NULL DEFAULT 10'); // Default 10 tokens for new signups
    }

    // ── Query Helpers ─────────────────────────────────────────────────────────

    /**
     * Prepare and execute a statement with named bindings.
     * @param array<string,mixed> $params  [':key' => value]
     */
    public function execute(string $sql, array $params = []): \SQLite3Result|bool
    {
        $stmt = $this->db->prepare($sql);
        if ($stmt === false) {
            throw new \RuntimeException('Statement preparation failed: ' . $this->db->lastErrorMsg());
        }
        foreach ($params as $key => $value) {
            $type = match(true) {
                is_int($value)   => SQLITE3_INTEGER,
                is_float($value) => SQLITE3_FLOAT,
                is_null($value)  => SQLITE3_NULL,
                default          => SQLITE3_TEXT,
            };
            $stmt->bindValue($key, $value, $type);
        }
        return $stmt->execute();
    }

    /**
     * Fetch all rows as associative arrays.
     * @return array<int,array<string,mixed>>
     */
    public function fetchAll(string $sql, array $params = []): array
    {
        $result = $this->execute($sql, $params);
        $rows   = [];
        while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
            $rows[] = $row;
        }
        return $rows;
    }

    /**
     * Fetch a single row.
     * @return array<string,mixed>|null
     */
    public function fetchOne(string $sql, array $params = []): ?array
    {
        $result = $this->execute($sql, $params);
        $row    = $result->fetchArray(SQLITE3_ASSOC);
        return $row === false ? null : $row;
    }

    /**
     * Fetch a single scalar value.
     */
    public function fetchScalar(string $sql, array $params = []): mixed
    {
        $result = $this->execute($sql, $params);
        $row    = $result->fetchArray(SQLITE3_NUM);
        return $row === false ? null : $row[0];
    }

    public function lastInsertId(): int
    {
        return $this->db->lastInsertRowID();
    }

    public function beginTransaction(): void  { $this->db->exec('BEGIN'); }
    public function commit(): void            { $this->db->exec('COMMIT'); }
    public function rollback(): void          { $this->db->exec('ROLLBACK'); }

    /**
     * Purge expired assets (run via cron or on session start).
     */
    public function purgeExpired(): int
    {
        $result = $this->fetchAll(
            'SELECT id, output_path, ref_image FROM generations WHERE expires_at < datetime("now") AND status = "done"'
        );

        $count = 0;
        foreach ($result as $row) {
            foreach (['output_path', 'ref_image'] as $field) {
                if ($row[$field]) {
                    $full = (defined('STORAGE_BASE') ? STORAGE_BASE : '/tmp') . '/' . $row[$field];
                    if (file_exists($full)) {
                        @unlink($full);
                    }
                }
            }
            $this->execute('DELETE FROM generations WHERE id = :id', [':id' => $row['id']]);
            $count++;
        }

        // Clean expired captchas
        $this->execute('DELETE FROM captcha_tokens WHERE expires_at < datetime("now")');
        // Clean old login attempts (keep 30 days)
        $this->execute('DELETE FROM login_attempts WHERE attempted < datetime("now","-30 days")');

        return $count;
    }
}
