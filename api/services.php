<?php
// ============================================================
// api/services.php — Services CRUD API
// ============================================================
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/security.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/helpers.php';

header('Content-Type: application/json');
header('X-Content-Type-Options: nosniff');
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET','POST'])) {
    http_response_code(405); die(json_encode(['success'=>false,'message'=>'Method not allowed']));
}

Auth::startSecureSession();

// Public GET: list services for calculator
// Unit prices are calculated server-side; hourly rate is NEVER sent to the browser.
if ($_SERVER['REQUEST_METHOD'] === 'GET' && !empty($_GET['public'])) {
    $hourlyRate  = (float)getSetting('hourly_rate', '150');
    $rawCats     = DB::fetchAll("SELECT id, name, description, sort_order FROM service_categories WHERE active=1 ORDER BY sort_order, name");
    $rawServices = DB::fetchAll(
        "SELECT s.id, s.category_id, s.name, s.description, s.unit,
                s.hours_min, s.hours_max, s.estimated_hours,
                s.annual_renewal, s.renewal_note
         FROM services s
         WHERE s.active=1 ORDER BY s.sort_order, s.name"
    );

    // Build platform→category map so the JS can filter categories client-side.
    // Wrapped in try/catch so the page still loads if the table hasn't been created yet.
    $catPlatMap = [];
    try {
        $platRows = DB::fetchAll("SELECT category_id, platform FROM platform_categories ORDER BY category_id");
        foreach ($platRows as $row) {
            $catPlatMap[(int)$row['category_id']][] = $row['platform'];
        }
    } catch (Exception $e) {
        // Table not yet created — all categories default to "all platforms"
    }
    $categories = array_map(function(array $cat) use ($catPlatMap): array {
        $cat['platforms'] = $catPlatMap[(int)$cat['id']] ?? [];  // empty = all platforms
        return $cat;
    }, $rawCats);

    // Attach server-calculated unit price — rate stays on server
    $services = array_map(function(array $s) use ($hourlyRate): array {
        $s['unit_price'] = round((float)$s['estimated_hours'] * $hourlyRate, 2);
        return $s;
    }, $rawServices);

    Security::jsonResponse(true, '', ['categories' => $categories, 'services' => $services]);
}

// Sub-services list (public)
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'sub_list') {
    Auth::requireLogin();
    $svcId = Security::sanitizeInt($_GET['service_id'] ?? 0);
    $subs  = DB::fetchAll("SELECT * FROM sub_services WHERE service_id=? ORDER BY sort_order", [$svcId]);
    Security::jsonResponse(true, '', $subs);
}

// All write actions require auth + CSRF
Auth::requireLogin();

$body   = json_decode(file_get_contents('php://input'), true) ?? $_POST;
$action = $body['action'] ?? '';
$token  = $body['csrf_token'] ?? '';

if (!Security::verifyCsrfToken($token)) {
    Security::jsonResponse(false, 'Invalid CSRF token.', null, 403);
}

switch ($action) {
    case 'create':
        $data = validateServiceData($body);
        DB::query(
            "INSERT INTO services (category_id,name,description,estimated_hours,hours_min,hours_max,unit,annual_renewal,renewal_note,notes,sort_order,active)
             VALUES (?,?,?,?,?,?,?,?,?,?,?,1)",
            [$data['category_id'],$data['name'],$data['description'],$data['estimated_hours'],
             $data['hours_min'],$data['hours_max'],$data['unit'],$data['annual_renewal'],
             $data['renewal_note'],$data['notes'],$data['sort_order']]
        );
        Security::auditLog('SERVICE_CREATED', 'services', (int)DB::lastId(), $data['name']);
        Security::jsonResponse(true, 'Service created.');

    case 'update':
        $id   = Security::sanitizeInt($body['id'] ?? 0);
        if (!$id) Security::jsonResponse(false, 'Invalid ID.', null, 400);
        $data = validateServiceData($body);
        DB::query(
            "UPDATE services SET category_id=?,name=?,description=?,estimated_hours=?,hours_min=?,hours_max=?,unit=?,annual_renewal=?,renewal_note=?,notes=?,sort_order=? WHERE id=?",
            [$data['category_id'],$data['name'],$data['description'],$data['estimated_hours'],
             $data['hours_min'],$data['hours_max'],$data['unit'],$data['annual_renewal'],
             $data['renewal_note'],$data['notes'],$data['sort_order'],$id]
        );
        Security::auditLog('SERVICE_UPDATED', 'services', $id, $data['name']);
        Security::jsonResponse(true, 'Service updated.');

    case 'toggle_active':
        $id     = Security::sanitizeInt($body['id'] ?? 0);
        $active = (int)(bool)($body['active'] ?? 0);
        DB::query("UPDATE services SET active=? WHERE id=?", [$active, $id]);
        Security::jsonResponse(true, 'Updated.');

    case 'delete':
        $id = Security::sanitizeInt($body['id'] ?? 0);
        DB::query("DELETE FROM sub_services WHERE service_id=?", [$id]);
        DB::query("DELETE FROM services WHERE id=?", [$id]);
        Security::auditLog('SERVICE_DELETED', 'services', $id);
        Security::jsonResponse(true, 'Deleted.');

    case 'add_sub':
        $svcId = Security::sanitizeInt($body['service_id'] ?? 0);
        $name  = Security::sanitizeString($body['name'] ?? '');
        $hours = Security::sanitizeFloat($body['additional_hours'] ?? 0);
        if (!$svcId || !$name) Security::jsonResponse(false, 'Missing fields.', null, 400);
        DB::query("INSERT INTO sub_services (service_id,name,additional_hours,sort_order) VALUES (?,?,?,0)", [$svcId,$name,$hours]);
        Security::jsonResponse(true, 'Sub-service added.');

    case 'delete_sub':
        $id = Security::sanitizeInt($body['id'] ?? 0);
        DB::query("DELETE FROM sub_services WHERE id=?", [$id]);
        Security::jsonResponse(true, 'Deleted.');

    default:
        Security::jsonResponse(false, 'Unknown action.', null, 400);
}

function validateServiceData(array $b): array {
    $name = Security::sanitizeString($b['name'] ?? '');
    if (!$name) Security::jsonResponse(false, 'Service name is required.', null, 400);
    $hMin  = max(0.25, Security::sanitizeFloat($b['hours_min']  ?? 0.5));
    $hMax  = max(0.25, Security::sanitizeFloat($b['hours_max']  ?? 1.0));
    $hEst  = max(0.25, Security::sanitizeFloat($b['estimated_hours'] ?? (($hMin+$hMax)/2)));
    return [
        'category_id'     => Security::sanitizeInt($b['category_id'] ?? 0),
        'name'            => $name,
        'description'     => Security::sanitizeString($b['description'] ?? ''),
        'estimated_hours' => $hEst,
        'hours_min'       => $hMin,
        'hours_max'       => $hMax,
        'unit'            => in_array($b['unit'] ?? '', ['fixed','per_page','per_item','per_hour','per_account']) ? $b['unit'] : 'fixed',
        'annual_renewal'  => (int)(bool)($b['annual_renewal'] ?? 0),
        'renewal_note'    => Security::sanitizeString($b['renewal_note'] ?? ''),
        'notes'           => Security::sanitizeString($b['notes'] ?? ''),
        'sort_order'      => Security::sanitizeInt($b['sort_order'] ?? 0),
    ];
}
