# AI Creative Studio v2.0

A PHP-based AI creative platform for professional designers — supporting image and video generation across Google Gemini, OpenAI DALL-E 3, Adobe Firefly, HuggingFace SDXL, and Canva.

---

## Requirements

- PHP 8.1+ with extensions: `openssl`, `sqlite3`, `curl`, `fileinfo`
- Apache 2.4+ with `mod_rewrite` and `mod_headers`
- Raspberry Pi 5 (4 GB+ RAM recommended) or any Linux server

---

## Installation (Raspberry Pi 5)

### 1. Install dependencies

```bash
sudo apt update && sudo apt install -y php8.2 php8.2-sqlite3 php8.2-curl libapache2-mod-php8.2
sudo a2enmod rewrite headers
sudo systemctl restart apache2
```

### 2. Clone / copy files

```bash
sudo cp -r ai-creative-studio /var/www/
sudo chown -R www-data:www-data /var/www/ai-creative-studio
sudo chmod -R 750 /var/www/ai-creative-studio
```

### 3. Create the .env file

```bash
cp /var/www/ai-creative-studio/.env.example /var/www/ai-creative-studio/.env

# Generate MASTER_KEY (run this, copy the output into .env)
php -r "echo bin2hex(random_bytes(32)) . PHP_EOL;"

# Generate APP_SECRET (same)
php -r "echo bin2hex(random_bytes(32)) . PHP_EOL;"
```

Edit `/var/www/ai-creative-studio/.env`:
```
MASTER_KEY=<your 64-char hex>
APP_SECRET=<another 64-char hex>
DB_PATH=/var/www/ai-creative-studio/data/studio.sqlite
STORAGE_BASE=/var/www/ai-creative-studio/storage
APP_URL=https://yourdomain.com
APP_ENV=production
```

### 4. Create writable directories

```bash
mkdir -p /var/www/ai-creative-studio/{data,storage/{images,videos,thumbs,refs},logs}
sudo chown -R www-data:www-data /var/www/ai-creative-studio/{data,storage,logs}
sudo chmod -R 750 /var/www/ai-creative-studio/{data,storage,logs}
```

### 5. Apache VirtualHost

```apache
<VirtualHost *:443>
    ServerName yourdomain.com
    DocumentRoot /var/www/ai-creative-studio/public

    <Directory /var/www/ai-creative-studio/public>
        AllowOverride All
        Require all granted
    </Directory>

    # Deny access to everything outside public/
    <Directory /var/www/ai-creative-studio>
        Require all denied
    </Directory>
    <Directory /var/www/ai-creative-studio/public>
        Require all granted
    </Directory>

    SSLEngine on
    SSLCertificateFile    /etc/letsencrypt/live/yourdomain.com/fullchain.pem
    SSLCertificateKeyFile /etc/letsencrypt/live/yourdomain.com/privkey.pem
</VirtualHost>
```

### 6. Get an SSL certificate (Let's Encrypt)

```bash
sudo apt install certbot python3-certbot-apache
sudo certbot --apache -d yourdomain.com
```

### 7. Set up cron for storage cleanup

```bash
# Run nightly cleanup (removes assets > 6 months old)
echo "0 2 * * * www-data php /var/www/ai-creative-studio/cron/cleanup.php" | sudo tee /etc/cron.d/aics
```

---

## File Structure

```
ai-creative-studio/
├── .env                        ← Your secrets (never commit)
├── .env.example
├── bootstrap.php               ← App bootstrap & service wiring
├── config/
│   └── config.php              ← Constants, env loading
├── src/
│   ├── Auth/
│   │   ├── AuthService.php     ← Login, 2FA, sessions, rate limiting
│   │   └── CaptchaService.php  ← Math CAPTCHA
│   ├── Api/
│   │   ├── ApiVault.php        ← Encrypted key storage/retrieval
│   │   └── ApiRouter.php       ← Dispatches to AI providers
│   ├── Database/
│   │   └── Database.php        ← SQLite3 + migrations
│   ├── Encryption/
│   │   └── EncryptionService.php ← AES-256-CBC + HMAC-SHA256
│   └── Storage/
│       └── StorageService.php  ← Asset save/serve/cleanup
├── public/                     ← Apache DocumentRoot
│   ├── index.php               ← Main Studio UI
│   ├── login.php               ← Login + CAPTCHA + 2FA
│   ├── register.php            ← Sign-up
│   ├── setup_2fa.php           ← 2FA enrollment (QR code)
│   ├── vault.php               ← API Key Vault UI
│   ├── generate.php            ← Generation endpoint (POST)
│   ├── project_api.php         ← Project CRUD endpoint (POST)
│   ├── assets.php              ← Authenticated asset server
│   ├── logout.php
│   └── .htaccess
├── storage/                    ← Generated assets (outside web root via assets.php)
│   ├── images/
│   ├── videos/
│   ├── thumbs/
│   └── refs/
├── data/                       ← SQLite database
└── logs/
```

---

## Security Architecture

| Layer | Implementation |
|---|---|
| Transport | HTTPS + HSTS |
| Authentication | Argon2id password hashing |
| 2FA | TOTP (RFC 6238) — Google/Microsoft Authenticator |
| CAPTCHA | Server-side math challenge (token + answer in DB) |
| API Key Storage | AES-256-CBC + HMAC-SHA256 via HKDF-derived key |
| CSRF | Per-session token validated on every POST |
| Rate Limiting | 5 failed login attempts → 15-min lockout (by IP + email) |
| Asset Access | Auth-gated `assets.php` — no direct file URL access |
| Sessions | HttpOnly + Secure + SameSite=Strict cookies |
| Path Traversal | `realpath()` validation on all file access |

---

## Adding a New AI Provider

1. Add it to `AI_PROVIDERS` in `config/config.php`
2. Add a `case` in `ApiRouter::generate()` calling a new private method
3. It auto-appears in the Vault and model dropdown

---

## MASTER_KEY Rotation

If you need to rotate your MASTER_KEY:

```php
// Temporary script — run once, then delete
require 'bootstrap.php';
$vault = new App\Api\ApiVault($db);
$count = $vault->rotateAll($userId); // re-encrypts with current MASTER_KEY
echo "Rotated $count keys\n";
```
