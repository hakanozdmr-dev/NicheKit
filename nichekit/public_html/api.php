<?php
/**
 * NicheKit - JSON API (customer lookup, product search, customer history).
 *
 * WHAT CHANGED:
 *  - Used to include db.php only, which called session_start() and HELD the session lock
 *    for the entire request. Every keystroke in the POS search queued behind the previous
 *    one, and any page navigation queued behind all of them. auth.php now releases the lock
 *    before this file does any work, and the DB connection is only opened after that.
 *  - Auth failures return HTTP 401 (the old code returned 200 with an error body).
 *  - Read-only, GET only. Every query is tenant-scoped (business_id) and bounded (LIMIT).
 *  - LIKE wildcards in user input are escaped so "%" cannot force full scans.
 */
define('NK_NO_SESSION_CREATE', true);
define('NK_JSON_ENDPOINT', true);
require_once __DIR__ . '/includes/auth.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    json_out(array('error' => 'method_not_allowed'), 405);
}
require_login(true);

$business_id = get_business_id();
$action = isset($_GET['action']) && is_string($_GET['action']) ? $_GET['action'] : '';
$pdo = db();

switch ($action) {
    case 'lookup_client':
        $phone = nk_str($_GET['phone'] ?? '');
        if (mb_strlen($phone) < 3 || mb_strlen($phone) > 50) {
            json_out(array('status' => 'not_found'));
        }
        // Exact match wins over a partial one.
        $stmt = $pdo->prepare(
            "SELECT id, name, phone FROM clients
             WHERE business_id = ? AND phone LIKE ? ESCAPE '!'
             ORDER BY (phone = ?) DESC, id DESC
             LIMIT 1"
        );
        $stmt->execute(array($business_id, '%' . db_like($phone) . '%', $phone));
        $client = $stmt->fetch();
        if ($client) {
            json_out(array('status' => 'found', 'client' => array(
                'id'    => (int) $client['id'],
                'name'  => $client['name'],
                'phone' => $client['phone'],
            )));
        }
        json_out(array('status' => 'not_found'));
        break;

    case 'search_products':
        $q = nk_str($_GET['q'] ?? '');
        if (mb_strlen($q) < 2 || mb_strlen($q) > 100) {
            json_out(array());
        }
        $stmt = $pdo->prepare(
            "SELECT id, name, price, stock FROM products
             WHERE business_id = ? AND is_active = 1 AND name LIKE ? ESCAPE '!'
             ORDER BY name
             LIMIT 20"
        );
        $stmt->execute(array($business_id, '%' . db_like($q) . '%'));
        $out = array();
        foreach ($stmt->fetchAll() as $r) {
            $out[] = array(
                'id'    => (int) $r['id'],
                'name'  => $r['name'],
                'price' => (float) $r['price'],
                'stock' => (int) $r['stock'],
            );
        }
        json_out($out);
        break;

    case 'client_history':
        $client_id = nk_parse_int($_GET['id'] ?? '', 1);
        if ($client_id === null) {
            json_out(array('error' => 'bad_request'), 400);
        }
        // s.business_id is the tenant boundary: another tenant's client id yields nothing.
        $stmt = $pdo->prepare(
            "SELECT p.name AS product_name, si.quantity, si.unit_price, s.created_at
             FROM sales s
             JOIN sale_items si ON si.sale_id = s.id
             JOIN products p ON p.id = si.product_id AND p.business_id = s.business_id
             WHERE s.business_id = ? AND s.client_id = ? AND s.status = 'completed'
             ORDER BY s.created_at DESC, si.id DESC
             LIMIT 100"
        );
        $stmt->execute(array($business_id, $client_id));
        $items = array();
        foreach ($stmt->fetchAll() as $r) {
            $items[] = array(
                'product' => $r['product_name'],
                'qty'     => (int) $r['quantity'],
                'total'   => number_format((float) $r['unit_price'] * (int) $r['quantity'], 2),
                'date'    => date('M d, Y', strtotime($r['created_at'])),
            );
        }
        json_out(array('items' => $items));
        break;

    default:
        json_out(array('error' => 'unknown_action'), 400);
}
