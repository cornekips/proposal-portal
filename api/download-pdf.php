<?php
// ============================================================
// api/download-pdf.php — Authenticated PDF streamer
// Serves PDFs from protected storage/ through admin auth only
// ============================================================
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

Auth::startSecureSession();
Auth::requireLogin();

$id = Security::sanitizeInt($_GET['id'] ?? 0);
if (!$id) {
    http_response_code(400);
    exit('Invalid proposal ID.');
}

$proposal = DB::fetchOne(
    "SELECT id, proposal_number, pdf_path FROM proposals WHERE id=?",
    [$id]
);

if (!$proposal) {
    http_response_code(404);
    exit('Proposal not found.');
}

$pdfPath = $proposal['pdf_path'];

// Prevent path traversal — pdf_path must live inside PDF_STORAGE
$realStorage = realpath(PDF_STORAGE);
$realPdf     = realpath($pdfPath);

if (!$realPdf || !$realStorage || strpos($realPdf, $realStorage) !== 0) {
    http_response_code(403);
    exit('Access denied.');
}

if (!is_file($realPdf)) {
    // File doesn't exist yet — tell the caller to generate it first
    http_response_code(404);
    exit('PDF not yet generated. Please generate it first.');
}

$filename = 'proposal_' . preg_replace('/[^A-Za-z0-9\-_]/', '_', $proposal['proposal_number']) . '.pdf';

header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . $filename . '"');
header('Content-Length: ' . filesize($realPdf));
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');

Security::auditLog('PDF_DOWNLOADED', 'proposals', $id, $proposal['proposal_number']);

readfile($realPdf);
exit;
