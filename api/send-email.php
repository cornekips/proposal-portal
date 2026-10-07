<?php
// ============================================================
// api/send-email.php — Send proposal PDF via HTML email
// ============================================================
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

Auth::startSecureSession();
Auth::requireLogin();
header('Content-Type: application/json');

$body  = json_decode(file_get_contents('php://input'), true) ?? [];
$token = $body['csrf_token'] ?? '';
if (!Security::verifyCsrfToken($token)) {
    Security::jsonResponse(false, 'Invalid CSRF token.', null, 403);
}

$id      = Security::sanitizeInt($body['id']      ?? 0);
$toEmail = trim($body['email']   ?? '');
$subject = trim($body['subject'] ?? '');
$msgText = trim($body['message'] ?? '');

if (!$id || !$toEmail || !$subject) {
    Security::jsonResponse(false, 'Missing required fields (ID, email, subject).', null, 400);
}
if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
    Security::jsonResponse(false, 'Invalid email address.', null, 400);
}

$proposal = DB::fetchOne(
    "SELECT p.*, c.name AS client_name FROM proposals p
     JOIN customers c ON c.id=p.customer_id WHERE p.id=?",
    [$id]
);
if (!$proposal) Security::jsonResponse(false, 'Proposal not found.', null, 404);

if (!$proposal['pdf_path'] || !file_exists($proposal['pdf_path'])) {
    Security::jsonResponse(false, 'PDF not found. Please click "Generate PDF" first, then send.', null, 400);
}

$pdfPath     = $proposal['pdf_path'];
$pdfFilename = 'Proposal_' . $proposal['proposal_number'] . '.pdf';

// ── Logo ──────────────────────────────────────────────────────
$logoFile = getSetting('company_logo', '');
$logoPath = $logoFile ? (STORAGE_PATH . '/logos/' . basename($logoFile)) : '';
if ($logoPath && !file_exists($logoPath)) $logoPath = '';

// ── Build HTML email ──────────────────────────────────────────
$companyName = getSetting('company_name', COMPANY_NAME);
$validDays   = getSetting('proposal_validity_days', '30');

// Convert plain-text message lines to HTML paragraphs
$htmlMsg = implode('', array_map(
    fn($line) => $line === '' ? '</p><p style="margin:0 0 14px">' : htmlspecialchars($line, ENT_QUOTES),
    explode("\n", $msgText)
));
$htmlMsg = '<p style="margin:0 0 14px">' . $htmlMsg . '</p>';

$hasLogo   = (bool)$logoPath;
$logoBlock = $hasLogo
    ? '<img src="cid:company_logo" alt="' . htmlspecialchars($companyName) . '" style="max-height:52px;max-width:200px;object-fit:contain;display:block">'
    : '<span style="font-size:20px;font-weight:700;color:#1A173A;letter-spacing:-0.5px">' . htmlspecialchars($companyName) . '</span>';

$validUntil = $proposal['valid_until']
    ? date('d M Y', strtotime($proposal['valid_until']))
    : date('d M Y', strtotime('+' . $validDays . ' days'));

$total = '$' . number_format((float)$proposal['total_cost'], 2);

$htmlBody = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>{$subject}</title>
</head>
<body style="margin:0;padding:0;background:#ffffff;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif">

<table width="100%" cellpadding="0" cellspacing="0">
  <tr><td align="center">
  <table width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%">

    <!-- Header -->
    <tr>
      <td style="background:#ffffff;padding:28px 36px;border-bottom:3px solid #f85353">
        <table width="100%" cellpadding="0" cellspacing="0">
          <tr>
            <td style="vertical-align:middle">{$logoBlock}</td>
            <td align="right" style="vertical-align:middle">
              <span style="background:#f85353;color:#fff;font-size:11px;font-weight:700;padding:4px 10px;letter-spacing:.5px">PROPOSAL</span>
            </td>
          </tr>
        </table>
      </td>
    </tr>

    <!-- Proposal summary band -->
    <tr>
      <td style="background:#1A173A;padding:20px 36px">
        <table width="100%" cellpadding="0" cellspacing="0">
          <tr>
            <td style="color:#ffa996;font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:.8px;padding-bottom:6px">
              Proposal Reference
            </td>
          </tr>
          <tr>
            <td style="color:#ffffff;font-size:22px;font-weight:700;padding-bottom:14px">
              {$proposal['proposal_number']}
            </td>
          </tr>
          <tr>
            <td>
              <table cellpadding="0" cellspacing="0">
                <tr>
                  <td style="padding-right:28px">
                    <div style="color:#9ca3c4;font-size:11px;margin-bottom:2px">TOTAL (inc. GST)</div>
                    <div style="color:#f85353;font-size:18px;font-weight:700">{$total}</div>
                  </td>
                  <td style="padding-right:28px">
                    <div style="color:#9ca3c4;font-size:11px;margin-bottom:2px">VALID UNTIL</div>
                    <div style="color:#ffffff;font-size:14px;font-weight:600">{$validUntil}</div>
                  </td>
                  <td>
                    <div style="color:#9ca3c4;font-size:11px;margin-bottom:2px">PLATFORM</div>
                    <div style="color:#ffffff;font-size:14px;font-weight:600">{$proposal['platform_type']}</div>
                  </td>
                </tr>
              </table>
            </td>
          </tr>
        </table>
      </td>
    </tr>

    <!-- Body -->
    <tr>
      <td style="background:#ffffff;padding:32px 36px;font-size:15px;line-height:1.7;color:#374151">
        {$htmlMsg}

        <!-- PDF callout -->
        <table width="100%" cellpadding="0" cellspacing="0" style="margin:24px 0">
          <tr>
            <td style="background:#fef2f2;border-left:4px solid #f85353;padding:16px 20px">
              <div style="font-size:13px;font-weight:700;color:#1A173A;margin-bottom:4px">📎 Proposal PDF Attached</div>
              <div style="font-size:13px;color:#6b7280">Your full itemised proposal with pricing, time estimates and terms is attached to this email as a PDF.</div>
            </td>
          </tr>
        </table>

        <p style="margin:0;font-size:13px;color:#9ca3af;border-top:1px solid #f3f4f6;padding-top:20px">
          This proposal was prepared exclusively for <strong>{$proposal['business_name']}</strong> and is valid for {$validDays} days from the date of issue.
          If you have any questions, reply to this email or call us directly.
        </p>
      </td>
    </tr>

    <!-- Footer -->
    <tr>
      <td style="background:#f9f9fc;padding:20px 36px;border-top:1px solid #e5e7eb">
        <table width="100%" cellpadding="0" cellspacing="0">
          <tr>
            <td style="font-size:12px;color:#6b7280;line-height:1.6">
              <strong style="color:#1A173A">{$companyName}</strong><br>
              📞 <a href="tel:{$proposal['phone']}" style="color:#6b7280;text-decoration:none">{COMPANY_PHONE}</a> &nbsp;·&nbsp;
              ✉️ <a href="mailto:{COMPANY_EMAIL}" style="color:#f85353;text-decoration:none">{COMPANY_EMAIL}</a>
            </td>
            <td align="right" style="font-size:11px;color:#9ca3af;vertical-align:top">
              <a href="{POLICY_PRIVACY}" style="color:#9ca3af;text-decoration:none">Privacy</a> &nbsp;·&nbsp;
              <a href="{POLICY_TNC}" style="color:#9ca3af;text-decoration:none">T&amp;Cs</a>
            </td>
          </tr>
        </table>
      </td>
    </tr>

  </table>
  </td></tr>
</table>

</body>
</html>
HTML;

// Replace placeholders
$htmlBody = str_replace(
    ['{COMPANY_PHONE}', '{COMPANY_EMAIL}', '{POLICY_PRIVACY}', '{POLICY_TNC}'],
    [
        htmlspecialchars(COMPANY_PHONE),
        htmlspecialchars(COMPANY_EMAIL),
        htmlspecialchars(getSetting('policy_privacy_url', '#')),
        htmlspecialchars(getSetting('policy_tnc_url', '#')),
    ],
    $htmlBody
);

// ── Determine transport ────────────────────────────────────────
$smtpHost = getSetting('smtp_host', '');
$smtpAuth = getSetting('smtp_auth', '0') === '1';
$useSmtp  = ($smtpHost !== '' && $smtpHost !== 'localhost') || $smtpAuth;

$phpmailerPath = __DIR__ . '/../vendor/phpmailer/phpmailer/src/PHPMailer.php';

if (file_exists($phpmailerPath)) {
    require_once $phpmailerPath;
    require_once __DIR__ . '/../vendor/phpmailer/phpmailer/src/SMTP.php';
    require_once __DIR__ . '/../vendor/phpmailer/phpmailer/src/Exception.php';

    $mail = new PHPMailer\PHPMailer\PHPMailer(true);
    try {
        if ($useSmtp) {
            $mail->isSMTP();
            $mail->Host       = $smtpHost;
            $mail->SMTPAuth   = $smtpAuth;
            $mail->Username   = getSetting('smtp_user', '');
            $mail->Password   = getSetting('smtp_pass', '');
            $mail->SMTPSecure = getSetting('smtp_secure', 'tls');
            $mail->Port       = (int) getSetting('smtp_port', '587');
            $mail->Timeout    = 15;
        } else {
            $mail->isSendmail();
        }

        $mail->setFrom(MAIL_FROM, MAIL_FROM_NAME);
        $mail->addAddress($toEmail);
        $mail->addReplyTo(MAIL_REPLY_TO, MAIL_FROM_NAME);
        $mail->Subject = $subject;

        // HTML + plain text alternative
        $mail->isHTML(true);
        $mail->Body    = $htmlBody;
        $mail->AltBody = $msgText;

        // Embed logo (CID) so it shows in email clients without loading external images
        if ($hasLogo) {
            $mail->addEmbeddedImage($logoPath, 'company_logo', basename($logoPath));
        }

        // Attach PDF
        $mail->addAttachment($pdfPath, $pdfFilename);

        $mail->send();
        finishSend($id, $proposal['proposal_number']);
    } catch (\Exception $e) {
        // Sendmail failed? Try raw mail() as last resort
        if (!$useSmtp) {
            sendViaMail($toEmail, $subject, $msgText, $pdfPath, $pdfFilename, $id, $proposal['proposal_number']);
        }
        Security::jsonResponse(false, 'Email error: ' . $mail->ErrorInfo, null, 500);
    }
} else {
    sendViaMail($toEmail, $subject, $msgText, $pdfPath, $pdfFilename, $id, $proposal['proposal_number']);
}

// ── Helpers ────────────────────────────────────────────────────
function finishSend(int $id, string $num): never {
    DB::query(
        "UPDATE proposals SET status='sent', sent_at=NOW() WHERE id=? AND status IN ('finalised','draft')",
        [$id]
    );
    Security::auditLog('PROPOSAL_SENT', 'proposals', $id, $num);
    Security::jsonResponse(true, 'Proposal emailed successfully.');
}

function sendViaMail(
    string $to, string $subject, string $body,
    string $pdfPath, string $pdfFilename,
    int $id, string $num
): never {
    $boundary = md5(uniqid((string)time(), true));
    $encoded  = base64_encode((string)file_get_contents($pdfPath));
    $chunks   = chunk_split($encoded, 76, "\r\n");

    $headers  = "From: " . MAIL_FROM_NAME . " <" . MAIL_FROM . ">\r\n";
    $headers .= "Reply-To: " . MAIL_REPLY_TO . "\r\n";
    $headers .= "MIME-Version: 1.0\r\n";
    $headers .= "Content-Type: multipart/mixed; boundary=\"{$boundary}\"\r\n";
    $headers .= "X-Mailer: PHP/" . PHP_VERSION;

    $mime  = "--{$boundary}\r\n";
    $mime .= "Content-Type: text/plain; charset=UTF-8\r\n";
    $mime .= "Content-Transfer-Encoding: 7bit\r\n\r\n";
    $mime .= $body . "\r\n\r\n";
    $mime .= "--{$boundary}\r\n";
    $mime .= "Content-Type: application/pdf; name=\"{$pdfFilename}\"\r\n";
    $mime .= "Content-Disposition: attachment; filename=\"{$pdfFilename}\"\r\n";
    $mime .= "Content-Transfer-Encoding: base64\r\n\r\n";
    $mime .= $chunks;
    $mime .= "--{$boundary}--";

    if (mail($to, $subject, $mime, $headers)) {
        finishSend($id, $num);
    } else {
        Security::jsonResponse(false, 'Mail delivery failed. Check Plesk outbound mail settings or configure SMTP in Admin → Settings.', null, 500);
    }
}
