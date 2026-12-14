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

- PHP 8.4 with `pdo_sqlite` and `mbstring`
- Apache with `mod_rewrite` (most shared hosts) or Nginx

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

## Deploy to free shared hosting (InfinityFree and similar)

No command line needed. Works on Apache hosts with PHP 8.2+ and the `pdo_sqlite` extension.

1. **Make the upload package.** `secret-draw-upload.zip` (next to this folder) already leaves out tests, docs and your local database.
2. **Upload.** Unzip it and upload everything, including the hidden `.htaccess` files, into the site's `htdocs/` (or `public_html/`) folder with FTP or the host's File Manager. Do not upload only `public/`: the root `.htaccess` serves the site from `public/` and keeps `storage/`, `config/` and `includes/` unreachable.
3. **Check the host has SQLite.** Open `https://your-site/setup.php`. If it says `pdo_sqlite` is missing, choose a different host.
4. **Run setup.** On the setup page, create the admin username and a password of 12+ characters. It creates the database, saves the settings (random secret, your site URL, HTTPS if available) in `config/local.php`, and deletes itself. If it can't delete itself, delete `setup.php` yourself. Do this straight away: whoever opens the page first creates the admin.
5. **Sign in** at `/admin/login`.

If setup says the database can't be written, make the `storage/` folder writable (permissions 755 or 775) in the File Manager.

Download `storage/secret-draw.sqlite` over FTP now and then as a backup. Free hosts do not back up for you.

## Deploy to your own Nginx server (Ubuntu VPS or LAN)

Use this when you control the server.

1. Install: `sudo apt install nginx php8.4-fpm php8.4-sqlite3 php8.4-mbstring`
2. Copy the project to `/var/www/secretdraw`, then `sudo chown -R www-data:www-data storage`.
3. Nginx ignores `.htaccess`, so put the rewrites in the site config (`/etc/nginx/sites-available/secret-draw`), with the document root set to `public/`:

```nginx
server {
    listen 91;                 # or 80/443
    server_name _;
    root /var/www/secretdraw/public;
    index index.php;
    charset utf-8;

    rewrite ^/admin/events/(\d+)/export\.csv$ /admin/event-export.php?id=$1 last;
    rewrite ^/admin/events/(\d+)/([a-z-]+)$ /admin/event-$2.php?id=$1 last;
    rewrite ^/admin/participants/(\d+)/([a-z-]+)$ /admin/participant-$2.php?id=$1 last;
    rewrite ^/admin/([a-z-]+)$ /admin/$1.php last;
    rewrite ^/draw/([^/]+)/reveal$ /draw-reveal.php?token=$1 last;
    rewrite ^/draw/([^/]+)$ /draw.php?token=$1 last;

    location / { try_files $uri $uri/ =404; }
    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
    }
    location ~ /\.ht { deny all; }
}
```

4. Enable it: `sudo ln -s /etc/nginx/sites-available/secret-draw /etc/nginx/sites-enabled/ && sudo nginx -t && sudo systemctl reload nginx`
5. Create the database and admin: open `http://your-server:91/setup.php` (same as above), or run `sudo -u www-data php bin/init-db.php` and `sudo -u www-data php bin/create-admin.php`.
6. Backups: `php bin/backup.php 14` daily from cron. Restore with `php bin/restore.php <file> --yes`.

## Settings

Order of precedence: environment variables, then `config/local.php` (written by `setup.php`; edit it by hand to change them).

| Key (env var) | Purpose |
|---|---|
| `env` (`APP_ENV`) | `production` hides errors and forces HTTPS; `development` shows errors and allows plain HTTP |
| `url` (`APP_URL`) | Public base URL used for participant links, no trailing slash. Must be `https://` in production |
| `secret` (`APP_SECRET`) | Salts the stored IP hashes |
| `trust_proxy` (`TRUST_PROXY=1`) | Only behind a proxy/WAF that sets `X-Forwarded-Proto` and strips client copies |

## Notes

- Plain HTTP means admin passwords and participant links can be read by anyone on the same network. Fine for a trusted LAN. For the internet, add a domain and certbot, then set `env` to `production` and `url` to the `https://` address.
- The document root must be `public/`. Never serve the project root: it would expose the SQLite database and config.
- The CSP is strict (`default-src 'self'`): no inline scripts or styles. Add UI behaviour in `public/assets/app.js`.
- Rate limiting is per client IP; behind a proxy without `TRUST_PROXY`, all visitors share one IP.

More detail is in [docs/](docs/): `DEPLOYMENT.md`, `BUSINESS_RULES.md`, `DATABASE_SCHEMA.md`, `API_DOCUMENTATION.md`.
