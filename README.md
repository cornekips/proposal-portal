# Chervis Group Proposal Portal

A website cost calculator and proposal portal for Chervis Group. Customers use a public calculator to build a project estimate. Staff review, finalise and send the resulting proposals from an admin area.

## Features

- **Public calculator** (`index.php`): customers pick services, see a live estimate and submit a draft proposal.
- **Admin portal** (`admin/`): dashboard, proposals, customers, services, categories and settings.
- **Proposal PDFs**: generated with TCPDF, downloadable by logged-in staff.
- **Email**: proposals are sent as PDF attachments through PHPMailer using SMTP settings stored in the portal.
- **Roles**: `admin` users can change settings and upload the logo; `staff` users can work with proposals and customers.

## Tech stack

- PHP 8.1+ (no framework)
- MySQL / MariaDB via PDO
- Vanilla JavaScript and CSS
- Composer packages: `tecnickcom/tcpdf`, `phpmailer/phpmailer`

## Project layout

```
admin/       Admin pages (login, dashboard, proposals, customers, services, settings)
api/         JSON endpoints (proposals, services, settings, PDF, email, logo upload)
assets/      CSS and JavaScript
includes/    Config, database, auth, security helpers (never served directly)
storage/     Generated PDFs, uploaded logos and logs (not tracked in git)
index.php    Public calculator
install_schema.sql   Database schema
DEPLOY.md    Deployment guide
```

## Getting started

1. Copy `includes/config.example.php` to `includes/config.php` and fill in the database, URL and company details. `config.php` is gitignored and must never be committed.
2. Create the database and load `install_schema.sql`, then create the first admin user.
3. Install dependencies:
   ```bash
   composer install --no-dev --optimize-autoloader
   ```
4. Make `storage/` and its subfolders writable by the web server.
5. Point the web server at the project folder and open the site over HTTPS.

See [DEPLOY.md](DEPLOY.md) for the full Plesk deployment steps, including the nginx rules.

## Security notes

- Keep `includes/config.php`, `storage/` and `vendor/` out of public reach. `.htaccess` blocks them on Apache. On nginx or Plesk you must also add the deny rules from `DEPLOY.md`, because nginx ignores `.htaccess`.
- Do not leave `install_schema.sql` or documentation files in the web root of a live site. The Plesk deployment action removes them after each deploy.
- Set `DEBUG_MODE` to `false` in production.
- All state-changing requests need a CSRF token, and admin-only actions check the user's role on the server.

## Deployment

The `main` branch is deployed automatically by Plesk Git to `portal.chervis.com`. Push to `main` to deploy. Take a backup before large changes.

<!-- Deployment webhook test: 2026-10-08 -->

## Contact

Chervis Group — info@chervisgroup.com
