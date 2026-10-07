<?php
// ============================================================
// api/proposals.php — Proposal CRUD + workflow
// ============================================================
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

header('Content-Type: application/json');
Auth::startSecureSession();

$body   = json_decode(file_get_contents('php://input'), true) ?? [];
$token  = $body['csrf_token'] ?? $_POST['csrf_token'] ?? '';
$action = $body['action'] ?? 'create';

if (!Security::verifyCsrfToken($token)) {
    Security::jsonResponse(false, 'Invalid CSRF token.', null, 403);
}

// Public proposal creation (from calculator)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $action === 'create') {
    createProposal($body);
}

// All other actions require auth
Auth::requireLogin();

switch ($action) {
    case 'finalise':    finaliseProposal((int)($body['id'] ?? 0)); break;
    case 'update_status': updateStatus((int)($body['id'] ?? 0), $body['status'] ?? ''); break;
    case 'update_notes':  updateNotes((int)($body['id'] ?? 0), $body); break;
    case 'delete':      deleteProposal((int)($body['id'] ?? 0)); break;
    default: Security::jsonResponse(false, 'Unknown action.', null, 400);
}

// ── Functions ─────────────────────────────────────────────────

function createProposal(array $b): never {
    // Validate customer
    $name     = Security::sanitizeString($b['customer']['name']          ?? '');
    $business = Security::sanitizeString($b['customer']['business_name'] ?? '');
    $email    = Security::sanitizeEmail($b['customer']['email']           ?? '');

    if (!$name || !$business)   Security::jsonResponse(false, 'Name and business name are required.', null, 400);
    if (!Security::validateEmail($email)) Security::jsonResponse(false, 'Invalid email address.', null, 400);

    $items = $b['items'] ?? [];
    if (empty($items))          Security::jsonResponse(false, 'No services selected.', null, 400);

    DB::begin();
    try {
        // Upsert customer
        $existing = DB::fetchOne("SELECT id FROM customers WHERE email=? LIMIT 1", [$email]);
        if ($existing) {
            $custId = $existing['id'];
            DB::query("UPDATE customers SET name=?,business_name=?,abn=?,phone=?,address=?,city=?,state=?,postcode=?,website=?,notes=? WHERE id=?",
                [
                    $name,
                    $business,
                    Security::sanitizeAbn($b['customer']['abn'] ?? ''),
                    Security::sanitizeString($b['customer']['phone'] ?? ''),
                    Security::sanitizeString($b['customer']['address'] ?? ''),
                    Security::sanitizeString($b['customer']['city'] ?? ''),
                    Security::sanitizeString($b['customer']['state'] ?? ''),
                    Security::sanitizeString($b['customer']['postcode'] ?? ''),
                    Security::sanitizeString($b['customer']['website'] ?? ''),
                    Security::sanitizeString($b['customer']['notes'] ?? ''),
                    $custId,
                ]
            );
        } else {
            DB::query(
                "INSERT INTO customers (name,business_name,abn,email,phone,address,city,state,postcode,website,notes) VALUES (?,?,?,?,?,?,?,?,?,?,?)",
                [
                    $name,
                    $business,
                    Security::sanitizeAbn($b['customer']['abn'] ?? ''),
                    $email,
                    Security::sanitizeString($b['customer']['phone'] ?? ''),
                    Security::sanitizeString($b['customer']['address'] ?? ''),
                    Security::sanitizeString($b['customer']['city'] ?? ''),
                    Security::sanitizeString($b['customer']['state'] ?? ''),
                    Security::sanitizeString($b['customer']['postcode'] ?? ''),
                    Security::sanitizeString($b['customer']['website'] ?? ''),
                    Security::sanitizeString($b['customer']['notes'] ?? ''),
                ]
            );
            $custId = (int)DB::lastId();
        }

        // ── Recalculate all prices server-side; never trust client values ──
        $hourlyRate = (float)getSetting('hourly_rate', '150');
        $gstEnabled = getSetting('gst_enabled', '1') === '1';
        $discPct    = min(100, max(0, Security::sanitizeFloat($b['discount_percent'] ?? 0)));

        $itemsToInsert = [];
        $subtotal      = 0.0;
        $totalHours    = 0.0;
        $renewalTotal  = 0.0;

        foreach ($items as $idx => $item) {
            $serviceId = Security::sanitizeInt($item['service_id'] ?? 0);
            $qty       = max(1, Security::sanitizeFloat($item['quantity'] ?? 1));

            // Look up authoritative hours from DB
            $svc = $serviceId
                ? DB::fetchOne("SELECT * FROM services WHERE id=? AND active=1", [$serviceId])
                : null;

            if (!$svc) continue; // skip unknown/inactive services

            $estHours  = (float)$svc['estimated_hours'];
            $totalHrs  = $estHours * $qty;
            $unitCost  = $estHours * $hourlyRate;
            $itemTotal = $unitCost * $qty;

            $subtotal   += $itemTotal;
            $totalHours += $totalHrs;
            if ($svc['annual_renewal']) $renewalTotal += $itemTotal;

            $itemsToInsert[] = [
                'service_id'      => $serviceId,
                'name'            => $svc['name'],
                'description'     => $svc['description'],
                'quantity'        => $qty,
                'unit'            => $svc['unit'],
                'estimated_hours' => $estHours,
                'total_hours'     => $totalHrs,
                'unit_cost'       => $unitCost,
                'total_cost'      => $itemTotal,
                'annual_renewal'  => (int)(bool)$svc['annual_renewal'],
                'renewal_note'    => $svc['renewal_note'] ?? '',
                'sort_order'      => $idx,
            ];
        }

        if (empty($itemsToInsert)) {
            Security::jsonResponse(false, 'No valid services found. Please refresh and try again.', null, 400);
        }

        $discAmt    = round($subtotal * ($discPct / 100), 2);
        $afterDisc  = $subtotal - $discAmt;
        $gst        = $gstEnabled ? round($afterDisc * 0.1, 2) : 0.0;
        $total      = $afterDisc + $gst;

        $validityDays = (int)getSetting('proposal_validity_days', '30');
        $validUntil   = date('Y-m-d', strtotime("+{$validityDays} days"));
        $propNum      = generateProposalNumber();

        DB::query(
            "INSERT INTO proposals (proposal_number,customer_id,status,platform_type,hourly_rate,total_hours,subtotal,discount_percent,discount_amount,gst_amount,total_cost,annual_renewal_total,valid_until)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)",
            [$propNum,$custId,'draft',Security::sanitizeString($b['platform_type']??''),
             $hourlyRate,$totalHours,$subtotal,$discPct,$discAmt,$gst,$total,$renewalTotal,$validUntil]
        );
        $propId = (int)DB::lastId();

        foreach ($itemsToInsert as $item) {
            DB::query(
                "INSERT INTO proposal_items (proposal_id,service_id,name,description,quantity,unit,estimated_hours,total_hours,unit_cost,total_cost,annual_renewal,renewal_note,sort_order)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)",
                [
                    $propId,
                    $item['service_id'],
                    $item['name'],
                    $item['description'],
                    $item['quantity'],
                    $item['unit'],
                    $item['estimated_hours'],
                    $item['total_hours'],
                    $item['unit_cost'],
                    $item['total_cost'],
                    $item['annual_renewal'],
                    $item['renewal_note'],
                    $item['sort_order'],
                ]
            );
        }

        DB::commit();
        Security::auditLog('PROPOSAL_CREATED', 'proposals', $propId, $propNum);
        Security::jsonResponse(true, 'Proposal saved.', ['proposal_number' => $propNum, 'proposal_id' => $propId]);

    } catch (Exception $e) {
        DB::rollback();
        error_log('Proposal creation failed: ' . $e->getMessage());
        Security::jsonResponse(false, 'Failed to save proposal. Please try again.', null, 500);
    }
}

function finaliseProposal(int $id): never {
    if (!$id) Security::jsonResponse(false, 'Invalid ID.', null, 400);
    DB::query("UPDATE proposals SET status='finalised', finalised_at=NOW() WHERE id=? AND status='draft'", [$id]);
    Security::auditLog('PROPOSAL_FINALISED', 'proposals', $id);
    Security::jsonResponse(true, 'Proposal finalised.');
}

function updateStatus(int $id, string $status): never {
    $allowed = ['draft','finalised','sent','accepted','rejected'];
    if (!in_array($status, $allowed)) Security::jsonResponse(false, 'Invalid status.', null, 400);
    DB::query("UPDATE proposals SET status=? WHERE id=?", [$status, $id]);
    Security::auditLog('STATUS_UPDATED', 'proposals', $id, $status);
    Security::jsonResponse(true, 'Status updated.');
}

function updateNotes(int $id, array $b): never {
    DB::query("UPDATE proposals SET notes=?, internal_notes=? WHERE id=?",
        [Security::sanitizeString($b['notes'] ?? ''), Security::sanitizeString($b['internal_notes'] ?? ''), $id]);
    Security::auditLog('NOTES_UPDATED', 'proposals', $id);
    Security::jsonResponse(true, 'Notes saved.');
}

function deleteProposal(int $id): never {
    if (!$id) Security::jsonResponse(false, 'Invalid ID.', null, 400);
    // Get proposal to delete PDF if it exists
    $p = DB::fetchOne("SELECT pdf_path FROM proposals WHERE id=?", [$id]);
    if ($p && $p['pdf_path'] && file_exists($p['pdf_path'])) {
        @unlink($p['pdf_path']);
    }
    DB::query("DELETE FROM proposal_items WHERE proposal_id=?", [$id]);
    DB::query("DELETE FROM proposals WHERE id=?", [$id]);
    Security::auditLog('PROPOSAL_DELETED', 'proposals', $id);
    Security::jsonResponse(true, 'Deleted.');
}
