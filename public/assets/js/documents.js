(() => {
    const root = document.querySelector('#documents-page');
    const list = document.querySelector('#documents-list');
    const message = document.querySelector('#documents-message');
    const createButton = document.querySelector('#document-create');
    const form = document.querySelector('#document-form');
    const modalTitle = document.querySelector('#document-modal-title');
    const typeSelect = document.querySelector('#document-type');
    const counterpartySelect = document.querySelector('#document-counterparty');
    const noteInput = document.querySelector('#document-note');
    const linesContainer = document.querySelector('#document-lines');
    const modal = bootstrap.Modal.getOrCreateInstance(document.querySelector('#document-modal'));
    const csrfToken = root.dataset.csrfToken;
    let products = [];
    let counterparties = [];
    let editingId = null;
    let lineNumber = 0;

    function showMessage(text, kind) {
        message.textContent = text;
        message.className = `alert alert-${kind}`;
        message.classList.remove('d-none');
    }

    async function request(url, options = {}) {
        const headers = {
            Accept: 'application/json',
            ...(options.body ? { 'Content-Type': 'application/json' } : {}),
            ...(options.method && options.method !== 'GET' ? { 'X-CSRF-Token': csrfToken } : {})
        };
        const response = await fetch(url, { ...options, headers });
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || 'Запит не виконано.');
        return data;
    }

    function documentType(type) {
        return type === 'receipt' ? 'Прихід' : 'Видаток';
    }

    function statusLabel(status) {
        return {
            draft: 'Чернетка',
            posted: 'Проведено',
            cancelled: 'Скасовано'
        }[status] || status;
    }

    function cell(row, text, label) {
        const td = document.createElement('td');
        td.textContent = text || '—';
        if (label) td.dataset.label = label;
        row.append(td);
        return td;
    }

    async function loadDocuments() {
        const table = list.closest('.table-responsive');
        table.setAttribute('aria-busy', 'true');
        try {
            const data = await request('../api/documents.php');
            list.replaceChildren();
            if (data.items.length === 0) {
                const row = document.createElement('tr');
                const empty = cell(row, 'Накладних поки немає.');
                empty.colSpan = 7;
                empty.className = 'text-center text-muted py-4';
                list.append(row);
                return true;
            }

            for (const item of data.items) {
                const row = document.createElement('tr');
                cell(row, item.document_number, 'Номер');
                cell(row, documentType(item.type), 'Тип');
                const status = statusLabel(item.status);
                const statusCell = document.createElement('td');
                statusCell.dataset.label = 'Статус';
                const badge = document.createElement('span');
                badge.className = `badge status-badge status-${item.status}`;
                badge.textContent = status;
                statusCell.append(badge);
                row.append(statusCell);
                cell(row, item.counterparty_name, 'Контрагент');
                cell(row, item.created_at, 'Створено');
                const creatorCell = cell(row, item.creator_name, 'Автор');
                creatorCell.dataset.secondary = 'true';

                const actions = document.createElement('td');
                actions.dataset.label = 'Дії';
                actions.className = 'text-nowrap';
                const printLink = document.createElement('a');
                printLink.className = 'btn btn-sm btn-outline-dark me-1 mb-1';
                printLink.href = `document_print.php?id=${encodeURIComponent(item.id)}`;
                printLink.target = '_blank';
                printLink.rel = 'noopener';
                printLink.textContent = 'Друк';
                actions.append(printLink);
                if (item.status === 'draft') {
                    actions.append(actionButton('Змінити', 'outline-primary', () => editDocument(item.id)));
                    actions.append(actionButton('Провести', 'success', () => changeStatus(item.id, 'post')));
                }
                if (item.status !== 'cancelled') {
                    actions.append(actionButton('Скасувати', 'outline-danger', () => changeStatus(item.id, 'cancel')));
                }
                row.append(actions);
                list.append(row);
            }
            return true;
        } catch (error) {
            showMessage(error.message, 'danger');
            return false;
        } finally {
            table.removeAttribute('aria-busy');
        }
    }

    function actionButton(label, style, handler) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = `btn btn-sm btn-${style} me-1 mb-1`;
        button.textContent = label;
        button.addEventListener('click', handler);
        return button;
    }

    async function loadLookups() {
        if (products.length > 0 && counterparties.length > 0) return;
        const [productData, counterpartyData] = await Promise.all([
            request('../api/products.php'),
            request('../api/counterparties.php')
        ]);
        products = productData.items;
        counterparties = counterpartyData.items;
    }

    function renderCounterparties(selectedId = '') {
        const previousValue = selectedId || counterpartySelect.value;
        counterpartySelect.replaceChildren();
        const emptyOption = document.createElement('option');
        emptyOption.value = '';
        emptyOption.textContent = 'Не вказано';
        counterpartySelect.append(emptyOption);

        const allowed = typeSelect.value === 'receipt'
            ? ['supplier', 'both']
            : ['customer', 'both'];
        for (const item of counterparties.filter((counterparty) => allowed.includes(counterparty.type))) {
            const option = document.createElement('option');
            option.value = item.id;
            option.textContent = item.name;
            counterpartySelect.append(option);
        }
        if ([...counterpartySelect.options].some((option) => option.value === String(previousValue))) {
            counterpartySelect.value = String(previousValue);
        }
    }

    function addLine(item = null) {
        lineNumber++;
        const row = document.createElement('div');
        row.className = 'row g-2 align-items-end border rounded p-2 mx-0';

        const productColumn = document.createElement('div');
        productColumn.className = 'col-12 col-lg-6';
        const productLabel = document.createElement('label');
        productLabel.className = 'form-label';
        productLabel.textContent = 'Товар';
        const productSelect = document.createElement('select');
        productSelect.className = 'form-select';
        productSelect.required = true;
        for (const product of products) {
            const option = document.createElement('option');
            option.value = product.id;
            option.textContent = `${product.name} — ${product.barcode}`;
            productSelect.append(option);
        }
        if (item) productSelect.value = String(item.product_id);
        productLabel.htmlFor = `line-product-${lineNumber}`;
        productSelect.id = productLabel.htmlFor;
        productColumn.append(productLabel, productSelect);

        const quantityColumn = document.createElement('div');
        quantityColumn.className = 'col-6 col-lg-2';
        const quantityLabel = document.createElement('label');
        quantityLabel.className = 'form-label';
        quantityLabel.textContent = 'Кількість';
        const quantity = document.createElement('input');
        quantity.className = 'form-control';
        quantity.type = 'number';
        quantity.min = '0.001';
        quantity.step = '0.001';
        quantity.required = true;
        quantity.value = item ? item.quantity : '1.000';
        quantityLabel.htmlFor = `line-quantity-${lineNumber}`;
        quantity.id = quantityLabel.htmlFor;
        quantityColumn.append(quantityLabel, quantity);

        const priceColumn = document.createElement('div');
        priceColumn.className = 'col-6 col-lg-2';
        const priceLabel = document.createElement('label');
        priceLabel.className = 'form-label';
        priceLabel.textContent = 'Ціна за одиницю';
        const price = document.createElement('input');
        price.className = 'form-control';
        price.type = 'number';
        price.min = '0';
        price.step = '0.01';
        price.required = true;
        price.value = item ? item.unit_price : (products[0] ? products[0].price : '0.00');
        priceLabel.htmlFor = `line-price-${lineNumber}`;
        price.id = priceLabel.htmlFor;
        priceColumn.append(priceLabel, price);

        const removeColumn = document.createElement('div');
        removeColumn.className = 'col-12 col-lg-2 d-grid';
        const removeButton = document.createElement('button');
        removeButton.className = 'btn btn-outline-danger';
        removeButton.type = 'button';
        removeButton.textContent = 'Видалити рядок';
        removeButton.addEventListener('click', () => row.remove());
        removeColumn.append(removeButton);

        productSelect.addEventListener('change', () => {
            const selectedProduct = products.find((product) => String(product.id) === productSelect.value);
            if (selectedProduct) price.value = selectedProduct.price;
        });

        row.append(productColumn, quantityColumn, priceColumn, removeColumn);
        linesContainer.append(row);
    }

    function readLines() {
        return [...linesContainer.querySelectorAll('.row')].map((row) => ({
            product_id: row.querySelector('select').value,
            quantity: row.querySelectorAll('input')[0].value,
            unit_price: row.querySelectorAll('input')[1].value
        }));
    }

    function readScannedItems() {
        try {
            const stored = sessionStorage.getItem('warehouse-scanner-items');
            sessionStorage.removeItem('warehouse-scanner-items');
            if (!stored) return [];

            const items = JSON.parse(stored);
            if (!Array.isArray(items)) return [];
            return items.filter((item) =>
                item !== null
                && Number.isInteger(Number(item.product_id))
                && Number(item.product_id) > 0
                && typeof item.quantity === 'string'
                && /^\d{1,9}(?:\.\d{1,3})?$/.test(item.quantity)
                && Number(item.quantity) > 0
            );
        } catch (error) {
            showMessage('Не вдалося прочитати передані зі сканера товари.', 'danger');
            return [];
        }
    }

    async function openNewDocument(initialItems = []) {
        try {
            await loadLookups();
            editingId = null;
            form.reset();
            typeSelect.value = 'receipt';
            renderCounterparties('');
            linesContainer.replaceChildren();
            let addedLines = 0;
            for (const item of initialItems) {
                const product = products.find((entry) => Number(entry.id) === Number(item.product_id));
                if (!product) continue;
                addLine({
                    product_id: product.id,
                    quantity: item.quantity,
                    unit_price: product.price
                });
                addedLines++;
            }
            if (addedLines === 0) addLine();
            modalTitle.textContent = 'Створити чернетку накладної';
            modal.show();
        } catch (error) {
            showMessage(error.message, 'danger');
        }
    }

    async function editDocument(id) {
        try {
            await loadLookups();
            const data = await request(`../api/documents.php?id=${encodeURIComponent(id)}`);
            editingId = Number(data.item.id);
            form.reset();
            typeSelect.value = data.item.type;
            renderCounterparties(data.item.counterparty_id || '');
            noteInput.value = data.item.note || '';
            linesContainer.replaceChildren();
            for (const item of data.items) addLine(item);
            modalTitle.textContent = `Редагувати чернетку ${data.item.document_number}`;
            modal.show();
        } catch (error) {
            showMessage(error.message, 'danger');
        }
    }

    async function changeStatus(id, action) {
        const label = action === 'post' ? 'провести' : 'скасувати';
        if (!window.confirm(`Дійсно ${label} накладну №${id}?`)) return;
        try {
            const data = await request('../api/document_action.php', {
                method: 'POST',
                body: JSON.stringify({ document_id: id, action })
            });
            const refreshed = await loadDocuments();
            if (refreshed) {
                showMessage(`Статус накладної змінено: ${data.status === 'posted' ? 'проведено' : 'скасовано'}.`, 'success');
            }
        } catch (error) {
            showMessage(error.message, 'danger');
        }
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!form.reportValidity()) return;

        const items = readLines();
        if (items.length < 1) {
            showMessage('Додайте щонайменше один товар.', 'danger');
            return;
        }
        const productIds = items.map((item) => item.product_id);
        if (new Set(productIds).size !== productIds.length) {
            showMessage('Кожен товар має бути вказаний у накладній лише один раз.', 'danger');
            return;
        }

        const payload = {
            type: typeSelect.value,
            counterparty_id: counterpartySelect.value,
            note: noteInput.value,
            items
        };
        const method = editingId === null ? 'POST' : 'PUT';
        if (editingId !== null) payload.id = editingId;

        try {
            const data = await request('../api/documents.php', {
                method,
                body: JSON.stringify(payload)
            });
            modal.hide();
            if (await loadDocuments()) showMessage(`Чернетку ${data.id} збережено.`, 'success');
        } catch (error) {
            showMessage(error.message, 'danger');
        }
    });

    typeSelect.addEventListener('change', () => renderCounterparties());
    document.querySelector('#document-add-line').addEventListener('click', () => addLine());
    createButton.addEventListener('click', () => openNewDocument());
    loadDocuments();
    if (new URLSearchParams(window.location.search).get('new') === '1') {
        openNewDocument(readScannedItems());
    }
})();
