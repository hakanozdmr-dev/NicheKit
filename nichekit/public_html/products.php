<?php
/**
 * Products / inventory.
 *
 * WHAT CHANGED:
 *  - Logic runs BEFORE header.php (the old order sent HTML first, so the post-save redirect
 *    could fail with "headers already sent").
 *  - CSRF token on the POST; strict server-side validation (bad numbers used to reach MySQL
 *    in strict mode and surface as an HTTP 500).
 *  - Totals/low-stock counted in SQL (one row) instead of loading every product into PHP.
 *  - Paginated list (50/page). Every query is scoped by business_id.
 */
require_once __DIR__ . '/includes/auth.php';
require_login();
$business_id = get_business_id();
$pdo = db();

$error = null;
$form = array('name' => '', 'price' => '', 'cost' => '', 'stock' => '');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add') {
    $form['name']  = nk_str($_POST['name'] ?? '');
    $form['price'] = nk_str($_POST['price'] ?? '');
    $form['cost']  = nk_str($_POST['cost'] ?? '');
    $form['stock'] = nk_str($_POST['stock'] ?? '');

    $price = nk_parse_money($form['price']);
    $cost  = nk_parse_money($form['cost']);
    $stock = nk_parse_int($form['stock'], 0, 10000000);

    if (!csrf_verify()) {
        $error = 'Your session expired. Please try again.';
    } elseif ($form['name'] === '' || mb_strlen($form['name']) > 255) {
        $error = 'Product name is required (255 characters max).';
    } elseif ($price === null || $cost === null) {
        $error = 'Price and cost must be valid amounts (0.00 - 99999999.99).';
    } elseif ($stock === null) {
        $error = 'Stock must be a whole number of 0 or more.';
    } else {
        $stmt = $pdo->prepare('INSERT INTO products (business_id, name, price, cost, stock) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute(array($business_id, $form['name'], $price, $cost, $stock));
        redirect('products?success=1');
    }
}

// One aggregate row instead of loading the whole catalogue to count it in PHP.
$stmt = $pdo->prepare('SELECT COUNT(*) AS total, COALESCE(SUM(stock <= low_stock_threshold), 0) AS low FROM products WHERE business_id = ?');
$stmt->execute(array($business_id));
$stats = $stmt->fetch();
$total_products  = (int) $stats['total'];
$low_stock_count = (int) $stats['low'];

$per_page = 50;
$pages    = max(1, (int) ceil($total_products / $per_page));
$page     = min(nk_page_param(), $pages);
$offset   = ($page - 1) * $per_page;

$stmt = $pdo->prepare('SELECT id, name, price, cost, stock, low_stock_threshold FROM products WHERE business_id = :b ORDER BY id DESC LIMIT :l OFFSET :o');
$stmt->bindValue(':b', $business_id, PDO::PARAM_INT);
$stmt->bindValue(':l', $per_page, PDO::PARAM_INT);
$stmt->bindValue(':o', $offset, PDO::PARAM_INT);
$stmt->execute();
$products = $stmt->fetchAll();

$page_title = 'Products';
require_once __DIR__ . '/includes/header.php';
?>
<div class="flex flex-col md:flex-row justify-between items-start md:items-center mb-6 gap-4">
    <div>
        <h1 class="text-2xl font-bold text-slate-900 flex items-center gap-2">
            <i class="ph-duotone ph-package text-primary"></i> Product Management
        </h1>
        <p class="text-slate-500 text-sm mt-1">Manage your inventory, pricing, and catalog.</p>
    </div>

    <div class="flex gap-3 w-full md:w-auto overflow-x-auto pb-2 md:pb-0">
        <div class="bg-white border border-slate-200 shadow-sm rounded-xl px-4 py-2 flex items-center gap-3 min-w-[140px]">
            <div class="bg-indigo-50 text-indigo-600 p-2 rounded-lg"><i class="ph-fill ph-cube text-xl"></i></div>
            <div>
                <div class="text-xs text-slate-500 font-medium">Total Items</div>
                <div class="text-lg font-bold text-slate-900"><?= $total_products ?></div>
            </div>
        </div>
        <div class="bg-white border border-slate-200 shadow-sm rounded-xl px-4 py-2 flex items-center gap-3 min-w-[140px]">
            <div class="bg-red-50 text-red-600 p-2 rounded-lg"><i class="ph-fill ph-warning-circle text-xl"></i></div>
            <div>
                <div class="text-xs text-slate-500 font-medium">Critical Stock</div>
                <div class="text-lg font-bold text-slate-900"><?= $low_stock_count ?></div>
            </div>
        </div>
    </div>
</div>

<?php if (isset($_GET['success'])): ?>
<div class="bg-emerald-50 border border-emerald-200 text-emerald-800 p-4 rounded-xl mb-6 shadow-sm flex items-center gap-3">
    <i class="ph-fill ph-check-circle text-xl text-emerald-600"></i>
    <p class="font-medium text-sm">Product successfully added to the catalog.</p>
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
                <i class="ph-bold ph-plus-circle text-primary"></i> Add New Product
            </h2>
            <form method="POST" action="products" class="space-y-4">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add">

                <div>
                    <label for="p_name" class="block text-sm font-semibold text-slate-700 mb-1.5">Product Name</label>
                    <input type="text" id="p_name" name="name" required maxlength="255" value="<?= e($form['name']) ?>" class="w-full bg-slate-50 border border-slate-300 text-slate-900 p-2.5 rounded-lg focus:bg-white focus:ring-2 focus:ring-primary focus:border-primary outline-none transition-all" placeholder="e.g. Basic Black T-Shirt">
                </div>

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label for="p_price" class="block text-sm font-semibold text-slate-700 mb-1.5">Selling Price</label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 flex items-center pl-3 text-slate-500 font-medium">$</span>
                            <input type="number" id="p_price" step="0.01" min="0" max="99999999.99" name="price" required value="<?= e($form['price']) ?>" class="w-full bg-slate-50 border border-slate-300 text-slate-900 py-2.5 pl-8 pr-3 rounded-lg focus:bg-white focus:ring-2 focus:ring-primary focus:border-primary outline-none transition-all" placeholder="0.00">
                        </div>
                    </div>
                    <div>
                        <label for="p_cost" class="block text-sm font-semibold text-slate-700 mb-1.5">Unit Cost</label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 flex items-center pl-3 text-slate-500 font-medium">$</span>
                            <input type="number" id="p_cost" step="0.01" min="0" max="99999999.99" name="cost" required value="<?= e($form['cost']) ?>" class="w-full bg-slate-50 border border-slate-300 text-slate-900 py-2.5 pl-8 pr-3 rounded-lg focus:bg-white focus:ring-2 focus:ring-primary focus:border-primary outline-none transition-all" placeholder="0.00">
                        </div>
                    </div>
                </div>

                <div>
                    <label for="p_stock" class="block text-sm font-semibold text-slate-700 mb-1.5">Initial Stock</label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 flex items-center pl-3 text-slate-500 font-medium"><i class="ph ph-stack"></i></span>
                        <input type="number" id="p_stock" name="stock" min="0" max="10000000" step="1" required value="<?= e($form['stock']) ?>" class="w-full bg-slate-50 border border-slate-300 text-slate-900 py-2.5 pl-9 pr-3 rounded-lg focus:bg-white focus:ring-2 focus:ring-primary focus:border-primary outline-none transition-all" placeholder="Quantity">
                    </div>
                </div>

                <button type="submit" class="w-full bg-primary hover:bg-primaryHover text-white py-3 rounded-lg font-bold shadow-md shadow-indigo-200 transition-all flex items-center justify-center gap-2 mt-4">
                    <i class="ph-bold ph-floppy-disk text-lg"></i> Save Product
                </button>
            </form>
        </div>
    </div>

    <div class="lg:col-span-2">
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden flex flex-col h-full">
            <div class="p-5 border-b border-slate-100 flex justify-between items-center bg-slate-50/50">
                <h2 class="text-lg font-bold text-slate-800">Catalog</h2>
                <div class="text-sm text-slate-500 font-medium"><i class="ph ph-list-numbers"></i> <?= $total_products ?> Items</div>
            </div>

            <div class="overflow-x-auto flex-1">
                <table class="min-w-full divide-y divide-slate-200">
                    <thead class="bg-slate-50">
                        <tr>
                            <th scope="col" class="px-6 py-4 text-left text-xs font-bold text-slate-500 uppercase tracking-wider">Product</th>
                            <th scope="col" class="px-6 py-4 text-left text-xs font-bold text-slate-500 uppercase tracking-wider">Price &amp; Margin</th>
                            <th scope="col" class="px-6 py-4 text-left text-xs font-bold text-slate-500 uppercase tracking-wider">Stock</th>
                        </tr>
                    </thead>
                    <tbody class="bg-white divide-y divide-slate-100">
                        <?php if (empty($products)): ?>
                        <tr>
                            <td colspan="3" class="px-6 py-12 text-center text-slate-400">
                                <i class="ph-duotone ph-package text-5xl mb-3 text-slate-300"></i>
                                <p class="text-base font-medium text-slate-600">No products added yet.</p>
                            </td>
                        </tr>
                        <?php endif; ?>

                        <?php foreach ($products as $p):
                            $profit = (float) $p['price'] - (float) $p['cost'];
                            $margin = (float) $p['price'] > 0 ? round(($profit / (float) $p['price']) * 100) : 0;
                            $is_low = (int) $p['stock'] <= (int) $p['low_stock_threshold'];
                        ?>
                        <tr class="hover:bg-slate-50 transition-colors">
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="flex items-center gap-4">
                                    <div class="h-12 w-12 flex-shrink-0 bg-slate-100 border border-slate-200 rounded-xl flex items-center justify-center text-slate-400"><i class="ph-fill ph-image text-2xl"></i></div>
                                    <div>
                                        <div class="text-sm font-bold text-slate-900"><?= e($p['name']) ?></div>
                                        <div class="text-xs font-medium text-slate-500 mt-0.5">ID: #<?= e(str_pad((string) $p['id'], 4, '0', STR_PAD_LEFT)) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <div class="text-sm font-bold text-slate-900">$<?= number_format((float) $p['price'], 2) ?></div>
                                <div class="text-xs text-emerald-600 font-semibold mt-0.5">+ $<?= number_format($profit, 2) ?> (<?= (int) $margin ?>%)</div>
                            </td>
                            <td class="px-6 py-4 whitespace-nowrap">
                                <?php if ($is_low): ?>
                                    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold bg-red-50 text-red-700 border border-red-200">
                                        <span class="w-2 h-2 rounded-full bg-red-500 animate-pulse"></span> <?= (int) $p['stock'] ?> in stock (Low)
                                    </span>
                                <?php else: ?>
                                    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        <span class="w-2 h-2 rounded-full bg-emerald-500"></span> <?= (int) $p['stock'] ?> in stock
                                    </span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?= nk_pager($page, $pages, 'products') ?>
        </div>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
