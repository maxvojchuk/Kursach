<?php

require_once __DIR__ . '/../src/auth.php';

$currentUser = current_user();
$pageTitle = 'Кошик — система складу';
$pageStyles = ['assets/css/pages/cart.css'];
$pageScript = 'assets/js/cart.js';
$csrfToken = csrf_token();
require __DIR__ . '/includes/header.php';
?>
<div id="cart-page" class="cart-page"
     data-csrf-token="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>"
     data-role="<?= htmlspecialchars($currentUser['role'] ?? 'guest', ENT_QUOTES, 'UTF-8') ?>">
    <h1 class="h2">Кошик</h1>
    <div class="alert d-none" id="cart-message" role="status" aria-live="polite"></div>
    <div class="table-responsive">
        <table class="table align-middle">
            <thead>
                <tr>
                    <th scope="col">Товар</th>
                    <th scope="col">Ціна</th>
                    <th scope="col">Залишок</th>
                    <th scope="col">Кількість</th>
                    <th scope="col">Сума</th>
                    <th scope="col"><span class="visually-hidden">Дії</span></th>
                </tr>
            </thead>
            <tbody id="cart-items"></tbody>
        </table>
    </div>
    <div class="d-flex justify-content-end mb-4">
        <p class="h4">Разом: <span id="cart-total">0,00 грн</span></p>
    </div>
    <section class="card">
        <div class="card-body">
            <h2 class="h4">Оформлення замовлення</h2>
            <form id="checkout-form">
                <div id="guest-customer-fields">
                    <div class="mb-3">
                        <label class="form-label" for="customer-name">Ім’я</label>
                        <input class="form-control" id="customer-name" name="customer_name"
                               type="text" maxlength="120" autocomplete="name" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="customer-email">Електронна пошта</label>
                        <input class="form-control" id="customer-email" name="customer_email"
                               type="email" maxlength="190" autocomplete="email" required>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label" for="customer-phone">Телефон</label>
                    <input class="form-control" id="customer-phone" name="customer_phone"
                           type="tel" maxlength="32" autocomplete="tel">
                </div>
                <div class="mb-3">
                    <label class="form-label" for="order-note">Примітка</label>
                    <textarea class="form-control" id="order-note" name="note" rows="2" maxlength="2000"></textarea>
                </div>
                <div class="checkout-action-panel">
                    <button class="btn btn-success" id="checkout-submit" type="submit" disabled>
                        Оформити замовлення
                    </button>
                </div>
            </form>
        </div>
    </section>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
