# Deployment notes

**Local demo (XAMPP):** see README.

**Production checklist**
1. PHP 8.1+ with `pdo_mysql, mbstring, fileinfo, openssl`; MySQL 8. Create a DB user with only `SELECT, INSERT, UPDATE, DELETE` (not DDL) on `ridebuddy`.
2. `config.php` **outside** the web root (path `../ridebuddy-private/config.php` relative to `htdocs`, or env `RIDEBUDDY_CONFIG`). `env=production`, a 64-hex `secret_key`, `sms.driver` = real gateway, `demo_gps=false`, `app_origin` = your https site. The app throws at startup if demo mode is on in production.
3. Only `backend/public` is web-served (Apache vhost DocumentRoot or alias to `/api`). `storage_dir` must be outside any web root, writable by PHP only.
4. `npm run build` in `frontend`; serve `dist/` as static files with SPA fallback to `index.html`, and `/api` proxied to the PHP app.
5. Suggested headers: `Strict-Transport-Security`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: no-referrer`, CSP allowing `tile.openstreetmap.org` images and fonts.googleapis/gstatic.
6. Hourly `php backend/cli/cleanup.php`. Back up the DB nightly. Do **not** run `seed.sql` / `seed_extra.php` in production (the latter refuses).
7. Replace the demo staff accounts: delete the seeded rows and insert real staff with `password_hash()`; each enrols TOTP at first login.
