<?php

require_once __DIR__ . '/../src/auth.php';
require_role('worker', 'admin');

$pageTitle = 'Тестові штрихкоди — система складу';
$pageStyles = ['assets/css/pages/barcodes.css'];
$pageScript = 'assets/js/barcodes.js';
$pageBodyClass = 'barcodes-print';
require __DIR__ . '/includes/header.php';
?>
<div id="barcodes-page">
    <div id="barcode-print-controls" class="barcode-print__controls d-flex flex-column flex-sm-row justify-content-between gap-3 mb-4">
        <div>
            <h1 class="h2 mb-1">Тестові штрихкоди</h1>
            <p class="text-muted mb-0">Надрукуйте етикетки й перевірте їх сторінкою сканера.</p>
        </div>
        <div class="d-flex gap-2 align-items-start">
            <a class="btn btn-outline-primary" href="scanner.php">До сканера</a>
            <button class="btn btn-primary" id="print-barcodes" type="button">Друк</button>
        </div>
    </div>
    <div class="barcode-print__message alert d-none" id="barcodes-message" role="status" aria-live="polite"></div>
    <div class="barcode-grid" id="barcode-list" aria-live="polite"></div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
