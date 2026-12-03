<?php

require_once __DIR__ . '/../src/auth.php';
require_role('worker', 'admin');

$pageTitle = 'Накладні — система складу';
$pageStyles = [];
$pageScript = 'assets/js/documents.js';
$csrfToken = csrf_token();
require __DIR__ . '/includes/header.php';
?>
<div id="documents-page" data-csrf-token="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-end gap-3 mb-4">
        <div>
            <h1 class="h2 mb-1">Накладні</h1>
            <p class="text-muted mb-0">Чернетки, проведені та скасовані документи.</p>
        </div>
        <button class="btn btn-primary" id="document-create" type="button">Створити накладну</button>
    </div>
    <div class="alert d-none" id="documents-message" role="status" aria-live="polite"></div>
    <div class="table-responsive">
        <table class="table table-striped table-hover align-middle">
            <thead>
                <tr>
                    <th scope="col">Номер</th>
                    <th scope="col">Тип</th>
                    <th scope="col">Статус</th>
                    <th scope="col">Контрагент</th>
                    <th scope="col">Створено</th>
                    <th scope="col" data-secondary="true">Працівник</th>
                    <th scope="col">Дії</th>
                </tr>
            </thead>
            <tbody id="documents-list"></tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="document-modal" tabindex="-1" aria-labelledby="document-modal-title"
     aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <form id="document-form">
                <div class="modal-header">
                    <h2 class="modal-title fs-5" id="document-modal-title">Чернетка накладної</h2>
                    <button class="btn-close" type="button" data-bs-dismiss="modal" aria-label="Закрити"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3 mb-4">
                        <div class="col-12 col-md-4">
                            <label class="form-label" for="document-type">Тип накладної</label>
                            <select class="form-select" id="document-type" name="type" required>
                                <option value="receipt">Прихід</option>
                                <option value="issue">Видаток</option>
                            </select>
                        </div>
                        <div class="col-12 col-md-8">
                            <label class="form-label" for="document-counterparty">Контрагент</label>
                            <select class="form-select" id="document-counterparty" name="counterparty_id">
                                <option value="">Не вказано</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="document-note">Примітка</label>
                            <textarea class="form-control" id="document-note" name="note" rows="2"
                                      maxlength="2000"></textarea>
                        </div>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h3 class="h5 mb-0">Товари</h3>
                        <button class="btn btn-sm btn-outline-primary" id="document-add-line" type="button">
                            Додати рядок
                        </button>
                    </div>
                    <div id="document-lines" class="vstack gap-2"></div>
                </div>
                <div class="modal-footer">
                    <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Закрити</button>
                    <button class="btn btn-primary" type="submit">Зберегти чернетку</button>
                </div>
            </form>
        </div>
    </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
