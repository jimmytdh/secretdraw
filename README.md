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
- A fixed LAN address (this guide uses `http://192.168.5.2:91`, plain HTTP). `production` mode forces HTTPS, so for the public internet use a domain and HTTPS instead (see Notes)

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

## Deploy to an Nginx server (Ubuntu, LAN on port 91)

The app is served over plain HTTP at `http://192.168.5.2:91`. Replace the IP with your server's if it differs.

### 1. Install packages

```bash
sudo apt update
sudo apt install nginx php8.2-fpm php8.2-sqlite3 php8.2-mbstring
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
    listen 91;
    server_name _;  # reachable at http://192.168.5.2:91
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

### 5. App settings

Nginx doesn't pass environment variables to PHP here, so the settings are hardcoded in `config/app.php`. Edit it before uploading:

```php
'env'    => 'development',               // plain HTTP; 'production' forces HTTPS
'secret' => '<64 random hex chars>',     // php -r "echo bin2hex(random_bytes(32));"
'url'    => 'http://192.168.5.2:91',     // no trailing slash
```

`url` is used for participant links, so it must be the address people open. With `development`, PHP errors show in the browser (they are also logged to `storage/logs/app.log`). Don't commit the file once it holds the secret.

### 6. Enable the site and open the port

```bash
sudo ln -s /etc/nginx/sites-available/secret-draw /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
sudo ufw allow 91/tcp
```

Then open http://192.168.5.2:91/admin/login from any device on the network.

### 7. Create the database and admin

```bash
cd /var/www/secret-draw
sudo -u www-data php bin/init-db.php
sudo -u www-data php bin/create-admin.php
```

### 8. Smoke test

Log in at `/admin/login`, create an event with two or more participants, generate assignments, open the event and try a participant link on another device. Check `storage/logs/app.log` if anything looks wrong.

(`bin/check-deploy.php` is meant for production mode with HTTPS and will report failures in this setup.)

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

- Plain HTTP means admin passwords and participant links can be read by anyone on the same network. Fine for a trusted LAN. For the internet, add a domain and certbot, then set `env` to `production` and `url` to the `https://` address.
- The document root must be `public/`. Never serve the project root: it would expose the SQLite database and config.
- The CSP is strict (`default-src 'self'`): no inline scripts or styles. Add UI behaviour in `public/assets/app.js`.
- Rate limiting is per client IP; behind a proxy without `TRUST_PROXY`, all visitors share one IP.

More detail is in [docs/](docs/): `DEPLOYMENT.md`, `BUSINESS_RULES.md`, `DATABASE_SCHEMA.md`, `API_DOCUMENTATION.md`.
