# Deployment

Everything below assumes Apache + PHP 8.2 with `pdo_sqlite`. Nginx works the same way: the document root must be `public/`.

## 1. Layout and permissions

- Point the web server's document root at `public/`. Never at the project root: `storage/`, `config/`, `includes/`, `database/`, `bin/`, `tests/` and `docs/` must not be reachable.
- The PHP user needs write access to `storage/` (database, `backups/`, `logs/`) and nothing else.
- Create the database and first admin from the command line:

```bash
php bin/init-db.php
php bin/create-admin.php
```

## 2. Environment variables

| Variable | Required | Purpose |
|---|---|---|
| `APP_ENV=production` | yes | Hides errors from browsers (they still go to `storage/logs/app.log`), enforces HTTPS |
| `APP_URL=https://draw.example.com` | yes | Public base URL. Used for the HTTPS redirect and participant links, so a forged `Host` header can't change either. The app refuses to serve in production without an `https://` value |
| `APP_SECRET=<32+ random chars>` | yes | Salts the IP hashes in `rate_limits` (`php -r "echo bin2hex(random_bytes(32));"`) |
| `TRUST_PROXY=1` | only behind a reverse proxy | Believe `X-Forwarded-Proto`. Set it only if the proxy overwrites that header |
| `SECRET_DRAW_DB` | no | Database path (default `storage/secret-draw.sqlite`) |

## 3. Apache virtual host (sample)

```apache
<VirtualHost *:443>
    ServerName draw.example.com
    DocumentRoot /var/www/secret-draw/public
    SSLEngine on
    SSLCertificateFile    /etc/letsencrypt/live/draw.example.com/fullchain.pem
    SSLCertificateKeyFile /etc/letsencrypt/live/draw.example.com/privkey.pem

    SetEnv APP_ENV production
    SetEnv APP_URL https://draw.example.com
    SetEnv APP_SECRET replace-with-64-hex-chars

    <Directory /var/www/secret-draw/public>
        AllowOverride FileInfo      # lets public/.htaccess do the URL rewrites
        Require all granted
        Options -Indexes
    </Directory>
</VirtualHost>

<VirtualHost *:80>
    ServerName draw.example.com
    Redirect permanent / https://draw.example.com/
</VirtualHost>
```

`mod_rewrite` must be enabled. (`SetEnv` values reach PHP through `$_SERVER`, not `getenv()`. If your setup does not expose them to `getenv()`, use `PassEnv`/`SetEnv` with PHP-FPM's `env[...]` instead, or export them in the FPM pool config.)

Recommended `php.ini`: `display_errors=Off`, `log_errors=On`, `expose_php=Off`.

## 4. Backups

```bash
php bin/backup.php 14        # keeps the newest 14 in storage/backups/
```

Schedule it daily (cron: `15 2 * * * php /var/www/secret-draw/bin/backup.php`). A copy is also taken automatically just before assignments are generated (`before-finalize-*.sqlite`). Copy `storage/backups/` off the server regularly.

Restore (stop web traffic first):

```bash
php bin/restore.php storage/backups/<file>.sqlite --yes
```

The file is verified first (integrity check, expected tables, foreign keys). The current database is saved as `pre-restore-*.sqlite` before it is replaced.

## 5. Pre-launch check

```bash
APP_ENV=production APP_URL=https://draw.example.com APP_SECRET=... php bin/check-deploy.php https://draw.example.com
```

It checks the PHP version, error display, URL/secret settings, database location and permissions, an admin account, a recent backup, that `/storage/secret-draw.sqlite`, `/config/app.php` and similar paths are not served, and that plain HTTP redirects to HTTPS. Fix every `FAIL` before sharing links.

## 6. Known limits

- A strict Content-Security-Policy (`default-src 'self'`) is sent on every page. Fonts, CSS and JS are self-hosted and there are no inline scripts or styles, so keep it that way when adding UI: use `data-` attributes and `assets/app.js`, not `onclick=` or `style=`.
- Rate limiting is per client IP; behind a proxy without `TRUST_PROXY`, all visitors share one IP.
- The assignment is a single random cycle: valid and unpredictable, but not uniform over all possible derangements.
