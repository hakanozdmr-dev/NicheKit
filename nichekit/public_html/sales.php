<?php
/**
 * Point of sale.
 *
 * WHAT CHANGED (checkout hardening):
 *  - CSRF token required on the POST.
 *  - Cart is validated: product id >= 1, quantity 1..100000 (the old (int) cast accepted -5, which
 *    ADDED stock and produced a negative-value sale), at most 200 lines, duplicate lines merged.
 *  - client_id must belong to THIS business (old code accepted any id -> cross-tenant data leak
 *    through the dashboard JOIN).
 *  - All product rows are locked with ONE "SELECT ... ORDER BY id FOR UPDATE". Locking in a
 *    fixed order means two cashiers checking out overlapping carts can no longer deadlock.
 *  - Stock decrement is guarded ("... AND stock >= ?") and its row count is checked: oversell
 *    is impossible even under concurrency. Inactive products cannot be sold.
 *  - Prices come from the database, never from the browser. Totals are computed in integer cents.
 *  - Idempotency key (unique per business) + Post/Redirect/Get: double-click, refresh and
 *    network retry cannot create a second sale.
 *  - Only our own CheckoutException messages are shown; database errors are logged, never displayed.
 *  - All JavaScript moved to assets/js/pos.js (debounced, cancellable, no innerHTML with data).
 */
require_once __DIR__ . '/includes/auth.php';
require_login();
$business_id = get_business_id();
$pdo = db();

/** Errors that are safe to show to the cashier. */
class CheckoutException extends Exception
{
}

$error_msg = null;

/** Redirect to an existing sale created with this idempotency key (double submit / retry). */
function nk_existing_sale_redirect(PDO $pdo, int $business_id, ?string $idem): void
{
    if ($idem === null) {
        return;
    }
    $stmt = $pdo->prepare('SELECT id FROM sales WHERE business_id = ? AND idempotency_key = ? LIMIT 1');
    $stmt->execute(array($business_id, $idem));
    $id = $stmt->fetchColumn();
    if ($id) {
        redirect('sales?sale=' . (int) $id);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['checkout'])) {
    try {
        if (!csrf_verify()) {
            throw new CheckoutException('Your session expired. Reload the page and try again; your cart is kept.');
        }

        // ---- idempotency key -------------------------------------------------------------
        $idem = nk_str($_POST['idem_key'] ?? '');
        $idem = preg_match('/^[A-Za-z0-9-]{16,64}$/', $idem) ? $idem : null;
        nk_existing_sale_redirect($pdo, $business_id, $idem);

        // ---- customer must belong to this business ---------------------------------------
        $client_id = null;
        $raw_client = nk_str($_POST['client_id'] ?? '');
        if ($raw_client !== '') {
            $client_id = nk_parse_int($raw_client, 1);
            if ($client_id === null) {
                throw new CheckoutException('Selected customer is invalid.');
            }
            $stmt = $pdo->prepare('SELECT id FROM clients WHERE id = ? AND business_id = ?');
            $stmt->execute(array($client_id, $business_id));
            if (!$stmt->fetchColumn()) {
                throw new CheckoutException('Selected customer was not found.');
            }
        }

        // ---- cart ------------------------------------------------------------------------
        $cart = json_decode(nk_str($_POST['cart_data'] ?? ''), true, 8);
        if (!is_array($cart) || count($cart) === 0 || count($cart) > 200) {
            throw new CheckoutException('Your cart is empty or invalid.');
        }
        $lines = array(); // product id => quantity
        foreach ($cart as $row) {
            $pid = is_array($row) ? nk_parse_int($row['id'] ?? null, 1) : null;
            $qty = is_array($row) ? nk_parse_int($row['qty'] ?? null, 1, 100000) : null;
            if ($pid === null || $qty === null) {
                throw new CheckoutException('Your cart contains an invalid item.');
            }
            $lines[$pid] = (isset($lines[$pid]) ? $lines[$pid] : 0) + $qty;
        }
        ksort($lines); // deterministic lock order

        // ---- atomic sale -----------------------------------------------------------------
        $pdo->beginTransaction();

        $ids = array_keys($lines);
        // The only thing interpolated is a run of literal "?" characters; every value is bound.
        $marks = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare(
            "SELECT id, name, price, cost, stock FROM products
             WHERE business_id = ? AND is_active = 1 AND id IN ($marks)
             ORDER BY id FOR UPDATE"
        );
        $stmt->execute(array_merge(array($business_id), $ids));
        $products = array();
        foreach ($stmt->fetchAll() as $p) {
            $products[(int) $p['id']] = $p;
        }

        $total_c = 0; // integer cents: no floating-point drift
        $cost_c  = 0;
        foreach ($lines as $pid => $qty) {
            if (!isset($products[$pid])) {
                throw new CheckoutException('A product in your cart is no longer available.');
            }
            if ((int) $products[$pid]['stock'] < $qty) {
                throw new CheckoutException('Insufficient stock for "' . $products[$pid]['name'] . '".');
            }
            $total_c += (int) round((float) $products[$pid]['price'] * 100) * $qty;
            $cost_c  += (int) round((float) $products[$pid]['cost'] * 100) * $qty;
        }

        $stmt = $pdo->prepare(
            'INSERT INTO sales (business_id, client_id, total_amount, total_cost, idempotency_key) VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute(array(
            $business_id,
            $client_id,
            number_format($total_c / 100, 2, '.', ''),
            number_format($cost_c / 100, 2, '.', ''),
            $idem,
        ));
        $sale_id = (int) $pdo->lastInsertId();

        $ins_item  = $pdo->prepare('INSERT INTO sale_items (sale_id, product_id, quantity, unit_price, unit_cost) VALUES (?, ?, ?, ?, ?)');
        $dec_stock = $pdo->prepare('UPDATE products SET stock = stock - ? WHERE id = ? AND business_id = ? AND stock >= ?');
        $ins_move  = $pdo->prepare('INSERT INTO stock_movements (product_id, quantity_change, reason) VALUES (?, ?, ?)');
        foreach ($lines as $pid => $qty) {
            $ins_item->execute(array($sale_id, $pid, $qty, $products[$pid]['price'], $products[$pid]['cost']));
            $dec_stock->execute(array($qty, $pid, $business_id, $qty));
            if ($dec_stock->rowCount() !== 1) {
                throw new CheckoutException('Stock changed while checking out. Please review your cart.');
            }
            $ins_move->execute(array($pid, -$qty, 'Sale #' . $sale_id));
        }

        $pdo->commit();
        redirect('sales?sale=' . $sale_id); // Post/Redirect/Get: refresh can never re-submit
    } catch (CheckoutException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        // If a twin of this request already completed the sale, its stock deduction is what made
        // THIS one fail the stock check. Show that sale, not a misleading error.
        nk_existing_sale_redirect($pdo, $business_id, isset($idem) ? $idem : null);
        $error_msg = $e->getMessage();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if (db_is_duplicate($e) && isset($idem)) {
            nk_existing_sale_redirect($pdo, $business_id, $idem); // lost the race to our own twin request
        }
        error_log('[NicheKit] checkout failed: ' . $e->getMessage());
        $error_msg = 'We could not complete the sale. Nothing was charged. Please try again.';
    }
}

// Success banner (after redirect). The sale must belong to this business (IDOR guard).
$done_sale = null;
if (isset($_GET['sale'])) {
    $sid = nk_parse_int($_GET['sale'], 1);
    if ($sid !== null) {
        $stmt = $pdo->prepare('SELECT id, total_amount FROM sales WHERE id = ? AND business_id = ?');
        $stmt->execute(array($sid, $business_id));
        $done_sale = $stmt->fetch() ?: null;
    }
}

$page_title = 'POS';
$page_scripts = array('assets/js/pos.js');
require_once __DIR__ . '/includes/header.php';
?>
<div id="posRoot" data-sale-done="<?= $done_sale ? '1' : '0' ?>" class="h-[calc(100vh-120px)] flex flex-col md:flex-row gap-6">
    <div class="flex-1 flex flex-col gap-4">

        <?php if ($done_sale): ?>
        <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 p-4 rounded-2xl font-medium shadow-sm flex items-center gap-3">
            <i class="ph-fill ph-check-circle text-xl text-emerald-600"></i>
            Sale completed successfully. Sale ID: #<?= (int) $done_sale['id'] ?> &middot; Total: $<?= number_format((float) $done_sale['total_amount'], 2) ?>
        </div>
        <?php endif; ?>
        <?php if ($error_msg !== null): ?>
        <div class="bg-red-50 border border-red-200 text-red-800 p-4 rounded-2xl font-medium shadow-sm flex items-center gap-3">
            <i class="ph-fill ph-warning-circle text-xl text-red-600"></i> <?= e($error_msg) ?>
        </div>
        <?php endif; ?>

        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200 flex-shrink-0">
            <h2 class="font-bold text-slate-800 mb-3 flex items-center gap-2"><i class="ph-duotone ph-user text-primary"></i> Customer Selection</h2>
            <div class="flex gap-2">
                <div class="relative flex-1">
                    <span class="absolute inset-y-0 left-0 flex items-center pl-3 text-slate-400"><i class="ph ph-phone"></i></span>
                    <input type="text" id="phoneLookup" maxlength="50" autocomplete="off" placeholder="Phone Number (e.g. 555...)" class="w-full bg-slate-50 border border-slate-300 py-2.5 pl-9 pr-3 rounded-lg focus:bg-white focus:ring-2 focus:ring-primary focus:border-primary outline-none transition-all">
                </div>
                <button type="button" id="lookupBtn" class="bg-slate-100 hover:bg-slate-200 text-slate-700 px-5 py-2.5 rounded-lg font-bold transition-colors flex items-center gap-2 disabled:opacity-60">
                    Find <i class="ph-bold ph-magnifying-glass"></i>
                </button>
            </div>
            <div id="clientResult" class="mt-3 text-sm"></div>
        </div>

        <div class="bg-white p-5 rounded-2xl shadow-sm border border-slate-200 flex-1 overflow-hidden flex flex-col">
            <h2 class="font-bold text-slate-800 mb-3 flex items-center gap-2"><i class="ph-duotone ph-barcode text-primary"></i> Add Products</h2>
            <div class="relative mb-4">
                <span class="absolute inset-y-0 left-0 flex items-center pl-3 text-slate-400"><i class="ph ph-magnifying-glass"></i></span>
                <input type="text" id="productSearch" maxlength="100" autocomplete="off" placeholder="Scan barcode or search by name..." class="w-full bg-slate-50 border border-slate-300 py-3 pl-10 pr-3 rounded-xl focus:bg-white focus:ring-2 focus:ring-primary focus:border-primary outline-none transition-all shadow-inner">
            </div>
            <div id="productResults" class="flex-1 overflow-y-auto space-y-2 pr-2"></div>
        </div>
    </div>

    <div class="w-full md:w-[400px] bg-white rounded-2xl shadow-sm border border-slate-200 flex flex-col flex-shrink-0 overflow-hidden">
        <div class="p-5 border-b border-slate-100 bg-slate-50/80 flex justify-between items-center">
            <h2 class="font-bold text-slate-800 flex items-center gap-2"><i class="ph-duotone ph-shopping-cart text-primary"></i> Current Cart</h2>
            <span class="bg-indigo-100 text-primary text-xs font-bold px-2 py-1 rounded-md" id="cartCount">0 Items</span>
        </div>

        <div id="cartItems" class="flex-1 overflow-y-auto p-5 space-y-4"></div>

        <div class="p-5 border-t border-slate-100 bg-slate-50">
            <div class="flex justify-between items-center text-slate-500 mb-2 text-sm font-medium">
                <span>Subtotal:</span>
                <span id="cartSubTotal">$0.00</span>
            </div>
            <div class="flex justify-between items-center font-black text-2xl text-slate-900 mb-6">
                <span>Total:</span>
                <span id="cartTotal" class="text-primary">$0.00</span>
            </div>

            <form method="POST" action="sales" id="checkoutForm">
                <?= csrf_field() ?>
                <input type="hidden" name="checkout" value="1">
                <input type="hidden" name="client_id" id="checkoutClientId" value="">
                <input type="hidden" name="cart_data" id="checkoutCartData" value="[]">
                <input type="hidden" name="idem_key" id="checkoutIdem" value="">
                <button type="submit" id="checkoutBtn" class="w-full bg-emerald-500 text-white py-4 rounded-xl font-bold text-lg hover:bg-emerald-600 shadow-lg shadow-emerald-200 transition-all flex items-center justify-center gap-2 active:scale-[0.98] disabled:opacity-60">
                    <i class="ph-bold ph-check-circle text-xl"></i> COMPLETE SALE
                </button>
            </form>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
