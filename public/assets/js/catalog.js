(() => {
    const form = document.querySelector('#catalog-filters');
    const results = document.querySelector('#catalog-results');
    const status = document.querySelector('#catalog-status');
    const categorySelect = document.querySelector('#catalog-category');
    const previousButton = document.querySelector('#catalog-previous');
    const nextButton = document.querySelector('#catalog-next');
    let page = 1;
    let pageCount = 1;
    let categoriesLoaded = false;

    function element(tag, className, text) {
        const node = document.createElement(tag);
        if (className) node.className = className;
        if (text !== undefined) node.textContent = text;
        return node;
    }

    function money(value) {
        return `${Number(value).toLocaleString('uk-UA', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} грн`;
    }

    function renderCategories(categories) {
        if (categoriesLoaded) return;
        for (const category of categories) {
            const option = element('option', '', category.name);
            option.value = category.id;
            categorySelect.append(option);
        }
        categoriesLoaded = true;
    }

    function renderProducts(items) {
        results.replaceChildren();
        if (items.length === 0) {
            results.append(element('p', 'col-12 text-muted', 'За заданими умовами товарів не знайдено.'));
            return;
        }

        for (const item of items) {
            const column = element('div', 'catalog-item');
            const card = element('article', 'card h-100');
            const body = element('div', 'card-body d-flex flex-column');
            const category = element('div', 'catalog-category small text-muted mb-2', item.category_name);
            category.dataset.label = 'Група';
            body.append(category);

            const title = element('h2', 'h5');
            const link = element('a', 'text-decoration-none', item.name);
            link.href = `product.php?id=${encodeURIComponent(item.id)}`;
            title.append(link);
            title.dataset.label = 'Товар';
            body.append(title);
            const barcode = element('p', 'catalog-barcode small mb-2', `Штрихкод: ${item.barcode}`);
            barcode.dataset.label = 'Штрихкод';
            body.append(barcode);

            const quantity = Number(item.quantity);
            const stock = element(
                'p',
                quantity > 0 ? 'catalog-stock in-stock mt-auto mb-2' : 'catalog-stock out-of-stock mt-auto mb-2',
                quantity > 0 ? `У наявності: ${quantity} ${item.unit}` : 'Немає в наявності'
            );
            stock.dataset.label = 'Залишок';
            body.append(stock);
            const price = element('p', 'catalog-price mb-0', money(item.price));
            price.dataset.label = 'Ціна';
            body.append(price);
            const addButton = element('button', 'btn btn-primary mt-3', 'Додати до кошика');
            addButton.type = 'button';
            addButton.disabled = quantity <= 0;
            addButton.addEventListener('click', () => addToCart(item.id, addButton));
            body.append(addButton);

            card.append(body);
            column.append(card);
            results.append(column);
        }
    }

    async function addToCart(productId, button) {
        button.disabled = true;
        try {
            const response = await fetch('../api/cart.php', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': form.dataset.csrfToken
                },
                body: JSON.stringify({ product_id: productId, quantity: '1.000' })
            });
            const data = await response.json();
            if (!response.ok) throw new Error(data.error || 'Не вдалося додати товар до кошика.');
            status.textContent = 'Товар додано до кошика.';
        } catch (error) {
            status.textContent = error.message;
        } finally {
            button.disabled = false;
        }
    }

    async function loadCatalog() {
        status.textContent = 'Завантаження…';
        results.replaceChildren();
        const params = new URLSearchParams(new FormData(form));
        params.set('page', String(page));

        try {
            const response = await fetch(`../api/catalog.php?${params.toString()}`, {
                headers: { Accept: 'application/json' }
            });
            const data = await response.json();
            if (!response.ok) throw new Error(data.error || 'Не вдалося завантажити каталог.');

            renderCategories(data.categories);
            renderProducts(data.items);
            pageCount = Math.max(1, data.pagination.pages);
            status.textContent = `Знайдено: ${data.pagination.total}. Сторінка ${data.pagination.page} з ${pageCount}.`;
            previousButton.disabled = page <= 1;
            nextButton.disabled = page >= pageCount;
        } catch (error) {
            status.textContent = error.message;
            results.replaceChildren();
            previousButton.disabled = true;
            nextButton.disabled = true;
        }
    }

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        page = 1;
        loadCatalog();
    });
    for (const id of ['catalog-category', 'catalog-availability', 'catalog-sort']) {
        document.getElementById(id).addEventListener('change', () => {
            page = 1;
            loadCatalog();
        });
    }
    previousButton.addEventListener('click', () => {
        if (page > 1) {
            page--;
            loadCatalog();
        }
    });
    nextButton.addEventListener('click', () => {
        if (page < pageCount) {
            page++;
            loadCatalog();
        }
    });

    loadCatalog();
})();
