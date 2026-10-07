<?php
// ============================================================
// api/generate-pdf.php — Generate proposal PDF using TCPDF
// Requires: composer require tecnickcom/tcpdf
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

$id = Security::sanitizeInt($body['id'] ?? 0);
if (!$id) Security::jsonResponse(false, 'Invalid proposal ID.', null, 400);

$proposal = DB::fetchOne(
    "SELECT p.*, c.name AS client_name, c.business_name, c.abn, c.email, c.phone,
            c.address, c.city, c.state, c.postcode, c.website, c.notes AS client_notes
     FROM proposals p JOIN customers c ON c.id=p.customer_id WHERE p.id=?",
    [$id]
);
if (!$proposal) Security::jsonResponse(false, 'Proposal not found.', null, 404);

$items = DB::fetchAll("SELECT * FROM proposal_items WHERE proposal_id=? ORDER BY sort_order,id", [$id]);

// Load settings
$companyName  = getSetting('company_name', COMPANY_NAME);
$showHours    = getSetting('show_hours_on_pdf', '1') === '1';
$policyText   = getSetting('policy_terms', '');
$privacyUrl   = getSetting('policy_privacy_url', 'https://www.chervisgroup.com/legal/privacy-policy/');
$tncUrl       = getSetting('policy_tnc_url', 'https://www.chervisgroup.com/legal/terms-and-conditions/');
$refundUrl    = getSetting('policy_refund_url', 'https://www.chervisgroup.com/legal/refund-policy/');
$validityDays = getSetting('proposal_validity_days', '30');

// Check TCPDF is available
$tcpdfPath = __DIR__ . '/../vendor/tecnickcom/tcpdf/tcpdf.php';
if (!file_exists($tcpdfPath)) {
    Security::jsonResponse(false, 'PDF library not installed. Run: composer require tecnickcom/tcpdf', null, 500);
}

require_once $tcpdfPath;

// ── Build PDF ─────────────────────────────────────────────────

class ProposalPDF extends TCPDF {
    public string $companyName = '';
    public string $proposalNum = '';
    public string $logoPath    = '';

    public function Header() {
        $pageW = $this->getPageWidth();

        if ($this->logoPath && file_exists($this->logoPath)) {
            // ── White header with logo ──────────────────────────
            $this->SetFillColor(255, 255, 255);
            $this->Rect(0, 0, $pageW, 22, 'F');

            // Logo — auto-width from height 14mm, 4mm from top
            try {
                $this->Image($this->logoPath, 10, 4, 0, 14);
            } catch (\Exception $e) {
                // Logo unreadable — fall back to text
                $this->SetFont('helvetica', 'B', 11);
                $this->SetTextColor(26, 23, 58);
                $this->SetXY(10, 8);
                $this->Cell(80, 6, $this->companyName, 0, 0, 'L');
            }

            // Proposal number — right side, dark
            $this->SetFont('helvetica', 'B', 8);
            $this->SetTextColor(248, 83, 83); // primary red
            $this->SetXY(-82, 7);
            $this->Cell(72, 5, 'PROPOSAL ' . $this->proposalNum, 0, 0, 'R');

            $this->SetFont('helvetica', '', 7);
            $this->SetTextColor(150, 150, 170);
            $this->SetXY(-82, 13);
            $this->Cell(72, 5, 'Page ' . $this->getAliasNumPage() . ' of ' . $this->getAliasNbPages(), 0, 0, 'R');

            // Bottom rule in primary red
            $this->SetDrawColor(248, 83, 83);
            $this->SetLineWidth(0.6);
            $this->Line(0, 22, $pageW, 22);
            $this->SetLineWidth(0.2);
            $this->SetDrawColor(200, 200, 200);
        } else {
            // ── Dark header (no logo) ───────────────────────────
            $this->SetFillColor(26, 23, 58);
            $this->Rect(0, 0, $pageW, 22, 'F');

            $this->SetFillColor(248, 83, 83);
            $this->RoundedRect(10, 5, 12, 12, 2, '1111', 'F');
            $this->SetFont('helvetica', 'B', 9);
            $this->SetTextColor(255, 255, 255);
            $this->SetXY(10, 8);
            $this->Cell(12, 6, 'C', 0, 0, 'C');

            $this->SetFont('helvetica', 'B', 11);
            $this->SetTextColor(255, 255, 255);
            $this->SetXY(25, 6);
            $this->Cell(100, 6, $this->companyName, 0, 0, 'L');

            $this->SetFont('helvetica', '', 8);
            $this->SetTextColor(255, 169, 150);
            $this->SetXY(-80, 8);
            $this->Cell(70, 5, 'PROPOSAL ' . $this->proposalNum, 0, 0, 'R');

            $this->SetXY(-80, 13);
            $this->SetTextColor(200, 200, 220);
            $this->Cell(70, 5, 'Page ' . $this->getAliasNumPage() . ' of ' . $this->getAliasNbPages(), 0, 0, 'R');
        }
    }

    public function Footer() {
        $this->SetY(-14);
        $this->SetFont('helvetica', '', 7);
        $this->SetFillColor(26, 23, 58);
        $this->Rect(0, $this->getPageHeight()-16, $this->getPageWidth(), 16, 'F');
        $this->SetTextColor(160, 160, 180);
        $this->SetXY(10, $this->getPageHeight()-12);
        $this->Cell(0, 5, COMPANY_PHONE . '  |  ' . COMPANY_EMAIL . '  |  ' . COMPANY_WEBSITE, 0, 0, 'C');
    }
}

// Decode HTML entities stored in DB before passing to TCPDF
function pdfStr(?string $s): string {
    return html_entity_decode($s ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

// Resolve logo path
$logoFile = getSetting('company_logo', '');
$logoPath = $logoFile ? (STORAGE_PATH . '/logos/' . basename($logoFile)) : '';
if ($logoPath && !file_exists($logoPath)) $logoPath = '';

$pdf = new ProposalPDF('P', 'mm', 'A4', true, 'UTF-8', false);
$pdf->companyName = $companyName;
$pdf->proposalNum = $proposal['proposal_number'];
$pdf->logoPath    = $logoPath;

$pdf->SetCreator($companyName);
$pdf->SetAuthor($companyName);
$pdf->SetTitle('Proposal ' . $proposal['proposal_number']);
$pdf->SetSubject('Website Development Proposal');
$pdf->SetKeywords('proposal, website, development');
$pdf->setPrintHeader(true);
$pdf->setPrintFooter(true);
$pdf->SetMargins(12, 26, 12);
$pdf->SetHeaderMargin(5);
$pdf->SetFooterMargin(10);
$pdf->SetAutoPageBreak(true, 20);
$pdf->setImageScale(PDF_IMAGE_SCALE_RATIO);
$pdf->SetFont('helvetica', '', 9);
$pdf->AddPage();

// ── Helper colours ─────────────────────────────────
$colPrimary = [248, 83,  83];   // #f85353
$colDark    = [26,  23,  58];   // #1A173A
$colAccent  = [255, 169, 150];  // #ffa996
$colLight   = [249, 249, 252];
$colBorder  = [229, 231, 235];
$colMuted   = [107, 114, 128];
$colText    = [30,  30,  46];
$colWhite   = [255, 255, 255];
$colGreen   = [22,  163, 74];
$colAmber   = [217, 119, 6];

$pw = $pdf->getPageWidth() - 24; // usable width

// ── SECTION: Cover / Title ─────────────────────────
// Hero band
$pdf->SetFillColor(...$colLight);
$pdf->Rect(12, 28, $pw, 48, 'F');

$pdf->SetFont('helvetica', 'B', 20);
$pdf->SetTextColor(...$colPrimary);
$pdf->SetXY(16, 32);
$pdf->Cell($pw - 8, 10, 'WEBSITE DEVELOPMENT', 0, 1, 'L');
$pdf->SetFont('helvetica', 'B', 20);
$pdf->SetTextColor(...$colDark);
$pdf->SetX(16);
$pdf->Cell($pw - 8, 10, 'PROPOSAL', 0, 1, 'L');

$pdf->SetFont('helvetica', '', 9);
$pdf->SetTextColor(...$colMuted);
$pdf->SetX(16);
$pdf->Cell($pw, 7, 'Prepared by ' . $companyName . ' · ' . date('d F Y'), 0, 1, 'L');

// Status badge
$pdf->SetFillColor(...$colPrimary);
$pdf->RoundedRect(16, 64, 30, 7, 2, '1111', 'F');
$pdf->SetFont('helvetica', 'B', 7);
$pdf->SetTextColor(...$colWhite);
$pdf->SetXY(16, 65.5);
$pdf->Cell(30, 4, strtoupper($proposal['status']), 0, 0, 'C');

$pdf->Ln(28);

// ── SECTION: Two-column info ───────────────────────
$colW = ($pw - 6) / 2;

// Client box
$pdf->SetFillColor(...$colLight);
$pdf->RoundedRect(12, $pdf->GetY(), $colW, 38, 3, '1111', 'F');
$pdf->SetFont('helvetica', 'B', 8);
$pdf->SetTextColor(...$colPrimary);
$pdf->SetXY(16, $pdf->GetY() + 3);
$pdf->Cell($colW - 8, 5, 'PREPARED FOR', 0, 1);
$pdf->SetFont('helvetica', 'B', 10);
$pdf->SetTextColor(...$colDark);
$pdf->SetX(16);
$pdf->Cell($colW - 8, 6, pdfStr($proposal['business_name']), 0, 1);
$pdf->SetFont('helvetica', '', 8);
$pdf->SetTextColor(...$colMuted);
$pdf->SetX(16);
$pdf->Cell($colW - 8, 5, pdfStr($proposal['client_name']), 0, 1);
if ($proposal['abn']) { $pdf->SetX(16); $pdf->Cell($colW-8, 5, 'ABN: ' . pdfStr($proposal['abn']), 0, 1); }
$pdf->SetX(16);
$pdf->Cell($colW - 8, 5, pdfStr($proposal['email']), 0, 1);
if ($proposal['phone']) { $pdf->SetX(16); $pdf->Cell($colW-8, 5, pdfStr($proposal['phone']), 0, 1); }

// Proposal details box
$boxY = $pdf->GetY() - 30; // align with client box
$pdf->SetFillColor(26, 23, 58);
$pdf->RoundedRect(12 + $colW + 6, $boxY, $colW, 38, 3, '1111', 'F');
$pdf->SetFont('helvetica', 'B', 8);
$pdf->SetTextColor(...$colAccent);
$pdf->SetXY(12 + $colW + 10, $boxY + 3);
$pdf->Cell($colW - 8, 5, 'PROPOSAL DETAILS', 0, 1);

$details = [
    'Proposal #'  => $proposal['proposal_number'],
    'Date'        => date('d M Y', strtotime($proposal['created_at'])),
    'Valid Until' => $proposal['valid_until'] ? date('d M Y', strtotime($proposal['valid_until'])) : 'N/A',
    'Platform'    => $proposal['platform_type'] ?: 'To be confirmed',
];
$pdf->SetFont('helvetica', '', 8);
foreach ($details as $k => $v) {
    $pdf->SetTextColor(...$colAccent);
    $pdf->SetX(12 + $colW + 10);
    $pdf->Cell(30, 5, $k . ':', 0, 0);
    $pdf->SetTextColor(...$colWhite);
    $pdf->Cell($colW - 38, 5, $v, 0, 1);
}

$pdf->Ln(14);
$pdf->SetTextColor(...$colText);

// ── SECTION: Services Table ─────────────────────────────────
$pdf->SetFont('helvetica', 'B', 10);
$pdf->SetTextColor(...$colDark);
$pdf->Cell($pw, 7, 'Services & Deliverables', 0, 1, 'L');
$pdf->SetDrawColor(...$colPrimary);
$pdf->Line(12, $pdf->GetY(), 12 + 40, $pdf->GetY());
$pdf->Ln(4);

// 'Rate' column removed — hourly rate is confidential
$colWidths = $showHours
    ? [$pw * 0.42, $pw * 0.10, $pw * 0.13, $pw * 0.14, $pw * 0.21]
    : [$pw * 0.58, $pw * 0.14, $pw * 0.28];
$headers = $showHours
    ? ['Service / Item', 'Qty', 'Est. Hrs', 'Total Hrs', 'Total (ex. GST)']
    : ['Service / Item', 'Qty', 'Total (ex. GST)'];

// Draw table header band
$tableHeaderY = $pdf->GetY();

function drawTableHeader(ProposalPDF $pdf, array $colWidths, array $headers, array $colDark, array $colWhite, float $pw): void {
    $pdf->SetFillColor(...$colDark);
    $pdf->Rect(12, $pdf->GetY(), $pw, 7, 'F');
    $pdf->SetTextColor(...$colWhite);
    $pdf->SetFont('helvetica', 'B', 8);
    foreach (array_values($headers) as $i => $h) {
        $pdf->Cell($colWidths[$i], 7, $h, 0, 0, $i === 0 ? 'L' : 'R');
    }
    $pdf->Ln(7);
}

drawTableHeader($pdf, $colWidths, $headers, $colDark, $colWhite, $pw);

// Items — height-aware rendering
$rowNum  = 0;
$renewal = [];

foreach ($items as $item) {
    $rowNum++;

    $nameText = pdfStr($item['name']);
    $rawDesc  = $item['description'] ? pdfStr(mb_substr($item['description'], 0, 120)) : '';
    // Renewal tag appended inline if needed
    $renewalTag = $item['annual_renewal'] ? ' [Annual renewal]' : '';

    // Pre-calculate heights
    $pdf->SetFont('helvetica', 'B', 8);
    $nameH = $pdf->getStringHeight($colWidths[0] - 4, $nameText);

    $descH = 0;
    if ($rawDesc) {
        $pdf->SetFont('helvetica', 'I', 7);
        $descH = $pdf->getStringHeight($colWidths[0] - 4, $rawDesc . $renewalTag);
    }

    $rowH = max(10, $nameH + $descH + 3); // min 10mm, 3mm padding

    // Page break check — reprint header on new page
    if ($pdf->GetY() + $rowH > $pdf->getPageHeight() - 28) {
        $pdf->AddPage();
        drawTableHeader($pdf, $colWidths, $headers, $colDark, $colWhite, $pw);
        $rowNum = 1; // reset stripe
    }

    $y0 = $pdf->GetY();
    $bg = $rowNum % 2 === 0 ? $colLight : $colWhite;

    // Background rect for entire row
    $pdf->SetFillColor(...$bg);
    $pdf->Rect(12, $y0, $pw, $rowH, 'F');

    // Name — left column, top-aligned
    $pdf->SetFont('helvetica', 'B', 8);
    $pdf->SetTextColor(...$colDark);
    $pdf->SetXY(14, $y0 + 1.5);
    $pdf->MultiCell($colWidths[0] - 4, 5, $nameText, 0, 'L', false, 1);

    // Description + renewal tag
    if ($rawDesc) {
        $pdf->SetFont('helvetica', 'I', 7);
        $pdf->SetTextColor($item['annual_renewal'] ? $colAmber[0] : $colMuted[0],
                           $item['annual_renewal'] ? $colAmber[1] : $colMuted[1],
                           $item['annual_renewal'] ? $colAmber[2] : $colMuted[2]);
        $pdf->SetX(14);
        $pdf->MultiCell($colWidths[0] - 4, 4, $rawDesc . $renewalTag, 0, 'L', false, 1);
    } elseif ($item['annual_renewal']) {
        $pdf->SetFont('helvetica', 'I', 7);
        $pdf->SetTextColor(...$colAmber);
        $pdf->SetX(14);
        $pdf->MultiCell($colWidths[0] - 4, 4, '[Annual renewal]', 0, 'L', false, 1);
    }

    // Data cells — vertically centred in row
    $cellY = $y0 + ($rowH / 2) - 2.5;
    $pdf->SetFont('helvetica', '', 8);
    $pdf->SetTextColor(...$colText);

    if ($showHours) {
        // Columns: Qty | Est. Hrs | Total Hrs | Total (ex. GST)
        $pdf->SetXY(12 + $colWidths[0], $cellY);
        $pdf->Cell($colWidths[1], 5, number_format((float)$item['quantity'], 1), 0, 0, 'R');
        $pdf->Cell($colWidths[2], 5, formatHours((float)$item['estimated_hours']), 0, 0, 'R');
        $pdf->Cell($colWidths[3], 5, formatHours((float)$item['total_hours']), 0, 0, 'R');
        $pdf->SetFont('helvetica', 'B', 8);
        $pdf->SetTextColor(...$colPrimary);
        $pdf->Cell($colWidths[4], 5, '$' . number_format((float)$item['total_cost'], 2), 0, 0, 'R');
    } else {
        // Columns: Qty | Total (ex. GST)
        $pdf->SetXY(12 + $colWidths[0], $cellY);
        $pdf->Cell($colWidths[1], 5, number_format((float)$item['quantity'], 1), 0, 0, 'R');
        $pdf->SetFont('helvetica', 'B', 8);
        $pdf->SetTextColor(...$colPrimary);
        $pdf->Cell($colWidths[2], 5, '$' . number_format((float)$item['total_cost'], 2), 0, 0, 'R');
    }

    // Advance Y to end of row
    $pdf->SetXY(12, $y0 + $rowH);

    if ($item['annual_renewal']) {
        $renewal[] = $item;
    }
}

// Total rows
$pdf->Ln(2);
$pdf->SetDrawColor(...$colBorder);
$pdf->Line(12, $pdf->GetY(), 12 + $pw, $pdf->GetY());
$pdf->Ln(3);

$totals = [
    ['Subtotal (ex. GST)',                 '$' . number_format($proposal['subtotal'], 2), false, false],
];
if ($proposal['discount_percent'] > 0) {
    $totals[] = ['Discount (' . $proposal['discount_percent'] . '%)', '–$' . number_format($proposal['discount_amount'], 2), false, true];
}
$totals[] = ['GST (10%)', '$' . number_format($proposal['gst_amount'], 2), false, false];
$totals[] = ['TOTAL (inc. GST)', '$' . number_format($proposal['total_cost'], 2), true, false];

foreach ($totals as [$label, $val, $isBold, $isDisc]) {
    $pdf->SetFont('helvetica', $isBold ? 'B' : '', $isBold ? 9 : 8);
    $pdf->SetTextColor(...($isBold ? $colPrimary : ($isDisc ? $colGreen : $colText)));
    $pdf->Cell($pw - 50, 6, $label . ':', 0, 0, 'R');
    $pdf->SetFont('helvetica', 'B', $isBold ? 10 : 8);
    $pdf->Cell(50, 6, $val, 0, 1, 'R');
}

$pdf->Ln(4);

// ── SECTION: Annual Renewals ───────────────────────
if (!empty($renewal)) {
    $pdf->AddPage();
    $pdf->SetFont('helvetica', 'B', 10);
    $pdf->SetTextColor(...$colDark);
    $pdf->Cell($pw, 7, 'Annual Renewal Services', 0, 1, 'L');
    $pdf->SetDrawColor(...$colAmber);
    $pdf->Line(12, $pdf->GetY(), 52, $pdf->GetY());
    $pdf->Ln(4);

    $pdf->SetFillColor(255, 247, 237);
    $pdf->RoundedRect(12, $pdf->GetY(), $pw, 12 + count($renewal) * 10, 3, '1111', 'F');
    $pdf->SetFont('helvetica', '', 8);
    $pdf->SetTextColor(146, 64, 14);
    $pdf->SetX(16);
    $pdf->MultiCell($pw - 8, 5, "The following items listed below require annual renewal. These are ongoing costs in addition to the one-time development fees shown above. You will be notified prior to each renewal date.", 0, 'L');
    $pdf->Ln(3);

    foreach ($renewal as $item) {
        $pdf->SetFont('helvetica', 'B', 8);
        $pdf->SetTextColor(...$colDark);
        $pdf->SetX(16);
        $pdf->Cell($pw * 0.5, 7, '🔄 ' . $item['name'], 0, 0, 'L');
        $pdf->SetFont('helvetica', '', 8);
        $pdf->SetTextColor(...$colMuted);
        if ($item['renewal_note']) {
            $pdf->Cell($pw * 0.35, 7, pdfStr($item['renewal_note']), 0, 0, 'L');
        }
        $pdf->SetFont('helvetica', 'B', 8);
        $pdf->SetTextColor(...$colAmber);
        $pdf->Cell($pw * 0.15, 7, '$' . number_format($item['total_cost'], 2) . '/yr', 0, 1, 'R');
    }

    $pdf->Ln(3);
    $pdf->SetFont('helvetica', 'B', 9);
    $pdf->SetTextColor(192, 36, 12);
    $pdf->Cell($pw - 10, 7, 'Estimated Total Annual Renewals: $' . number_format($proposal['annual_renewal_total'], 2), 0, 1, 'R');
    $pdf->Ln(6);
}

// ── SECTION: Notes ─────────────────────────────────
if ($proposal['notes']) {
    $pdf->SetFont('helvetica', 'B', 10);
    $pdf->SetTextColor(...$colDark);
    $pdf->Cell($pw, 7, 'Notes', 0, 1, 'L');
    $pdf->SetFont('helvetica', '', 8);
    $pdf->SetTextColor(...$colText);
    $pdf->SetFillColor(...$colLight);
    $pdf->RoundedRect(12, $pdf->GetY(), $pw, 12, 3, '1111', 'F');
    $pdf->SetXY(16, $pdf->GetY() + 3);
    $pdf->MultiCell($pw - 8, 5, pdfStr($proposal['notes']), 0, 'L');
    $pdf->Ln(8);
}

// ── SECTION: How to Proceed ────────────────────────
$pdf->SetFont('helvetica', 'B', 10);
$pdf->SetTextColor(...$colDark);
$pdf->Cell($pw, 7, 'How to Proceed', 0, 1, 'L');
$pdf->SetFont('helvetica', '', 8);
$pdf->SetTextColor(...$colText);
$steps = [
    '1. Review this proposal and contact us with any questions.',
    '2. Once you are happy, confirm your acceptance via email to ' . COMPANY_EMAIL,
    '3. A 50% deposit invoice will be issued to commence work.',
    '4. Development begins and milestone payments apply per agreement.',
    '5. Final delivery and handover upon receipt of final payment.',
];
foreach ($steps as $step) {
    $pdf->SetX(16);
    $pdf->Cell($pw - 8, 6, $step, 0, 1, 'L');
}
$pdf->Ln(8);

// ── SECTION: Acceptance block ──────────────────────
$pdf->SetFillColor(...$colLight);
$pdf->RoundedRect(12, $pdf->GetY(), $pw, 28, 3, '1111', 'F');
$pdf->SetFont('helvetica', 'B', 9);
$pdf->SetTextColor(...$colDark);
$pdf->SetXY(16, $pdf->GetY() + 4);
$pdf->Cell($pw - 8, 6, 'Acceptance of Proposal', 0, 1, 'L');
$pdf->SetFont('helvetica', '', 8);
$pdf->SetTextColor(...$colMuted);
$pdf->SetX(16);
$pdf->MultiCell($pw - 8, 5, 'By signing below, you agree to the terms and conditions of this proposal. This proposal is valid for ' . $validityDays . ' days from the date of issue.', 0, 'L');
$pdf->Ln(6);
$sigY = $pdf->GetY();
$pdf->SetFont('helvetica', '', 8);
$pdf->SetTextColor(...$colMuted);
$pdf->SetX(16); $pdf->Cell(80, 5, 'Client Signature: ____________________________', 0, 0);
$pdf->Cell(60, 5, 'Date: ___________________', 0, 1);
$pdf->SetX(16); $pdf->Cell(80, 5, 'Print Name: ____________________________', 0, 0);
$pdf->Cell(60, 5, 'Company: ' . pdfStr($proposal['business_name']), 0, 1);

// ── SECTION: Policies (full page) ─────────────────
if ($policyText) {
    $pdf->AddPage();
    $pdf->SetFont('helvetica', 'B', 12);
    $pdf->SetFillColor(...$colDark);
    $pdf->SetTextColor(...$colWhite);
    $pdf->Rect(12, $pdf->GetY(), $pw, 10, 'F');
    $pdf->SetX(16);
    $pdf->Cell($pw - 8, 10, 'TERMS AND CONDITIONS & POLICIES', 0, 1, 'L');
    $pdf->Ln(4);

    $pdf->SetFont('helvetica', '', 8);
    $pdf->SetTextColor(...$colText);
    $pdf->SetXY(12, $pdf->GetY());
    $pdf->MultiCell($pw, 4.5, $policyText, 0, 'L');

    $pdf->Ln(6);
    $pdf->SetFont('helvetica', 'B', 8);
    $pdf->SetTextColor(...$colDark);
    $pdf->Cell($pw, 6, 'Full Policy Documents Available Online:', 0, 1, 'L');
    $pdf->SetFont('helvetica', '', 8);
    $pdf->SetTextColor(...[59, 130, 246]);
    $pdf->Cell($pw, 5, 'Privacy Policy: ' . $privacyUrl, 0, 1, 'L');
    $pdf->Cell($pw, 5, 'Terms & Conditions: ' . $tncUrl, 0, 1, 'L');
    $pdf->Cell($pw, 5, 'Refund Policy: ' . $refundUrl, 0, 1, 'L');
}

// ── Save PDF ────────────────────────────────────────
if (!is_dir(PDF_STORAGE)) {
    mkdir(PDF_STORAGE, 0750, true);
}
$filename = 'proposal_' . $proposal['proposal_number'] . '_' . date('Ymd') . '.pdf';
$filepath = PDF_STORAGE . '/' . $filename;
$pdf->Output($filepath, 'F');

// Update proposal record
DB::query("UPDATE proposals SET pdf_path=? WHERE id=?", [$filepath, $id]);

// Return authenticated download URL (storage/ is blocked by .htaccess)
$pdfUrl = APP_URL . '/api/download-pdf.php?id=' . $id;

Security::auditLog('PDF_GENERATED', 'proposals', $id, $proposal['proposal_number']);
Security::jsonResponse(true, 'PDF generated.', ['pdf_url' => $pdfUrl, 'filename' => $filename]);
