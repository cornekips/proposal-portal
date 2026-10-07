<?php
// ============================================================
// install.php — One-time database setup wizard
// DELETE THIS FILE after installation is complete!
// ============================================================
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/security.php';

$step   = (int)($_GET['step'] ?? 0);
$errors = [];
$done   = false;

if ($step === 1 && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $adminUser  = trim($_POST['admin_user']  ?? '');
    $adminEmail = trim($_POST['admin_email'] ?? '');
    $adminPass  = $_POST['admin_pass']       ?? '';
    $adminPass2 = $_POST['admin_pass2']      ?? '';

    if (strlen($adminUser) < 3)          $errors[] = 'Username must be at least 3 characters.';
    if (!filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) $errors[] = 'Invalid email.';
    if (strlen($adminPass) < 10)         $errors[] = 'Password must be at least 10 characters.';
    if ($adminPass !== $adminPass2)      $errors[] = 'Passwords do not match.';

    if (empty($errors)) {
        try {
            createSchema();
            seedDefaults($adminUser, $adminEmail, $adminPass);
            $done = true;
        } catch (Exception $e) {
            $errors[] = 'Setup failed: ' . $e->getMessage();
        }
    }
}

function createSchema(): void {
    $db = DB::get();
    $sql = file_get_contents(__DIR__ . '/install_schema.sql');
    // Execute each statement
    foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
        if ($stmt) $db->exec($stmt);
    }
}

function seedDefaults(string $user, string $email, string $pass): void {
    // Admin user
    DB::query(
        "INSERT INTO admin_users (username, email, password_hash, full_name, role, active)
         VALUES (?, ?, ?, 'Administrator', 'admin', 1)",
        [$user, $email, Security::hashPassword($pass)]
    );

    // Default hourly rate
    DB::query("INSERT INTO settings (setting_key, setting_value) VALUES ('hourly_rate', '150') ON DUPLICATE KEY UPDATE setting_value = '150'");
    DB::query("INSERT INTO settings (setting_key, setting_value) VALUES ('company_name', '" . COMPANY_NAME . "') ON DUPLICATE KEY UPDATE setting_value=setting_value");
    DB::query("INSERT INTO settings (setting_key, setting_value) VALUES ('proposal_validity_days', '30') ON DUPLICATE KEY UPDATE setting_value=setting_value");

    // Seed policy text from MSP Agreement T&Cs
    $tnc = <<<'EOT'
TERMS AND CONDITIONS

1. Confidentiality. During the term of this Agreement, and thereafter in perpetuity, neither party shall without the prior written consent of the other, disclose to anyone any Confidential Information of the other. "Confidential Information" for the purposes of this Agreement shall include each party's proprietary and confidential information such as, but not limited to, customer lists, business plans, marketing plans, financial information, designs, drawing, specifications, models, software, source codes, and object codes. Confidential Information shall not include any information that You make publicly available or information which becomes publicly available through no act of CHERVIS GROUP or You or is rightfully received by either party from a third party.

2. You and CHERVIS GROUP both agree that they will not solicit for hire and it will not hire or otherwise engage any of each other's employees or contractors, either directly or indirectly during any period services are provided under this agreement.

3. Force Majeure: Neither party shall be liable for any failure or delay in performing obligations under this Agreement to the extent such failure or delay is due to circumstances beyond their reasonable control, including, without limitation, pandemics, fires, floods, wars, civil disturbances, riots or terrorism, blockades, storms, explosions, union protests (whether or not the employees' demands are reasonable and within the party's power to satisfy, acts of any governmental body, failure or delay of third parties or governmental bodies from whom approvals, authorisations, licenses, franchises or permits must be obtained, or inability to obtain labor, materials, equipment, or transportation or illness of CHERVIS GROUP's technical staff (collectively referred to herein as "Unforeseen Events". Each party shall use reasonable efforts to minimise the duration and consequences of any failure of or delay in performance resulting from an Unforeseen Events.

4. If Your work is substantially changed due to an Unforeseen Events, CHERVIS GROUP will evaluate the need for change to IT services to You and related change of managed service fees. Recognising there are ongoing expenses to CHERVIS GROUP of maintaining backups, remote monitoring, other vendor support software/licensing and availability of technicians to service ongoing needs, CHERVIS GROUP will review with You the need for change of fees if any. Late fees will not be charged under an agreed scenario.

5. CHERVIS GROUP shall not be liable to You or any of Your affiliates for any damages, whether incidental, direct, indirect, special, consequential or punitive damages arising out of service or equipment provided by You and not approved by Us, including but not limited to loss of profits or revenue, loss of use of equipment, lost data, or loss to person or property, costs of substitute equipment or other costs even if CHERVIS GROUP has been advised of the possibility of such damages. Regardless of the form of action, CHERVIS GROUP's cumulative liability shall be only for loss or damage directly attributable to negligence of a CHERVIS GROUP employee or contractor, for the cost of restoring the network to its condition prior to the negligence. If a collection action is initiated by either party or if CHERVIS GROUP has to defend any action by You, CHERVIS GROUP is entitled to its reasonable legal fees and expenses to be paid by You.

6. Remote access to personal computers and/or networks. If or when You transition to home or alternative networks, CHERVIS GROUP will make best effort to make connections and serviceability. However, home or alternative networks may not have adequate Internet connectivity and equipment to effectively work. CHERVIS GROUP is not responsible for inadequacies in those home or alternative networks or to secure those connections. Home equipment will not be as secure and may not have CHERVIS GROUP's software and security features. CHERVIS GROUP is not responsible for the security of the home or alternative networks. Work on a home or alternative network unless otherwise included is outside the scope of this Agreement and CHERVIS GROUP may charge hourly rate for work on home or alternative networks.

7. In the event of an Unforeseen Events, CHERVIS GROUP is not required to have technicians work during periods or at places where their safety or health could be in jeopardy and in any event will not require technicians to go on site.

8. You agree to carry liability insurance and property insurance covering any damage to Your network as well as to any of Your customers, suppliers and partners.

9. CHERVIS GROUP may apply changes or additional terms, conditions and provisions to this Agreement upon 30 days advance written notice to You containing the proposed addition or change. If the additions or changes are not objected to then they shall take effect at the end of the 30 days. Within the 30 days You may submit changes or objections to the proposed changes or additional terms. If the parties do not agree on the change or addition then it shall not become part of the Agreement.

10. Failure to pay: If payment is not received 14 days after the invoice date for that month of service CHERVIS GROUP reserves the right to put a hold on rendering on-site and remote services until monthly fee has been paid, provided CHERVIS GROUP gives a five (5) business day notice of late payment. A late payment fee of 10% of the overdue amount will be charged for every overdue invoice.

11. It is understood that any Federal, State or Local Taxes applicable shall be added to each invoice for services or materials provided by CHERVIS GROUP. You shall pay any such taxes unless a valid exemption certificate is provided to CHERVIS GROUP for the jurisdiction of use, except in cases when CHERVIS GROUP procures or sources the incorrect equipment and/or software and/or support services any incorrect items or software shall be returned to CHERVIS GROUP.

12. If You fail to make payment for any services or items purchased, and such failure continues for over 90 days, interest shall accrue on any amount due at the rate of 10% per annum until paid.

13. In the event collection processes are instituted to collect any amounts due from You, We may decide to report You to credit reporting bodies for the amount overdue and You shall pay the costs of collection plus reasonable legal fees.

14. This Agreement is fully assignable by CHERVIS GROUP. Immediately upon assignment the assignee's name, address and contact information shall be provided to You and all the Parties involved. This Agreement shall be fully binding and enforceable as against all permitted assignees and successors in interest.

15. Termination: You may terminate this Agreement with or without cause after the first 1 month of the Agreement have passed, payment of a Termination Fee equal to the amount of the monthly Managed Services fee agreed to in this Agreement. Payment of all past and currently due amounts together with late fees and costs unless You have a valid reason to withhold payment on incomplete tasks. CHERVIS GROUP shall be given a reasonable opportunity to correct any problems.

16. You shall not modify, create any derivative work of, or incorporate any other software into the computer software programs or any portion thereof with the exception of allowing automatic updates to commence or confirming the installation of an automatically scheduled update. Programs must be installed by a CHERVIS GROUP technician or software technical support with a CHERVIS GROUP technician assisting. CHERVIS GROUP shall not be responsible for maintenance of or for repair of errors or malfunctions occasioned by any installation, modification or enhancement to the Programs made by You or by anyone other than CHERVIS GROUP unless CHERVIS GROUP has agreed.

For all other legal information including privacy policy and refund policy, visit https://www.chervisgroup.com/legal
EOT;

    DB::query(
        "INSERT INTO settings (setting_key, setting_value) VALUES ('policy_terms', ?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)",
        [$tnc]
    );
    DB::query(
        "INSERT INTO settings (setting_key, setting_value) VALUES ('policy_privacy_url', 'https://www.chervisgroup.com/legal/privacy-policy/') ON DUPLICATE KEY UPDATE setting_value=setting_value"
    );
    DB::query(
        "INSERT INTO settings (setting_key, setting_value) VALUES ('policy_refund_url', 'https://www.chervisgroup.com/legal/refund-policy/') ON DUPLICATE KEY UPDATE setting_value=setting_value"
    );
    DB::query(
        "INSERT INTO settings (setting_key, setting_value) VALUES ('policy_tnc_url', 'https://www.chervisgroup.com/legal/terms-and-conditions/') ON DUPLICATE KEY UPDATE setting_value=setting_value"
    );

    // Seed service categories and services
    seedServices();
}

function seedServices(): void {
    $categories = [
        ['Platform & Setup',   'Core platform and hosting setup services'],
        ['Design & Development','Website design and custom development'],
        ['Content & SEO',      'Content writing, SEO and digital marketing'],
        ['E-Commerce',         'Online store and payment integration'],
        ['Technical Services', 'Domain, hosting, SSL and email services'],
        ['Maintenance & Support','Ongoing care and support packages'],
        ['Additional Services','Other IT and digital services'],
    ];

    $catIds = [];
    foreach ($categories as [$name, $desc]) {
        DB::query("INSERT INTO service_categories (name, description) VALUES (?, ?)", [$name, $desc]);
        $catIds[$name] = DB::lastId();
    }

    // ── Services data: [category, name, desc, hours_min, hours_max, unit, annual_renewal, renewal_note, notes]
    $services = [
        // Platform & Setup
        ['Platform & Setup', 'WordPress Installation & Configuration', 'Full WordPress CMS installation, security hardening, plugin setup and initial configuration.', 1.5, 2.5, 'fixed', 0, null, 'Industry standard: 1-3 hrs'],
        ['Platform & Setup', 'Theme Installation & Customisation', 'Premium theme setup, colour/font branding, logo placement and layout customisation.', 3.0, 8.0, 'fixed', 0, null, '3-8 hrs depending on complexity'],
        ['Platform & Setup', 'Custom WordPress Theme Development', 'Fully bespoke theme built from a design mockup to pixel-perfect specs.', 20.0, 60.0, 'fixed', 0, null, 'Complex builds 40-80 hrs'],
        ['Platform & Setup', 'Plugin Installation & Configuration', 'Install, activate and configure a WordPress plugin to client requirements.', 0.5, 1.5, 'per_item', 0, null, 'Per plugin'],
        ['Platform & Setup', 'Backup Plugin Setup', 'Install and configure automated backup solution (UpdraftPlus or similar).', 1.0, 2.0, 'fixed', 0, null, ''],
        ['Platform & Setup', 'Security Plugin Setup', 'Install and configure security plugin (Wordfence or iThemes Security).', 1.0, 2.0, 'fixed', 0, null, ''],
        ['Platform & Setup', 'Speed & Performance Optimisation', 'Caching, image compression, minification and CDN setup.', 2.0, 4.0, 'fixed', 0, null, ''],
        ['Platform & Setup', 'Google Analytics 4 Integration', 'GA4 account setup, tracking code installation, goal configuration.', 0.5, 1.5, 'fixed', 0, null, ''],
        ['Platform & Setup', 'Google Search Console Setup', 'Property verification, sitemap submission, crawl error review.', 0.5, 1.0, 'fixed', 0, null, ''],

        // Design & Development
        ['Design & Development', 'Website Page Design & Build (WordPress)', 'Design and build one content page in WordPress including layout, images and text entry.', 0.75, 1.5, 'per_page', 0, null, 'Per page; industry avg 1 hr/page'],
        ['Design & Development', 'Landing Page Design & Build', 'High-converting landing page with form, hero, features and CTA sections.', 4.0, 10.0, 'fixed', 0, null, ''],
        ['Design & Development', 'Custom Home Page Design', 'Fully bespoke home page design and development.', 8.0, 20.0, 'fixed', 0, null, ''],
        ['Design & Development', 'Contact / Enquiry Form', 'Custom contact form with email notification and spam protection.', 1.0, 2.0, 'fixed', 0, null, ''],
        ['Design & Development', 'Booking / Appointment System', 'Online booking integration (Calendly, Acuity or custom).', 4.0, 12.0, 'fixed', 0, null, ''],
        ['Design & Development', 'Mobile Responsiveness Testing & Fixes', 'Ensure site renders correctly on phones and tablets.', 1.5, 3.0, 'fixed', 0, null, 'Per page group'],
        ['Design & Development', 'Cross-Browser Testing', 'Test and fix across Chrome, Firefox, Safari, Edge.', 1.0, 2.0, 'fixed', 0, null, ''],
        ['Design & Development', 'Logo Design', 'Professional logo design with multiple concepts and revisions.', 4.0, 12.0, 'fixed', 0, null, ''],
        ['Design & Development', 'Social Media Banner / Graphics Pack', 'Branded social media images (Facebook, Instagram, LinkedIn covers).', 2.0, 4.0, 'fixed', 0, null, ''],
        ['Design & Development', 'Image Sourcing & Optimisation', 'Source royalty-free images, resize and compress for web.', 0.5, 1.0, 'per_item', 0, null, 'Per image'],
        ['Design & Development', 'Custom JavaScript / Interactivity', 'Custom interactive features, animations or front-end logic.', 3.0, 8.0, 'fixed', 0, null, 'Per feature'],
        ['Design & Development', 'API Integration (Third-party)', 'Integrate an external API (CRM, payment, maps, etc.).', 4.0, 12.0, 'fixed', 0, null, 'Per integration'],
        ['Design & Development', 'Multilingual Site Setup', 'Configure WPML or Polylang for multi-language support.', 3.0, 6.0, 'fixed', 0, null, ''],

        // Content & SEO
        ['Content & SEO', 'Content Writing (per page, ~500 words)', 'Professional copywriting tailored to the business and audience.', 2.0, 3.0, 'per_page', 0, null, 'Industry avg 2-3 hrs per 500w page'],
        ['Content & SEO', 'SEO On-Page Optimisation (per page)', 'Keyword research, meta tags, headings, alt text and schema markup.', 1.0, 2.0, 'per_page', 0, null, ''],
        ['Content & SEO', 'SEO Plugin Setup (Yoast / RankMath)', 'Full plugin configuration, sitemap, robots.txt and schema.', 1.0, 2.0, 'fixed', 0, null, ''],
        ['Content & SEO', 'Google My Business Setup & Optimisation', 'Create/claim listing, add photos, categories and business info.', 1.0, 2.0, 'fixed', 0, null, ''],
        ['Content & SEO', 'Social Media Integration', 'Add social sharing buttons, feeds and follow links.', 0.5, 1.5, 'per_item', 0, null, 'Per platform'],
        ['Content & SEO', 'Blog Setup & First 3 Posts', 'Blog section creation plus three initial keyword-targeted posts.', 3.0, 5.0, 'fixed', 0, null, ''],
        ['Content & SEO', 'Monthly SEO Reporting & Maintenance', 'Monthly keyword tracking, traffic report and on-page improvements.', 2.0, 4.0, 'fixed', 1, 'Annual subscription — renews yearly', 'Billed monthly; annual commitment'],

        // E-Commerce
        ['E-Commerce', 'WooCommerce Installation & Setup', 'WooCommerce plugin, payment gateway, tax and shipping configuration.', 6.0, 12.0, 'fixed', 0, null, ''],
        ['E-Commerce', 'Product Entry (per 10 products)', 'Create product listings with images, descriptions and pricing.', 1.0, 2.0, 'per_item', 0, null, 'Per 10 products'],
        ['E-Commerce', 'Payment Gateway Integration', 'Stripe, PayPal or eWAY integration with test and live configuration.', 3.0, 6.0, 'fixed', 0, null, 'Per gateway'],
        ['E-Commerce', 'Shipping & Tax Configuration', 'Zones, rates, GST setup and tax class configuration.', 1.5, 3.0, 'fixed', 0, null, ''],
        ['E-Commerce', 'Custom E-Commerce Development', 'Bespoke store features beyond standard WooCommerce.', 20.0, 60.0, 'fixed', 0, null, ''],

        // Technical Services
        ['Technical Services', 'Domain Name Registration', 'Register a domain name on behalf of client (annual renewal applies).', 0.25, 0.5, 'fixed', 1, 'Domain must be renewed annually — cost passed through at market rate', 'Renewal reminder sent 60 days before expiry'],
        ['Technical Services', 'DNS Configuration', 'Configure DNS records (A, MX, CNAME, TXT) for domain.', 0.5, 1.0, 'fixed', 0, null, ''],
        ['Technical Services', 'Web Hosting Setup (Plesk/cPanel)', 'Set up hosting account, FTP, database and email on server.', 1.0, 2.0, 'fixed', 1, 'Hosting renews annually — cost passed through', ''],
        ['Technical Services', 'SSL Certificate Installation', 'Install and configure SSL/TLS certificate for HTTPS.', 0.5, 1.0, 'fixed', 1, 'SSL certificate renews annually', 'Let\'s Encrypt or commercial cert'],
        ['Technical Services', 'Business Email Account Setup', 'Create professional email account(s) and configure clients.', 0.25, 0.5, 'per_item', 1, 'Email hosting renews annually', 'Per account'],
        ['Technical Services', 'Google Workspace Setup', 'Gmail, Drive, Calendar and Meet configuration for business.', 2.0, 4.0, 'fixed', 1, 'Google Workspace subscription renews annually', ''],
        ['Technical Services', 'Website Migration', 'Migrate existing website from another host to new server.', 2.0, 6.0, 'fixed', 0, null, 'Complexity-dependent'],
        ['Technical Services', 'Database Setup & Configuration', 'MySQL database creation, user permissions and initial schema.', 1.0, 2.0, 'fixed', 0, null, ''],
        ['Technical Services', 'CDN Setup (Cloudflare)', 'Cloudflare account, DNS proxy, caching and DDoS protection.', 1.0, 2.0, 'fixed', 0, null, 'Free plan available'],

        // Maintenance & Support
        ['Maintenance & Support', 'Website Maintenance Plan (Monthly)', 'Updates, backups, uptime monitoring and minor content changes each month.', 2.0, 4.0, 'fixed', 1, 'Monthly maintenance plan — annual commitment', ''],
        ['Maintenance & Support', 'WordPress Core & Plugin Updates', 'Apply pending core, theme and plugin updates with pre-update backup.', 1.0, 2.0, 'fixed', 0, null, ''],
        ['Maintenance & Support', 'Security Audit & Hardening', 'Full site security review, malware scan and remediation.', 2.0, 4.0, 'fixed', 0, null, ''],
        ['Maintenance & Support', 'Website Redesign Consultation', 'Strategy session to plan a redesign or major overhaul.', 1.0, 2.0, 'fixed', 0, null, ''],
        ['Maintenance & Support', 'Training Session (WordPress CMS)', 'One-on-one training for client to manage their own content.', 1.0, 2.0, 'fixed', 0, null, 'Per session'],

        // Additional Services
        ['Additional Services', 'IT Consultation (per hour)', 'General technology consulting and advice.', 1.0, 1.0, 'per_hour', 0, null, ''],
        ['Additional Services', 'Social Media Account Setup', 'Create and brand social media profiles.', 1.0, 2.0, 'per_item', 0, null, 'Per platform'],
        ['Additional Services', 'Email Marketing Setup (Mailchimp/Klaviyo)', 'Account setup, list import, template design and first campaign.', 3.0, 6.0, 'fixed', 1, 'Email platform subscription renews annually', ''],
        ['Additional Services', 'Live Chat Integration', 'Install and configure live chat widget (Tidio, Crisp, etc.).', 1.0, 2.0, 'fixed', 0, null, ''],
        ['Additional Services', 'NDIS / Aged Care Compliance Review', 'Review website for WCAG 2.1 AA accessibility compliance.', 3.0, 6.0, 'fixed', 0, null, 'Relevant for healthcare clients'],
        ['Additional Services', 'Privacy Policy & Terms Page Setup', 'Add legally-worded privacy policy and T&Cs pages to the site.', 0.5, 1.0, 'fixed', 0, null, ''],
        ['Additional Services', 'Print-Ready Business Card / Flyer Design', 'Design business cards or flyers matching website branding.', 2.0, 5.0, 'fixed', 0, null, ''],
    ];

    foreach ($services as $s) {
        [$cat, $name, $desc, $hMin, $hMax, $unit, $annual, $renewalNote, $notes] = $s;
        $midHours = round(($hMin + $hMax) / 2, 2);
        DB::query(
            "INSERT INTO services (category_id, name, description, estimated_hours, hours_min, hours_max, unit, annual_renewal, renewal_note, notes, sort_order, active)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 1)",
            [$catIds[$cat], $name, $desc, $midHours, $hMin, $hMax, $unit, $annual, $renewalNote, $notes]
        );
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Proposal Portal — Setup</title>
<style>
  * { box-sizing: border-box; margin: 0; padding: 0; }
  body { font-family: system-ui, sans-serif; background: #1A173A; min-height: 100vh; display: flex; align-items: center; justify-content: center; }
  .card { background: #fff; border-radius: 12px; padding: 40px; width: 100%; max-width: 500px; box-shadow: 0 20px 60px rgba(0,0,0,.4); }
  h1 { color: #1A173A; font-size: 1.5rem; margin-bottom: 8px; }
  p.sub { color: #666; font-size: .9rem; margin-bottom: 24px; }
  label { display: block; font-size: .85rem; font-weight: 600; color: #333; margin-bottom: 4px; }
  input { width: 100%; border: 1.5px solid #ddd; border-radius: 8px; padding: 10px 14px; font-size: .95rem; margin-bottom: 16px; transition: border-color .2s; }
  input:focus { outline: none; border-color: #f85353; }
  .btn { width: 100%; background: #f85353; color: #fff; border: none; border-radius: 8px; padding: 12px; font-size: 1rem; font-weight: 600; cursor: pointer; }
  .btn:hover { background: #e03e3e; }
  .error { background: #fff0f0; border: 1px solid #f85353; border-radius: 8px; padding: 12px; margin-bottom: 16px; color: #c00; font-size: .9rem; }
  .success { background: #f0fff4; border: 1px solid #22c55e; border-radius: 8px; padding: 20px; text-align: center; }
  .success h2 { color: #16a34a; margin-bottom: 8px; }
  .success a { color: #f85353; font-weight: 600; }
  .accent { color: #f85353; }
  .warn { background: #fffbeb; border: 1px solid #f59e0b; border-radius: 8px; padding: 12px; margin-top: 16px; font-size: .85rem; color: #92400e; }
</style>
</head>
<body>
<div class="card">
  <?php if ($done): ?>
    <div class="success">
      <h2>✓ Installation Complete</h2>
      <p>Your Proposal Portal is ready.</p>
      <br>
      <p><a href="/admin/login.php">→ Go to Admin Login</a></p>
      <p><a href="/index.php">→ Go to Calculator</a></p>
      <div class="warn">⚠ <strong>Security:</strong> Delete <code>install.php</code> and <code>install_schema.sql</code> from your server immediately!</div>
    </div>
  <?php else: ?>
    <h1><span class="accent">Chervis Group</span> Proposal Portal</h1>
    <p class="sub">First-time setup — create your administrator account.</p>

    <?php if ($errors): ?>
    <div class="error">
      <?php foreach ($errors as $e): ?><div>• <?= htmlspecialchars($e) ?></div><?php endforeach; ?>
    </div>
    <?php endif; ?>

    <form method="POST" action="?step=1">
      <label>Admin Username</label>
      <input type="text" name="admin_user" value="<?= htmlspecialchars($_POST['admin_user'] ?? '') ?>" required minlength="3" autocomplete="off">

      <label>Admin Email</label>
      <input type="email" name="admin_email" value="<?= htmlspecialchars($_POST['admin_email'] ?? '') ?>" required autocomplete="off">

      <label>Password (min. 10 characters)</label>
      <input type="password" name="admin_pass" required minlength="10" autocomplete="new-password">

      <label>Confirm Password</label>
      <input type="password" name="admin_pass2" required minlength="10" autocomplete="new-password">

      <button class="btn" type="submit">Create Portal &amp; Install Database</button>
    </form>
  <?php endif; ?>
</div>
</body>
</html>
