<?php
/**
 * Dashboard.
 * WHAT CHANGED: logic before header.php; DATE(created_at) = ? (non-sargable, cannot use an index)
 * replaced by a half-open range that can; the two COUNT queries merged into one round trip;
 * the recent-sales JOIN now also requires c.business_id = s.business_id (tenant isolation even
 * if a bad client_id was ever stored); every dynamic value escaped with e().
 */
require_once __DIR__ . '/includes/auth.php';
require_login();
$business_id = get_business_id();
$pdo = db();

$day_start = date('Y-m-d 00:00:00');
$day_end   = date('Y-m-d 00:00:00', strtotime('+1 day'));

$stmt = $pdo->prepare("SELECT COALESCE(SUM(total_amount), 0) AS rev, COALESCE(SUM(total_amount - total_cost), 0) AS profit FROM sales WHERE business_id = ? AND status = 'completed' AND created_at >= ? AND created_at < ?");
$stmt->execute(array($business_id, $day_start, $day_end));
$today_stats = $stmt->fetch();

$stmt = $pdo->prepare('SELECT (SELECT COUNT(*) FROM clients WHERE business_id = ?) AS customers, (SELECT COUNT(*) FROM products WHERE business_id = ? AND stock <= low_stock_threshold) AS low_stock');
$stmt->execute(array($business_id, $business_id));
$counts = $stmt->fetch();
$total_customers = (int) $counts['customers'];
$low_stock       = (int) $counts['low_stock'];

$stmt = $pdo->prepare('SELECT s.id, s.total_amount, s.status, s.created_at, c.name AS client_name FROM sales s LEFT JOIN clients c ON c.id = s.client_id AND c.business_id = s.business_id WHERE s.business_id = ? ORDER BY s.created_at DESC LIMIT 6');
$stmt->execute(array($business_id));
$sales = $stmt->fetchAll();

$page_title = 'Overview';
require_once __DIR__ . '/includes/header.php';
?>
<div class="mb-8">
    <h1 class="text-2xl font-bold text-slate-900 flex items-center gap-2">
        Welcome back, <?= e($_SESSION['user_name'] ?? '') ?> <span class="text-3xl">👋</span>
    </h1>
    <p class="text-slate-500 mt-1">Here is the summary of your business today.</p>
</div>

<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
    <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm relative overflow-hidden group hover:border-indigo-300 transition-colors">
        <div class="absolute top-0 right-0 p-4 opacity-10 group-hover:opacity-20 transition-opacity"><i class="ph-fill ph-wallet text-6xl text-primary"></i></div>
        <div class="text-sm font-semibold text-slate-500 mb-2 flex items-center gap-2"><i class="ph-fill ph-trend-up text-primary"></i> Today's Revenue</div>
        <div class="text-3xl font-bold text-slate-900">$<?= number_format((float) $today_stats['rev'], 2) ?></div>
    </div>
    
    <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm relative overflow-hidden group hover:border-emerald-300 transition-colors">
        <div class="absolute top-0 right-0 p-4 opacity-10 group-hover:opacity-20 transition-opacity"><i class="ph-fill ph-chart-line-up text-6xl text-emerald-600"></i></div>
        <div class="text-sm font-semibold text-slate-500 mb-2 flex items-center gap-2"><i class="ph-fill ph-money text-emerald-500"></i> Est. Gross Profit</div>
        <div class="text-3xl font-bold text-emerald-600">$<?= number_format((float) $today_stats['profit'], 2) ?></div>
    </div>
    
    <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm relative overflow-hidden group hover:border-blue-300 transition-colors">
        <div class="absolute top-0 right-0 p-4 opacity-10 group-hover:opacity-20 transition-opacity"><i class="ph-fill ph-users-three text-6xl text-blue-600"></i></div>
        <div class="text-sm font-semibold text-slate-500 mb-2 flex items-center gap-2"><i class="ph-fill ph-users text-blue-500"></i> Total Customers</div>
        <div class="text-3xl font-bold text-slate-900"><?= $total_customers ?></div>
    </div>
    
    <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm relative overflow-hidden group hover:border-red-300 transition-colors">
        <div class="absolute top-0 right-0 p-4 opacity-10 group-hover:opacity-20 transition-opacity"><i class="ph-fill ph-warning-octagon text-6xl text-red-600"></i></div>
        <div class="text-sm font-semibold text-slate-500 mb-2 flex items-center gap-2"><i class="ph-fill ph-warning text-red-500"></i> Low Stock Alert</div>
        <div class="text-3xl font-bold <?= $low_stock > 0 ? 'text-red-600' : 'text-slate-900' ?>"><?= $low_stock ?></div>
    </div>
</div>

<div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
    <div class="p-5 border-b border-slate-100 flex justify-between items-center bg-slate-50/50">
        <h2 class="text-lg font-bold text-slate-800 flex items-center gap-2"><i class="ph-duotone ph-receipt text-primary"></i> Recent Sales</h2>
        <a href="sales" class="text-sm font-medium text-primary hover:text-primaryHover flex items-center gap-1">New Sale <i class="ph-bold ph-arrow-right"></i></a>
    </div>
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-slate-200">
            <thead class="bg-slate-50">
                <tr>
                    <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 uppercase tracking-wider">Order ID / Date</th>
                    <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 uppercase tracking-wider">Customer</th>
                    <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 uppercase tracking-wider">Amount</th>
                    <th class="px-6 py-4 text-left text-xs font-bold text-slate-500 uppercase tracking-wider">Status</th>
                </tr>
            </thead>
            <tbody class="bg-white divide-y divide-slate-100">
                <?php if (empty($sales)): ?>
                <tr><td colspan="4" class="px-6 py-8 text-center text-slate-400">No sales recorded yet.</td></tr>
                <?php endif; ?>
                
                <?php foreach($sales as $sale): ?>
                <tr class="hover:bg-slate-50 transition-colors">
                    <td class="px-6 py-4 whitespace-nowrap">
                        <div class="text-sm font-bold text-slate-900">#<?= e(str_pad((string) $sale['id'], 5, '0', STR_PAD_LEFT)) ?></div>
                        <div class="text-xs font-medium text-slate-500 mt-0.5"><?= e(date('M d, Y H:i', strtotime($sale['created_at']))) ?></div>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap">
                        <div class="text-sm font-medium text-slate-900 flex items-center gap-2">
                            <i class="ph-fill ph-user-circle text-slate-400 text-lg"></i>
                            <?= e($sale['client_name'] ?? 'Guest Customer') ?>
                        </div>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap">
                        <div class="text-sm font-bold text-slate-900">$<?= number_format((float) $sale['total_amount'], 2) ?></div>
                    </td>
                    <td class="px-6 py-4 whitespace-nowrap">
                        <?php if ($sale['status'] === 'completed'): ?>
                            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                <i class="ph-bold ph-check"></i> Completed
                            </span>
                        <?php else: ?>
                            <span class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg text-xs font-bold bg-red-50 text-red-700 border border-red-200">
                                <i class="ph-bold ph-x"></i> Cancelled
                            </span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require_once __DIR__ . '/includes/footer.php'; ?>