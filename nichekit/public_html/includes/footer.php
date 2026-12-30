<?php
/**
 * NicheKit - Page footer.
 *
 * WHAT CHANGED:
 *  - The permanent per-link "loading-lock" is gone. It disabled a link forever after one click, so
 *    Back (bfcache), Esc, or a stalled request left dead links. The replacement lives in
 *    assets/js/app.js: a navigation guard that blocks double-clicks on the SAME URL, ignores a
 *    different link for 450 ms after the first click, shows a progress bar, and ALWAYS resets
 *    (pageshow + 10 s failsafe). Forms get the same treatment (one submit, buttons disabled).
 *  - Scripts are external, versioned and deferred (cached by the browser, never block rendering).
 *  - Pages can append page-specific scripts via $page_scripts = ['assets/js/pos.js'];
 *  - Flushes the output buffer started in header.php.
 */
$nk_page_scripts = (isset($page_scripts) && is_array($page_scripts)) ? $page_scripts : array();
?>
</main>
<footer class="mt-12 py-8 bg-white border-t border-slate-200">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex flex-col md:flex-row justify-between items-center">
        <p class="text-sm text-slate-500 font-medium">&copy; <?= e(date('Y')) ?> NicheKit. All rights reserved.</p>
        <div class="mt-4 md:mt-0 flex items-center gap-2">
            <span class="text-xs text-slate-400">Powered by</span>
            <img src="assets/img/hkndev-logo.svg" alt="HKNDEV" class="h-5" width="67" height="20" loading="lazy">
        </div>
    </div>
</footer>
<script src="<?= e(nk_asset('assets/js/app.js')) ?>" defer></script>
<?php foreach ($nk_page_scripts as $nk_src): ?>
<script src="<?= e(nk_asset((string) $nk_src)) ?>" defer></script>
<?php endforeach; ?>
</body>
</html>
<?php
if (ob_get_level() > 0) {
    ob_end_flush();
}
