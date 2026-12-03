<?php

require_once __DIR__ . '/../src/auth.php';
require_role('admin');

$pageTitle = 'Адмін-панель — система складу';
$pageStyles = [];
$pageScript = 'assets/js/admin.js';
$csrfToken = csrf_token();
$currentUser = current_user();
require __DIR__ . '/includes/header.php';
?>
<div id="admin-page"
     data-csrf-token="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"
     data-user-id="<?= htmlspecialchars((string) $currentUser['id'], ENT_QUOTES, 'UTF-8') ?>">
    <h1 class="h2 mb-4">Адмін-панель</h1>
    <div class="alert d-none" id="admin-message" role="status" aria-live="polite"></div>

    <section class="card mb-4" aria-labelledby="admin-users-title">
        <div class="card-body">
            <h2 class="h4" id="admin-users-title">Користувачі та ролі</h2>
            <div class="table-responsive">
                <table class="table table-striped align-middle">
                    <thead>
                        <tr>
                            <th scope="col">Користувач</th>
                            <th scope="col" data-secondary="true">Email</th>
                            <th scope="col">Роль</th>
                            <th scope="col">Стан</th>
                            <th scope="col" data-secondary="true">Створено</th>
                            <th scope="col">Дія</th>
                        </tr>
                    </thead>
                    <tbody id="admin-users-list"></tbody>
                </table>
            </div>
        </div>
    </section>

    <section class="card mb-4" aria-labelledby="admin-audit-title">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center gap-2 mb-3">
                <h2 class="h4 mb-0" id="admin-audit-title">Журнал дій</h2>
                <button class="btn btn-outline-secondary" id="audit-refresh" type="button">Оновити</button>
            </div>
            <div class="table-responsive">
                <table class="table table-striped align-middle">
                    <thead>
                        <tr>
                            <th scope="col">Дата</th>
                            <th scope="col">Користувач</th>
                            <th scope="col">Дія</th>
                            <th scope="col">Об’єкт</th>
                            <th scope="col" data-secondary="true">ID</th>
                            <th scope="col">Деталі</th>
                            <th scope="col" data-secondary="true">IP</th>
                        </tr>
                    </thead>
                    <tbody id="admin-audit-list"></tbody>
                </table>
            </div>
        </div>
    </section>

    <section class="card mb-4" aria-labelledby="admin-backups-title">
        <div class="card-body">
            <div class="d-flex flex-column flex-sm-row justify-content-between gap-2 mb-3">
                <h2 class="h4 mb-0" id="admin-backups-title">Резервні копії БД</h2>
                <button class="btn btn-primary" id="backup-create" type="button">Створити дамп .sql</button>
            </div>
            <p class="text-muted">Файли зберігаються у закритій папці й доступні для завантаження адміністраторам.</p>
            <div class="table-responsive">
                <table class="table table-striped align-middle">
                    <thead>
                        <tr>
                            <th scope="col">Файл</th>
                            <th scope="col">Створено</th>
                            <th scope="col">Розмір</th>
                            <th scope="col">Завантажити</th>
                        </tr>
                    </thead>
                    <tbody id="admin-backups-list"></tbody>
                </table>
            </div>
        </div>
    </section>

    <section class="card" aria-labelledby="admin-server-title">
        <div class="card-body">
            <h2 class="h4" id="admin-server-title">Стан сервера</h2>
            <dl class="row mb-0">
                <dt class="col-sm-4">Версія PHP</dt>
                <dd class="col-sm-8" id="server-php-version">Завантаження…</dd>
                <dt class="col-sm-4">Вільне місце на диску</dt>
                <dd class="col-sm-8" id="server-disk-free">Завантаження…</dd>
                <dt class="col-sm-4">Загальний обсяг диска</dt>
                <dd class="col-sm-8" id="server-disk-total">Завантаження…</dd>
            </dl>
        </div>
    </section>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
