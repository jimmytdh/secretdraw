# Secret Draw

A small PHP app for running a secret gift draw (monito/monita, Secret Santa).

An admin creates an event and adds participants (real name, codename, wishlist). The app matches everyone with one recipient at random, nobody with themselves. Each participant gets a private link. Opening it reveals their recipient's codename and wishlist.

## Features

- Admin login; events move through `draft → finalized → open → closed`
- Participants: real name, codename and wishlist (items 1 and 2 required, item 3 optional)
- Live search and a reveal-status filter on the participants page; mobile-friendly table
- Random single-cycle assignment, locked once generated
- Private, unguessable participant links (only a SHA-256 hash is stored, so a lost link needs a new one)
- CSV export, automatic backup before assignments are generated, rate limiting, strict CSP

## Requirements

- PHP 8.2 with `pdo_sqlite` and `mbstring`
- Nginx (or Apache) with the document root set to `public/`
- HTTPS (the app refuses to serve in production without it)

## Run locally

```bash
php bin/init-db.php        # create storage/secret-draw.sqlite
php bin/create-admin.php   # create the first admin
php -S localhost:8000 -t public tests/router.php
```

Then open http://localhost:8000/admin/login.

## Project layout

| Path | Purpose |
|---|---|
| `public/` | Web root: pages, `assets/` (CSS/JS), `.htaccess` (Apache rewrites) |
| `includes/` | App logic (auth, events, participants, draw, assignments, backup) |
| `config/` | `app.php` (env settings), `database.php` |
| `database/schema.sql` | SQLite schema |
| `storage/` | Database, `backups/`, `logs/` (must be writable, never web-served) |
| `bin/` | CLI: `init-db`, `create-admin`, `backup`, `restore`, `check-deploy` |
| `docs/` | Detailed documentation |

## Deploy to an Nginx server (Ubuntu VPS)

Assumes a domain (for example `draw.example.com`) already points at the server.

### 1. Install packages

```bash
sudo apt update
sudo apt install nginx php8.2-fpm php8.2-sqlite3 php8.2-mbstring certbot python3-certbot-nginx
```

### 2. Upload the project

Copy it to `/var/www/secret-draw`, leaving out tests, docs and your local database:

```bash
rsync -av --exclude tests --exclude docs --exclude 'storage/*.sqlite' ./ user@server:/var/www/secret-draw/
```

### 3. Permissions

Only `storage/` needs to be writable:

```bash
sudo chown -R www-data:www-data /var/www/secret-draw/storage
sudo chmod -R u+rwX /var/www/secret-draw/storage
```

### 4. Nginx site

Nginx ignores `.htaccess`, so the URL rewrites live here. Create `/etc/nginx/sites-available/secret-draw`:

```nginx
server {
    listen 80;
    server_name draw.example.com;
    root /var/www/secret-draw/public;
    index index.php;

    rewrite ^/admin/events/(\d+)/export\.csv$ /admin/event-export.php?id=$1 last;
    rewrite ^/admin/events/(\d+)/([a-z-]+)$ /admin/event-$2.php?id=$1 last;
    rewrite ^/admin/participants/(\d+)/([a-z-]+)$ /admin/participant-$2.php?id=$1 last;
    rewrite ^/admin/([a-z-]+)$ /admin/$1.php last;
    rewrite ^/draw/([^/]+)/reveal$ /draw-reveal.php?token=$1 last;
    rewrite ^/draw/([^/]+)$ /draw.php?token=$1 last;

    location / { try_files $uri $uri/ =404; }
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.2-fpm.sock;
    }
    location ~ /\.ht { deny all; }
}
```

### 5. Environment variables

Set these in the PHP-FPM pool (`/etc/php/8.2/fpm/pool.d/www.conf`). The app reads them with `getenv()`:

```ini
env[APP_ENV] = production
env[APP_URL] = https://draw.example.com
env[APP_SECRET] = <64 random hex chars>
```

Generate the secret with `php -r "echo bin2hex(random_bytes(32));"`, then restart PHP:

```bash
sudo systemctl restart php8.2-fpm
```

| Variable | Purpose |
|---|---|
| `APP_ENV=production` | Hides errors from browsers (still logged to `storage/logs/app.log`) and enforces HTTPS |
| `APP_URL` | Public base URL, used for the HTTPS redirect and participant links. No trailing slash |
| `APP_SECRET` | Salts the stored IP hashes |
| `TRUST_PROXY=1` | Only if behind a reverse proxy that sets `X-Forwarded-Proto` |

### 6. Enable the site and get HTTPS

```bash
sudo ln -s /etc/nginx/sites-available/secret-draw /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
sudo certbot --nginx -d draw.example.com
```

### 7. Create the database and admin

```bash
cd /var/www/secret-draw
sudo -u www-data php bin/init-db.php
sudo -u www-data php bin/create-admin.php
```

### 8. Pre-launch check

```bash
APP_ENV=production APP_URL=https://draw.example.com APP_SECRET=<same secret> \
  php bin/check-deploy.php https://draw.example.com
```

Fix every `FAIL` before sharing any links. It checks the PHP version, settings, database permissions, that `storage/` and `config/` are not served, and the HTTPS redirect.

### 9. Backups

```bash
php bin/backup.php 14      # keep the newest 14 in storage/backups/
```

Schedule it daily with cron, and copy `storage/backups/` off the server regularly:

```bash
(sudo crontab -l 2>/dev/null; echo "15 2 * * * sudo -u www-data php /var/www/secret-draw/bin/backup.php 14") | sudo crontab -
```

Restore (stop web traffic first): `php bin/restore.php storage/backups/<file>.sqlite --yes`

## Notes

- The document root must be `public/`. Never serve the project root: it would expose the SQLite database and config.
- The CSP is strict (`default-src 'self'`): no inline scripts or styles. Add UI behaviour in `public/assets/app.js`.
- Rate limiting is per client IP; behind a proxy without `TRUST_PROXY`, all visitors share one IP.

More detail is in [docs/](docs/): `DEPLOYMENT.md`, `BUSINESS_RULES.md`, `DATABASE_SCHEMA.md`, `API_DOCUMENTATION.md`.
