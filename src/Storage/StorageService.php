<?php
/**
 * AI Creative Studio — Storage Service
 * Saves generated images/videos, handles uploads, and enforces 6-month TTL.
 */
declare(strict_types=1);

namespace App\Storage;

class StorageService
{
    private string $base;

    public function __construct(string $basePath = STORAGE_BASE)
    {
        $this->base = rtrim($basePath, '/');
        $this->ensureDirectories();
    }

    private function ensureDirectories(): void
    {
        foreach (['images', 'videos', 'thumbs', 'refs'] as $dir) {
            $path = "{$this->base}/$dir";
            if (!is_dir($path) && !mkdir($path, 0750, true)) {
                throw new \RuntimeException("Cannot create storage directory: $path");
            }
        }
    }

    // ── Save Generated Assets ─────────────────────────────────────────────────

    /**
     * Save a base64-encoded image from an API response.
     * @return string  Relative path (e.g. images/2025/06/abc123.png)
     */
    public function saveBase64Image(string $b64, string $mimeType = 'image/png'): string
    {
        $ext  = $this->mimeToExt($mimeType);
        $rel  = $this->buildRelPath('images', $ext);
        $full = "{$this->base}/$rel";

        $data = base64_decode($b64, strict: true);
        if ($data === false) {
            throw new \InvalidArgumentException('Invalid base64 image data.');
        }
        $this->writeSecurely($full, $data);
        return $rel;
    }

    /**
     * Download an image from a URL returned by an API.
     * @return string  Relative path
     */
    public function saveFromUrl(string $url): string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 60,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 3,
        ]);
        $data     = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($data === false || $httpCode !== 200) {
            throw new \RuntimeException("Failed to download asset from URL (HTTP $httpCode).");
        }

        $mime = $this->detectMime($data);
        $ext  = $this->mimeToExt($mime);
        $rel  = $this->buildRelPath('images', $ext);
        $full = "{$this->base}/$rel";

        $this->writeSecurely($full, $data);
        return $rel;
    }

    /**
     * Save an uploaded reference image (from form upload).
     * @return string  Relative path
     */
    public function saveUploadedRef(array $file): string
    {
        if (!isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            throw new \InvalidArgumentException('Invalid file upload.');
        }

        $mime = mime_content_type($file['tmp_name']) ?: 'image/jpeg';
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
            throw new \InvalidArgumentException("Unsupported reference image type: $mime");
        }

        $ext  = $this->mimeToExt($mime);
        $rel  = $this->buildRelPath('refs', $ext);
        $full = "{$this->base}/$rel";

        if (!move_uploaded_file($file['tmp_name'], $full)) {
            throw new \RuntimeException('Failed to move uploaded file.');
        }
        chmod($full, 0640);

        return $rel;
    }

    // ── Asset URLs / Paths ────────────────────────────────────────────────────

    /**
     * Return a web-accessible URL for a stored asset.
     * Assets are served via assets.php (not directly from STORAGE_BASE).
     */
    public function assetUrl(string $relativePath): string
    {
        return APP_URL . '/assets.php?f=' . urlencode($relativePath);
    }

    /**
     * Full filesystem path for a relative path.
     */
    public function fullPath(string $relativePath): string
    {
        // Prevent path traversal
        $relative = ltrim($relativePath, '/');
        $relative = preg_replace('/\.\.+/', '', $relative);
        return $this->base . '/' . $relative;
    }

    // ── Cleanup ───────────────────────────────────────────────────────────────

    /**
     * Delete a stored file by relative path.
     */
    public function delete(string $relativePath): bool
    {
        $full = $this->fullPath($relativePath);
        if (file_exists($full)) {
            return unlink($full);
        }
        return false;
    }

    /**
     * Scan storage directories and remove files older than STORAGE_MAX_AGE_DAYS.
     * (Also called from Database::purgeExpired for DB-linked files.)
     * Returns count of deleted files.
     */
    public function purgeOldFiles(): int
    {
        $cutoff = time() - (STORAGE_MAX_AGE_DAYS * 86400);
        $count  = 0;

        foreach (['images', 'videos', 'thumbs', 'refs'] as $dir) {
            $it = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator("{$this->base}/$dir", \FilesystemIterator::SKIP_DOTS)
            );
            foreach ($it as $file) {
                if ($file->isFile() && $file->getMTime() < $cutoff) {
                    @unlink($file->getPathname());
                    $count++;
                }
            }
        }

        return $count;
    }

    /**
     * Compute disk usage for the storage base (bytes).
     */
    public function diskUsage(): int
    {
        $total = 0;
        $it    = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->base, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($it as $file) {
            if ($file->isFile()) {
                $total += $file->getSize();
            }
        }
        return $total;
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function buildRelPath(string $type, string $ext): string
    {
        $datePath = date('Y/m');
        $dir      = "{$this->base}/$type/$datePath";
        if (!is_dir($dir) && !mkdir($dir, 0750, true)) {
            throw new \RuntimeException("Cannot create directory: $dir");
        }
        $filename = bin2hex(random_bytes(12)) . '.' . $ext;
        return "$type/$datePath/$filename";
    }

    private function writeSecurely(string $path, string $data): void
    {
        $tmp = $path . '.tmp.' . bin2hex(random_bytes(4));
        if (file_put_contents($tmp, $data, LOCK_EX) === false) {
            throw new \RuntimeException("Cannot write to: $tmp");
        }
        if (!rename($tmp, $path)) {
            @unlink($tmp);
            throw new \RuntimeException("Cannot rename temp file to: $path");
        }
        chmod($path, 0640);
    }

    private function detectMime(string $data): string
    {
        if (str_starts_with($data, "\x89PNG"))        return 'image/png';
        if (str_starts_with($data, "\xFF\xD8\xFF"))   return 'image/jpeg';
        if (str_starts_with($data, 'RIFF'))           return 'image/webp';
        if (str_starts_with($data, "\x1A\x45\xDF\xA3")) return 'video/webm';
        return 'application/octet-stream';
    }

    private function mimeToExt(string $mime): string
    {
        return match($mime) {
            'image/png'  => 'png',
            'image/webp' => 'webp',
            'video/webm' => 'webm',
            'video/mp4'  => 'mp4',
            default      => 'jpg',
        };
    }
}
