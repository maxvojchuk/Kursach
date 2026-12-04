<?php

require_once __DIR__ . '/../src/auth.php';
require_role('worker', 'admin');

$pageTitle = 'Дашборд — система складу';
$pageScript = 'assets/js/dashboard.js';
$pageExternalScripts = [
    'https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js',
];
require __DIR__ . '/includes/header.php';
?>
<div id="dashboard-page">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-end gap-3 mb-4">
        <div>
            <h1 class="h2 mb-1">Дашборд складу</h1>
            <p class="text-muted mb-0" id="dashboard-period">Завантаження звітів…</p>
        </div>
        <div class="d-flex flex-wrap gap-2" id="dashboard-export-links">
            <a class="btn btn-outline-primary" href="../api/export.php?report=stock">Залишки CSV</a>
            <a class="btn btn-outline-primary" href="../api/export.php?report=movements">Рух за 30 днів CSV</a>
            <a class="btn btn-outline-primary" href="../api/export.php?report=top_products">Топ-10 CSV</a>
            <a class="btn btn-outline-primary" href="../api/export.php?report=low_stock">Малі залишки CSV</a>
        </div>
    </div>

    <section class="dashboard-kpis mb-4" aria-label="Ключові показники складу">
        <article class="dashboard-kpi">
            <span class="dashboard-kpi-label">Залишок</span>
            <strong id="dashboard-stock-total" aria-live="polite">—</strong>
            <span class="dashboard-kpi-note">одиниць на складі</span>
        </article>
        <article class="dashboard-kpi">
            <span class="dashboard-kpi-label">Надходження</span>
            <strong id="dashboard-receipt-total" aria-live="polite">—</strong>
            <span class="dashboard-kpi-note">одиниць за 30 днів</span>
        </article>
        <article class="dashboard-kpi">
            <span class="dashboard-kpi-label">Видаток</span>
            <strong id="dashboard-issue-total" aria-live="polite">—</strong>
            <span class="dashboard-kpi-note">одиниць за 30 днів</span>
        </article>
        <article class="dashboard-kpi">
            <span class="dashboard-kpi-label">Малі залишки</span>
            <strong id="dashboard-low-stock-total" aria-live="polite">—</strong>
            <span class="dashboard-kpi-note">товарів для поповнення</span>
        </article>
    </section>

    <div class="alert d-none" id="dashboard-message" role="status" aria-live="polite"></div>
    <div class="row g-4 mb-4">
        <section class="col-12 col-xl-6" aria-labelledby="stock-chart-title">
            <div class="card h-100">
                <div class="card-body">
                    <h2 class="h5" id="stock-chart-title">Залишки за групами</h2>
                    <div class="dashboard-chart">
                        <canvas id="stock-chart" role="img" aria-label="Діаграма залишків за групами"></canvas>
                    </div>
                </div>
            </div>
        </section>
        <section class="col-12 col-xl-6" aria-labelledby="movement-chart-title">
            <div class="card h-100">
                <div class="card-body">
                    <h2 class="h5" id="movement-chart-title">Рух товарів за 30 днів</h2>
                    <div class="dashboard-chart">
                        <canvas id="movement-chart" role="img" aria-label="Прихід і видаток за днями"></canvas>
                    </div>
                </div>
            </div>
        </section>
        <section class="col-12" aria-labelledby="top-products-title">
            <div class="card">
                <div class="card-body">
                    <h2 class="h5" id="top-products-title">Топ-10 за обсягом видатку за 30 днів</h2>
                    <div class="dashboard-chart dashboard-chart-wide">
                        <canvas id="top-products-chart" role="img" aria-label="Десять товарів із найбільшим видатком"></canvas>
                    </div>
                </div>
            </div>
        </section>
    </div>

    <section class="card" aria-labelledby="low-stock-title">
        <div class="card-body">
            <h2 class="h5" id="low-stock-title">Малі залишки</h2>
            <p class="text-muted">Активні товари, для яких поточний залишок не перевищує мінімальний.</p>
            <div class="table-responsive">
                <table class="table table-striped align-middle mb-0">
                    <thead>
                        <tr>
                            <th scope="col">Товар</th>
                            <th scope="col">Штрихкод</th>
                            <th scope="col">Залишок</th>
                            <th scope="col">Мінімальний залишок</th>
                        </tr>
                    </thead>
                    <tbody id="low-stock-list"></tbody>
                </table>
            </div>
        </div>
    </section>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
