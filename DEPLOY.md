# Chervis Group Proposal Portal — Deployment Guide

## Requirements
- PHP 8.1+
- MySQL 5.7+ / MariaDB 10.3+
- Apache with mod_rewrite (or Nginx equivalent)
- Composer (for PDF/email libraries)
- SSL certificate (required — HTTPS enforced)

---

## Step 1: Upload Files
Upload the entire `proposal-portal/` folder to your Plesk web root (e.g. `httpdocs/` or a subdomain like `proposals.chervisgroup.com`).

---

## Step 2: Install Dependencies (via SSH or Plesk Terminal)
```bash
cd /var/www/vhosts/proposals.chervisgroup.com/httpdocs
composer install --no-dev --optimize-autoloader
```

---

## Step 3: Create Database in Plesk
1. Log into Plesk → Databases → Add Database
2. Database name: `proposal_portal`
3. Create a dedicated user (e.g. `proposal_user`) with a strong password
4. Grant the user all privileges on the database

---

## Step 4: Configure the Application
Edit `includes/config.php`:
```php
define('DB_HOST', 'localhost');
define('DB_NAME', 'proposal_portal');
define('DB_USER', 'proposal_user');
define('DB_PASS', 'YOUR_STRONG_PASSWORD_HERE');
define('APP_URL',  'https://proposals.chervisgroup.com');
define('COMPANY_ABN', 'XX XXX XXX XXX');  // Your actual ABN
```

---

## Step 5: Set File Permissions
```bash
chmod 750 storage/
chmod 750 storage/proposals/
chmod 750 storage/logs/
chown -R www-data:www-data storage/
```

---

## Step 6: Run the Installer
Navigate to: `https://proposals.chervisgroup.com/install.php`

1. Enter your admin username, email and password (min. 10 characters)
2. Click "Create Portal & Install Database"
3. The installer creates all tables and seeds 50+ services with time estimates

**CRITICAL: Delete `install.php` and `install_schema.sql` immediately after installation!**
```bash
rm install.php install_schema.sql
```

---

## Step 7: Configure SMTP (for email sending)
In Admin → Settings, set your SMTP credentials (or configure in `includes/config.php`).

For Plesk servers, you can typically use `localhost` SMTP or configure an external provider like SendGrid, Mailgun or Google Workspace.

---

## Step 8: Set Hourly Rate
1. Go to Admin → Settings
2. Set your hourly rate (default: $150/hr)
3. This single rate applies to all services

---

## Nginx Configuration (if not using Apache)
`.htaccess` is only read when **Apache** serves the request. If nginx serves static
files or runs PHP-FPM directly, `.htaccess` (including `includes/.htaccess` and
`vendor/.htaccess`) is ignored and the paths below are downloadable/executable
by URL. Each `includes/*.php` file also refuses direct requests as a second layer,
but the nginx deny below is the real fix.

If your Plesk server uses Nginx, add this to your site config:
```nginx
location ~ /\.git(/|$) { deny all; }
location ~* \.(sql|md|log)$ { deny all; }
location ^~ /includes/ { deny all; }
location ^~ /storage/ { deny all; }
location ^~ /vendor/ { deny all; }
location / {
    try_files $uri $uri/ /index.php?$query_string;
}
location ~ \.php$ {
    fastcgi_pass unix:/var/run/php/php8.1-fpm.sock;
    fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    include fastcgi_params;
}
```

### Plesk
In Plesk go to **Websites & Domains → (domain) → Apache & nginx Settings** and paste the
five `location` deny lines above into **Additional nginx directives**. Then test:
`/DEPLOY.md`, `/install_schema.sql`, `/includes/auth.php` and `/vendor/autoload.php`
must all return 403/404, not 200 or a blank page.

If that page offers **Proxy mode** and **Serve static files directly by nginx**, either
leave the directives above in place (they apply either way) or turn proxy mode on so
Apache handles requests and `.htaccess` is honoured.

---

## Security Checklist
- [x] All SQL queries use PDO prepared statements
- [x] CSRF tokens on all forms and API calls
- [x] Passwords hashed with bcrypt (cost 12)
- [x] Rate limiting on login (5 attempts / 15 min)
- [x] Session hijacking prevention (token regeneration)
- [x] Secure, HttpOnly, SameSite=Strict session cookies
- [x] XSS prevention (htmlspecialchars on all output)
- [x] Security headers (HSTS, X-Frame-Options, CSP, etc.)
- [x] Directory listing disabled
- [x] Sensitive paths blocked (.htaccess, includes/, storage/, vendor/)
- [x] Error display disabled in production
- [x] Audit logging of all admin actions
- [x] Input validation on all endpoints
- [ ] Set up daily backups in Plesk
- [ ] Configure fail2ban for brute force protection
- [ ] Enable Plesk WAF (Web Application Firewall)
- [ ] Review and tighten CSP headers for your specific domain
- [ ] Configure SSL with TLS 1.2+ only in Plesk

---

## Default Services Seeded
The installer pre-populates 50+ services across 7 categories:
1. **Platform & Setup** — WordPress, themes, plugins, Google Analytics
2. **Design & Development** — Pages, landing pages, custom dev, logo, APIs
3. **Content & SEO** — Copywriting, SEO, Google My Business, blog
4. **E-Commerce** — WooCommerce, products, payment gateways
5. **Technical Services** — Domain, DNS, hosting, SSL, email, CDN
6. **Maintenance & Support** — Updates, security audits, training
7. **Additional Services** — IT consulting, social media, email marketing

Time estimates are based on industry research and professional web development standards.

---

## URL Structure
- `/` — Public calculator (customer-facing)
- `/admin/login.php` — Admin login
- `/admin/dashboard.php` — Dashboard
- `/admin/proposals.php` — Proposal management
- `/admin/services.php` — Service management
- `/admin/settings.php` — Settings (hourly rate, policies, etc.)

---

## Support
Contact: info@chervisgroup.com | (02) 9000 1104
