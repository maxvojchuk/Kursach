<?php

require_once __DIR__ . '/../src/auth.php';
require_role('worker', 'admin');

$pageTitle = 'Сканер штрихкодів — система складу';
$pageStyles = ['assets/css/pages/scanner.css'];
$pageScript = 'assets/js/scanner.js';
$pageExternalScripts = [
    'https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js',
];
$csrfToken = csrf_token();
require __DIR__ . '/includes/header.php';
?>
<div id="scanner-page" class="scanner-page"
     data-csrf-token="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-end gap-3 mb-4">
        <div>
            <h1 class="h2 mb-1">Сканер штрихкодів</h1>
            <p class="text-muted mb-0">Знайдіть товар і передайте його в чернетку накладної.</p>
        </div>
        <a class="btn btn-outline-primary" href="barcodes.php">Тестові штрихкоди для друку</a>
    </div>

    <div class="alert alert-info" role="note">
        Для доступу до камери потрібне захищене з’єднання HTTPS або локальна адреса localhost.
        Якщо камера недоступна, введіть штрихкод вручну.
    </div>
    <div class="scanner-page__message alert d-none" id="scanner-message" role="status" aria-live="polite"></div>

    <section class="card mb-4" aria-labelledby="camera-title">
        <div class="card-body">
            <h2 class="h5" id="camera-title">Камера</h2>
            <div class="d-flex flex-wrap gap-2 mb-3">
                <button class="btn btn-primary" id="camera-start" type="button">Увімкнути камеру</button>
                <button class="btn btn-outline-secondary" id="camera-stop" type="button" disabled>
                    Зупинити камеру
                </button>
            </div>
            <div id="barcode-reader" class="scanner-reader"></div>
        </div>
    </section>

    <section class="card mb-4" aria-labelledby="manual-title">
        <div class="card-body">
            <h2 class="h5" id="manual-title">Ручне введення</h2>
            <form id="barcode-form" class="row g-2 align-items-end">
                <div class="col-12 col-md-8">
                    <label class="form-label" for="barcode-input">Штрихкод EAN-13</label>
                    <input class="form-control" id="barcode-input" name="barcode" type="text"
                           inputmode="numeric" pattern="[0-9]{13}" maxlength="13" autocomplete="off" required>
                </div>
                <div class="col-12 col-md-4 d-grid">
                    <button class="btn btn-outline-primary" type="submit">Знайти товар</button>
                </div>
            </form>
        </div>
    </section>

    <section class="scanner-page__unknown-product card mb-4" id="unknown-product-panel" hidden aria-labelledby="unknown-title">
        <div class="card-body">
            <h2 class="h5" id="unknown-title">Новий товар</h2>
            <p class="text-muted">Штрихкод не знайдено. Заповніть форму, щоб створити товар і додати його до накладної.</p>
            <form id="new-product-form" class="row g-3">
                <div class="col-12 col-md-6">
                    <label class="form-label" for="new-product-name">Назва</label>
                    <input class="form-control" id="new-product-name" name="name" maxlength="190" required>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label" for="new-product-category">Група</label>
                    <select class="form-select" id="new-product-category" name="category_id" required></select>
                </div>
                <div class="col-12 col-sm-4">
                    <label class="form-label" for="new-product-barcode">Штрихкод EAN-13</label>
                    <input class="form-control" id="new-product-barcode" name="barcode" type="text"
                           inputmode="numeric" pattern="[0-9]{13}" maxlength="13" readonly required>
                </div>
                <div class="col-12 col-sm-4">
                    <label class="form-label" for="new-product-unit">Одиниця виміру</label>
                    <input class="form-control" id="new-product-unit" name="unit" maxlength="32"
                           value="шт." required>
                </div>
                <div class="col-12 col-sm-4">
                    <label class="form-label" for="new-product-price">Ціна</label>
                    <input class="form-control" id="new-product-price" name="price" type="number"
                           min="0" step="0.01" value="0.00" required>
                </div>
                <div class="col-12 col-sm-4">
                    <label class="form-label" for="new-product-minimum">Мінімальний залишок</label>
                    <input class="form-control" id="new-product-minimum" name="min_quantity" type="number"
                           min="0" step="0.001" value="0.000" required>
                </div>
                <div class="col-12">
                    <button class="btn btn-success" type="submit">Створити товар і додати</button>
                </div>
            </form>
        </div>
    </section>

    <section class="card" aria-labelledby="scanned-title">
        <div class="card-body">
            <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2 mb-3">
                <h2 class="h5 mb-0" id="scanned-title">Товари для накладної</h2>
                <button class="btn btn-success" id="send-to-document" type="button" disabled>
                    Передати в накладну
                </button>
            </div>
            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead>
                        <tr>
                            <th scope="col">Товар</th>
                            <th scope="col">Штрихкод</th>
                            <th scope="col">Кількість</th>
                            <th scope="col"><span class="visually-hidden">Дії</span></th>
                        </tr>
                    </thead>
                    <tbody id="scanned-products"></tbody>
                </table>
            </div>
        </div>
    </section>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
