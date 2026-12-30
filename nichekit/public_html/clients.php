<?php
/**
 * Customers.
 *
 * WHAT CHANGED:
 *  - N+1 REMOVED. The old page ran one history query per customer inside the render loop
 *    (500 customers = 501 queries, all while holding the DB connection and session).
 *    Now: ONE paginated list query (50 rows) with per-row totals served by an index-only
 *    lookup, and the "products bought" detail is fetched on demand by clients.js
 *    (api.php?action=client_history), scoped by business_id.
 *  - CSRF token on the POST; validation; duplicate phone handled via the unique key (1062).
 *  - Logic runs BEFORE header.php so redirects always work.
 */
require_once __DIR__ . '/includes/auth.php';
require_login();
$business_id = get_business_id();
$pdo = db();

$error = null;
$form = array('name' => '', 'phone' => '', 'notes' => '');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add') {
    $form['name']  = nk_str($_POST['name'] ?? '');
    $form['phone'] = nk_str($_POST['phone'] ?? '');
    $form['notes'] = nk_str($_POST['notes'] ?? '');

    if (!csrf_verify()) {
        $error = 'Your session expired. Please try again.';
    } elseif ($form['name'] === '' || mb_strlen($form['name']) > 255) {
        $error = 'Customer name is required (255 characters max).';
    } elseif ($form['phone'] === '' || mb_strlen($form['phone']) > 50) {
        $error = 'Phone number is required (50 characters max).';
    } elseif (mb_strlen($form['notes']) > 2000) {
        $error = 'Notes can be at most 2000 characters.';
    } else {
        try {
            $stmt = $pdo->prepare('INSERT INTO clients (business_id, name, phone, notes) VALUES (?, ?, ?, ?)');
            $stmt->execute(array($business_id, $form['name'], $form['phone'], $form['notes']));
            redirect('clients?success=1');
        } catch (PDOException $e) {
            if (!db_is_duplicate($e)) {
                throw $e;
            }
            $error = 'A customer with this phone number already exists.';
        }
    }
}

$stmt = $pdo->prepare('SELECT COUNT(*) FROM clients WHERE business_id = ?');
$stmt->execute(array($business_id));
$total_clients = (int) $stmt->fetchColumn();

$per_page = 50;
$pages    = max(1, (int) ceil($total_clients / $per_page));
$page     = min(nk_page_param(), $pages);
$offset   = ($page - 1) * $per_page;

// 50 rows max; the two scalar subqueries are covered by idx_sales_client_status_amount
// (client_id, status, total_amount), so they never touch the sales table rows.
$stmt = $pdo->prepare(
    "SELECT c.id, c.name, c.phone, c.notes,
            (SELECT COUNT(*) FROM sales s WHERE s.client_id = c.id AND s.status = 'completed') AS purchases,
            (SELECT COALESCE(SUM(s.total_amount), 0) FROM sales s WHERE s.client_id = c.id AND s.status = 'completed') AS spent
     FROM clients c
     WHERE c.business_id = :b
     ORDER BY c.id DESC
     LIMIT :l OFFSET :o"
);
$stmt->bindValue(':b', $business_id, PDO::PARAM_INT);
$stmt->bindValue(':l', $per_page, PDO::PARAM_INT);
$stmt->bindValue(':o', $offset, PDO::PARAM_INT);
$stmt->execute();
$clients = $stmt->fetchAll();

$page_title = 'Customers';
$page_scripts = array('assets/js/clients.js');
require_once __DIR__ . '/includes/header.php';
?>
<div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4">
    <div>
        <h1 class="text-2xl font-bold text-slate-900 flex items-center gap-2">
            <i class="ph-duotone ph-users text-primary"></i> Customer Management &amp; History
        </h1>
        <p class="text-slate-500 text-sm mt-1">Track customer purchase history, preferences, and lifetime value.</p>
    </div>

    <div class="bg-white border border-slate-200 shadow-sm rounded-xl px-4 py-2 flex items-center gap-3">
        <div class="bg-blue-50 text-blue-600 p-2 rounded-lg"><i class="ph-fill ph-address-book text-xl"></i></div>
        <div>
            <div class="text-xs text-slate-500 font-medium">Total Customers</div>
            <div class="text-lg font-bold text-slate-900"><?= $total_clients ?></div>
        </div>
    </div>
</div>

<?php if (isset($_GET['success'])): ?>
<div class="bg-emerald-50 border border-emerald-200 text-emerald-800 p-4 rounded-xl mb-6 shadow-sm flex items-center gap-3">
    <i class="ph-fill ph-check-circle text-xl text-emerald-600"></i>
    <p class="font-medium text-sm">Customer successfully added to directory.</p>
</div>
<?php endif; ?>
<?php if ($error !== null): ?>
<div class="bg-red-50 border border-red-200 text-red-800 p-4 rounded-xl mb-6 shadow-sm flex items-center gap-3">
    <i class="ph-fill ph-warning-circle text-xl text-red-600"></i>
    <p class="font-medium text-sm"><?= e($error) ?></p>
</div>
<?php endif; ?>

<div class="grid lg:grid-cols-3 gap-8">
    <div class="lg:col-span-1">
        <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm sticky top-24">
            <h2 class="text-lg font-bold text-slate-800 mb-5 flex items-center gap-2">
                <i class="ph-bold ph-user-plus text-primary"></i> New Customer
            </h2>
            <form method="POST" action="clients" class="space-y-4">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add">
                <div>
                    <label for="c_name" class="block text-sm font-semibold text-slate-700 mb-1.5">Full Name</label>
                    <input type="text" id="c_name" name="name" required maxlength="255" value="<?= e($form['name']) ?>" class="w-full bg-slate-50 border border-slate-300 text-slate-900 py-2.5 px-3 rounded-lg focus:bg-white focus:ring-2 focus:ring-primary focus:border-primary outline-none transition-all" placeholder="Customer name">
                </div>
                <div>
                    <label for="c_phone" class="block text-sm font-semibold text-slate-700 mb-1.5">Phone Number</label>
                    <input type="text" id="c_phone" name="phone" required maxlength="50" value="<?= e($form['phone']) ?>" class="w-full bg-slate-50 border border-slate-300 text-slate-900 py-2.5 px-3 rounded-lg focus:bg-white focus:ring-2 focus:ring-primary focus:border-primary outline-none transition-all" placeholder="+1 (555)...">
                </div>
                <div>
                    <label for="c_notes" class="block text-sm font-semibold text-slate-700 mb-1.5">Notes / Business Type Info</label>
                    <textarea id="c_notes" name="notes" rows="3" maxlength="2000" class="w-full bg-slate-50 border border-slate-300 text-slate-900 p-3 rounded-lg focus:bg-white focus:ring-2 focus:ring-primary focus:border-primary outline-none transition-all" placeholder="Preferences, sizes, favorite items..."><?= e($form['notes']) ?></textarea>
                </div>
                <button type="submit" class="w-full bg-primary hover:bg-primaryHover text-white py-3 rounded-lg font-bold shadow-md shadow-indigo-200 transition-all flex items-center justify-center gap-2 mt-4">
                    <i class="ph-bold ph-plus"></i> Add Customer
                </button>
            </form>
        </div>
    </div>

    <div class="lg:col-span-2">
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden flex flex-col h-full">
            <div class="p-5 border-b border-slate-100 flex justify-between items-center bg-slate-50/50">
                <h2 class="text-lg font-bold text-slate-800">Customer Directory &amp; Purchase History</h2>
            </div>

            <div class="overflow-x-auto flex-1">
                <table class="min-w-full divide-y divide-slate-200">
                    <thead class="bg-slate-50">
                        <tr>
                            <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 uppercase tracking-wider">Customer</th>
                            <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 uppercase tracking-wider">Contact</th>
                            <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 uppercase tracking-wider">Total Spent / Orders</th>
                            <th class="px-6 py-4 text-right text-xs font-bold text-slate-500 uppercase tracking-wider">Action</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-slate-100">
                        <?php if (empty($clients)): ?>
                        <tr><td colspan="4" class="px-6 py-12 text-center text-slate-400">No customers found.</td></tr>
                        <?php endif; ?>

                        <?php foreach ($clients as $c): $cid = (int) $c['id']; ?>
                        <tr class="hover:bg-slate-50 transition-colors">
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="flex items-center gap-3">
                                    <div class="h-10 w-10 rounded-full bg-indigo-50 text-primary flex items-center justify-center font-bold text-lg border border-indigo-100">
                                        <?= e(mb_strtoupper(mb_substr($c['name'], 0, 1))) ?>
                                    </div>
                                    <div>
                                        <div class="text-sm font-bold text-slate-900"><?= e($c['name']) ?></div>
                                        <div class="text-xs text-slate-500 mt-0.5"><?= e($c['notes'] ?: 'No notes') ?></div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-sm text-slate-700">
                                <?= e($c['phone']) ?>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="text-sm font-bold text-slate-900">$<?= number_format((float) $c['spent'], 2) ?></div>
                                <div class="text-xs text-slate-500 font-medium mt-0.5"><?= (int) $c['purchases'] ?> Orders</div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap text-right">
                                <button type="button" data-history-toggle="<?= $cid ?>" class="text-xs bg-slate-100 hover:bg-primary hover:text-white text-slate-700 font-bold px-3 py-1.5 rounded-lg transition-colors">
                                    View Products Bought
                                </button>
                            </td>
                        </tr>
                        <!-- Collapsible row, filled on demand by assets/js/clients.js -->
                        <tr id="history-<?= $cid ?>" class="hidden bg-slate-50/80">
                            <td colspan="4" class="px-6 py-4">
                                <div class="text-xs font-bold text-slate-700 uppercase mb-2">Purchased Products History:</div>
                                <div data-history-body></div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?= nk_pager($page, $pages, 'clients') ?>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
