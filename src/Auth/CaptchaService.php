<?php
/**
 * AI Creative Studio — Math CAPTCHA Service
 * Generates simple arithmetic challenges stored as server-side tokens.
 */
declare(strict_types=1);

namespace App\Auth;

use App\Database\Database;

class CaptchaService
{
    private Database $db;

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    /**
     * Generate a CAPTCHA challenge.
     * @return array{token:string, question:string}
     */
    public function generate(): array
    {
        $operations = [
            'add' => fn($a, $b) => [$a + $b, "$a + $b"],
            'sub' => fn($a, $b) => [$a - $b, "$a − $b"],
            'mul' => fn($a, $b) => [$a * $b, "$a × $b"],
        ];

        $op = array_rand($operations);
        $a  = random_int(2, 12);
        $b  = random_int($op === 'sub' ? 1 : 2, $op === 'mul' ? 9 : 12);
        if ($op === 'sub' && $b > $a) [$a, $b] = [$b, $a]; // keep positive

        [$answer, $question] = $operations[$op]($a, $b);

        $token  = bin2hex(random_bytes(16));
        $expiry = date('Y-m-d H:i:s', time() + CAPTCHA_TTL);

        $this->db->execute(
            'INSERT INTO captcha_tokens (token, answer, expires_at) VALUES (:t, :a, :e)',
            [':t' => $token, ':a' => (string) $answer, ':e' => $expiry]
        );

        return ['token' => $token, 'question' => "What is $question?"];
    }

    /**
     * Verify a user-supplied answer against the stored token (single-use).
     */
    public function verify(string $token, string $answer): bool
    {
        $row = $this->db->fetchOne(
            'SELECT answer, expires_at FROM captcha_tokens WHERE token = :t',
            [':t' => $token]
        );

        // Always delete (even on failure) to prevent replay
        $this->db->execute('DELETE FROM captcha_tokens WHERE token = :t', [':t' => $token]);

        if (!$row || strtotime($row['expires_at']) < time()) {
            return false;
        }

        return hash_equals($row['answer'], trim($answer));
    }
}
