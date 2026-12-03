<?php

require_once __DIR__ . '/../src/auth.php';
require_role('worker', 'admin');

$pageTitle = 'Керування даними — система складу';
$pageStyles = [];
$pageScript = 'assets/js/manage.js';
$csrfToken = csrf_token();
require __DIR__ . '/includes/header.php';
?>
<div id="management" data-csrf-token="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-end gap-3 mb-4">
        <div>
            <h1 class="h2 mb-1">Керування даними</h1>
            <p class="text-muted mb-0">Товари, групи та контрагенти.</p>
        </div>
        <div class="d-flex gap-2">
            <label class="visually-hidden" for="management-entity">Тип записів</label>
            <select class="form-select" id="management-entity">
                <option value="products">Товари</option>
                <option value="categories">Групи товарів</option>
                <option value="counterparties">Контрагенти</option>
            </select>
            <button class="btn btn-primary text-nowrap" id="management-add" type="button">Додати</button>
        </div>
    </div>
    <div class="alert d-none" id="management-message" role="status" aria-live="polite"></div>
    <div class="table-responsive">
        <table class="table table-striped table-hover align-middle">
            <thead id="management-head"></thead>
            <tbody id="management-body"></tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="management-modal" tabindex="-1" aria-labelledby="management-modal-title"
     aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable">
        <div class="modal-content">
            <form id="management-form">
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="management-modal-title">Запис</h2>
                    <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Закрити"></button>
                </div>
                <div class="modal-body" id="management-fields"></div>
                <div class="modal-footer">
                    <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Скасувати</button>
                    <button class="btn btn-primary" type="submit">Зберегти</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
