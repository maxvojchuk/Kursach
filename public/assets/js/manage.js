(() => {
    const root = document.querySelector('#management');
    const entitySelect = document.querySelector('#management-entity');
    const addButton = document.querySelector('#management-add');
    const head = document.querySelector('#management-head');
    const body = document.querySelector('#management-body');
    const table = body.closest('.table-responsive');
    const message = document.querySelector('#management-message');
    const form = document.querySelector('#management-form');
    const fieldsContainer = document.querySelector('#management-fields');
    const modalTitle = document.querySelector('#management-modal-title');
    const modal = bootstrap.Modal.getOrCreateInstance(document.querySelector('#management-modal'));
    const csrfToken = root.dataset.csrfToken;
    let rows = [];
    let categories = [];
    let editingId = null;

    const definitions = {
        products: {
            endpoint: '../api/products.php',
            title: 'Товари',
            columns: [
                ['name', 'Назва'],
                ['barcode', 'Штрихкод'],
                ['category_name', 'Група'],
                ['price', 'Ціна'],
                ['quantity', 'Залишок']
            ],
            fields: [
                { key: 'name', label: 'Назва', required: true, maxLength: 190 },
                { key: 'barcode', label: 'Штрихкод EAN-13', required: true, maxLength: 13, pattern: '[0-9]{13}' },
                { key: 'category_id', label: 'Група', kind: 'category', required: true },
                { key: 'unit', label: 'Одиниця виміру', required: true, maxLength: 32, defaultValue: 'шт.' },
                { key: 'price', label: 'Ціна, грн', type: 'number', required: true, min: '0', step: '0.01' },
                { key: 'min_quantity', label: 'Мінімальний залишок', type: 'number', required: true, min: '0', step: '0.001', defaultValue: '0' }
            ]
        },
        categories: {
            endpoint: '../api/categories.php',
            title: 'Групи товарів',
            columns: [['name', 'Назва'], ['description', 'Опис']],
            fields: [
                { key: 'name', label: 'Назва групи', required: true, maxLength: 120 },
                { key: 'description', label: 'Опис', maxLength: 255 }
            ]
        },
        counterparties: {
            endpoint: '../api/counterparties.php',
            title: 'Контрагенти',
            columns: [['name', 'Назва'], ['type_label', 'Тип'], ['tax_number', 'Податковий номер'], ['email', 'Електронна пошта'], ['phone', 'Телефон']],
            fields: [
                {
                    key: 'type',
                    label: 'Тип контрагента',
                    kind: 'select',
                    required: true,
                    options: [
                        ['supplier', 'Постачальник'],
                        ['customer', 'Замовник'],
                        ['both', 'Постачальник і замовник']
                    ]
                },
                { key: 'name', label: 'Назва', required: true, maxLength: 190 },
                { key: 'tax_number', label: 'Податковий номер', maxLength: 32 },
                { key: 'email', label: 'Електронна пошта', type: 'email', maxLength: 190 },
                { key: 'phone', label: 'Телефон', maxLength: 32 },
                { key: 'address', label: 'Адреса', maxLength: 255 }
            ]
        }
    };

    function showMessage(text, kind) {
        message.textContent = text;
        message.className = `alert alert-${kind}`;
        message.classList.remove('d-none');
    }

    async function request(url, options = {}) {
        const response = await fetch(url, {
            ...options,
            headers: {
                Accept: 'application/json',
                ...(options.body ? { 'Content-Type': 'application/json' } : {}),
                ...(options.method && options.method !== 'GET' ? { 'X-CSRF-Token': csrfToken } : {}),
                ...options.headers
            }
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || 'Запит не виконано.');
        return data;
    }

    function displayValue(entity, row, key) {
        if (key === 'type_label') {
            return { supplier: 'Постачальник', customer: 'Замовник', both: 'Постачальник і замовник' }[row.type] || '';
        }
        if (key === 'price') {
            return `${Number(row.price).toLocaleString('uk-UA', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} грн`;
        }
        if (key === 'quantity') return `${Number(row.quantity)} ${row.unit}`;
        return row[key] === null || row[key] === undefined ? '' : String(row[key]);
    }

    function renderTable() {
        const definition = definitions[entitySelect.value];
        const headerRow = document.createElement('tr');
        for (const [key, label] of definition.columns) {
            const cell = document.createElement('th');
            cell.scope = 'col';
            cell.dataset.label = label;
            if (['barcode', 'tax_number', 'email', 'phone'].includes(key)) {
                cell.dataset.secondary = 'true';
            }
            cell.textContent = label;
            headerRow.append(cell);
        }
        const actionHeading = document.createElement('th');
        actionHeading.scope = 'col';
        actionHeading.dataset.label = 'Дії';
        actionHeading.textContent = 'Дії';
        headerRow.append(actionHeading);
        head.replaceChildren(headerRow);
        body.replaceChildren();

        if (rows.length === 0) {
            const row = document.createElement('tr');
            const cell = document.createElement('td');
            cell.colSpan = definition.columns.length + 1;
            cell.className = 'text-muted text-center py-4';
            cell.textContent = 'Записів поки немає.';
            row.append(cell);
            body.append(row);
            return;
        }

        for (const record of rows) {
            const row = document.createElement('tr');
            for (const [key, label] of definition.columns) {
                const cell = document.createElement('td');
                cell.dataset.label = label;
                if (['barcode', 'tax_number', 'email', 'phone'].includes(key)) {
                    cell.dataset.secondary = 'true';
                }
                cell.textContent = displayValue(entitySelect.value, record, key);
                row.append(cell);
            }

            const actions = document.createElement('td');
            actions.dataset.label = 'Дії';
            actions.className = 'text-nowrap';
            const editButton = document.createElement('button');
            editButton.type = 'button';
            editButton.className = 'btn btn-sm btn-outline-primary me-2';
            editButton.textContent = 'Змінити';
            editButton.addEventListener('click', () => openEditor(record));
            const deleteButton = document.createElement('button');
            deleteButton.type = 'button';
            deleteButton.className = 'btn btn-sm btn-outline-danger';
            deleteButton.textContent = 'Видалити';
            deleteButton.addEventListener('click', () => deleteRecord(record));
            actions.append(editButton, deleteButton);
            row.append(actions);
            body.append(row);
        }
    }

    async function loadRows() {
        const definition = definitions[entitySelect.value];
        showMessage(`Завантаження: ${definition.title.toLowerCase()}…`, 'info');
        table.setAttribute('aria-busy', 'true');
        entitySelect.setAttribute('aria-busy', 'true');
        try {
            const data = await request(definition.endpoint);
            rows = data.items;
            renderTable();
            message.classList.add('d-none');
        } catch (error) {
            rows = [];
            renderTable();
            showMessage(error.message, 'danger');
        } finally {
            table.removeAttribute('aria-busy');
            entitySelect.removeAttribute('aria-busy');
        }
    }

    async function loadCategories() {
        if (categories.length === 0) {
            const data = await request('../api/categories.php');
            categories = data.items;
        }
    }

    function appendSelect(field, value) {
        const select = document.createElement('select');
        select.className = 'form-select';
        select.name = field.key;
        select.required = Boolean(field.required);
        const options = field.kind === 'category'
            ? categories.map((item) => [String(item.id), item.name])
            : field.options;
        for (const [optionValue, label] of options) {
            const option = document.createElement('option');
            option.value = optionValue;
            option.textContent = label;
            select.append(option);
        }
        if (value !== undefined && value !== null) select.value = String(value);
        return select;
    }

    async function openEditor(record = null) {
        const definition = definitions[entitySelect.value];
        editingId = record ? record.id : null;
        modalTitle.textContent = record ? `Змінити: ${definition.title.toLowerCase()}` : `Додати: ${definition.title.toLowerCase()}`;
        fieldsContainer.replaceChildren();
        if (entitySelect.value === 'products') {
            try {
                await loadCategories();
            } catch (error) {
                showMessage(error.message, 'danger');
                return;
            }
        }

        for (const field of definition.fields) {
            const wrapper = document.createElement('div');
            wrapper.className = 'mb-3';
            const label = document.createElement('label');
            label.className = 'form-label';
            label.htmlFor = `field-${field.key}`;
            label.textContent = field.label;
            let input;
            if (field.kind === 'category' || field.kind === 'select') {
                input = appendSelect(field, record ? record[field.key] : field.defaultValue);
            } else {
                input = document.createElement('input');
                input.className = 'form-control';
                input.type = field.type || 'text';
                input.name = field.key;
                input.value = record && record[field.key] !== null ? record[field.key] : (field.defaultValue || '');
                input.required = Boolean(field.required);
                if (field.maxLength) input.maxLength = field.maxLength;
                if (field.pattern) input.pattern = field.pattern;
                if (field.min !== undefined) input.min = field.min;
                if (field.step !== undefined) input.step = field.step;
            }
            input.id = `field-${field.key}`;
            wrapper.append(label, input);
            fieldsContainer.append(wrapper);
        }
        modal.show();
    }

    function isValidEan13(value) {
        if (!/^\d{13}$/.test(value)) return false;
        const sum = Array.from(value.slice(0, 12), (digit, index) =>
            Number(digit) * (index % 2 === 0 ? 1 : 3)
        ).reduce((total, digit) => total + digit, 0);
        return (10 - (sum % 10)) % 10 === Number(value[12]);
    }

    async function deleteRecord(record) {
        const definition = definitions[entitySelect.value];
        if (!window.confirm(`Видалити запис «${record.name}»?`)) return;
        try {
            await request(definition.endpoint, {
                method: 'DELETE',
                body: JSON.stringify({ id: record.id })
            });
            if (entitySelect.value === 'categories') categories = [];
            await loadRows();
            if (!message.classList.contains('alert-danger')) showMessage('Запис видалено.', 'success');
        } catch (error) {
            showMessage(error.message, 'danger');
        }
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!form.reportValidity()) return;

        const definition = definitions[entitySelect.value];
        const payload = Object.fromEntries(new FormData(form).entries());
        if (entitySelect.value === 'products' && !isValidEan13(payload.barcode)) {
            showMessage('Перевірте контрольну цифру штрихкоду EAN-13.', 'danger');
            return;
        }
        const method = editingId === null ? 'POST' : 'PUT';
        if (editingId !== null) payload.id = editingId;

        try {
            await request(definition.endpoint, { method, body: JSON.stringify(payload) });
            modal.hide();
            if (entitySelect.value === 'categories') categories = [];
            await loadRows();
            if (!message.classList.contains('alert-danger')) showMessage('Зміни збережено.', 'success');
        } catch (error) {
            showMessage(error.message, 'danger');
        }
    });

    entitySelect.addEventListener('change', loadRows);
    addButton.addEventListener('click', () => openEditor());
    loadRows();
})();
