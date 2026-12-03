<?php

$pageTitle = 'Каталог товарів — система складу';
$pageStyles = ['assets/css/pages/catalog.css'];
$pageScript = 'assets/js/catalog.js';
$csrfToken = csrf_token();
require __DIR__ . '/includes/header.php';
?>
<section class="mb-4">
    <h1 class="h2">Каталог товарів</h1>
    <p class="text-muted">Знайдіть товар за назвою або штрихкодом.</p>
    <form class="row g-2 align-items-end" id="catalog-filters"
          data-csrf-token="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
        <div class="col-12 col-md-4">
            <label class="form-label" for="catalog-search">Пошук</label>
            <input class="form-control" id="catalog-search" name="q" type="search" maxlength="100"
                   placeholder="Назва або EAN-13">
        </div>
        <div class="col-12 col-sm-6 col-md-3">
            <label class="form-label" for="catalog-category">Група</label>
            <select class="form-select" id="catalog-category" name="category">
                <option value="">Усі групи</option>
            </select>
        </div>
        <div class="col-12 col-sm-6 col-md-2">
            <label class="form-label" for="catalog-availability">Наявність</label>
            <select class="form-select" id="catalog-availability" name="availability">
                <option value="all">Усі товари</option>
                <option value="in_stock">Є в наявності</option>
                <option value="out_of_stock">Немає в наявності</option>
            </select>
        </div>
        <div class="col-12 col-sm-8 col-md-2">
            <label class="form-label" for="catalog-sort">Сортування</label>
            <select class="form-select" id="catalog-sort" name="sort">
                <option value="name_asc">Назва: А—Я</option>
                <option value="name_desc">Назва: Я—А</option>
                <option value="price_asc">Ціна: зростання</option>
                <option value="price_desc">Ціна: спадання</option>
                <option value="stock_asc">Залишок: зростання</option>
                <option value="stock_desc">Залишок: спадання</option>
            </select>
        </div>
        <div class="col-12 col-sm-4 col-md-1 d-grid">
            <button class="btn btn-primary" type="submit">Знайти</button>
        </div>
    </form>
</section>
<div class="d-flex justify-content-between align-items-center mb-3">
    <p class="mb-0 text-muted" id="catalog-status" aria-live="polite"></p>
    <div class="btn-group" aria-label="Сторінки каталогу">
        <button class="btn btn-outline-secondary" id="catalog-previous" type="button" disabled>Назад</button>
        <button class="btn btn-outline-secondary" id="catalog-next" type="button" disabled>Далі</button>
    </div>
</div>
<div class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 row-cols-xl-4 g-3 catalog-results" id="catalog-results"></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
