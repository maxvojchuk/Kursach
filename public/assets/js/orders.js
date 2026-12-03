(() => {
    const root = document.querySelector('#orders-page');
    const tbody = document.querySelector('#orders-list');
    const table = tbody.closest('.table-responsive');
    const message = document.querySelector('#orders-message');
    const role = root.dataset.role;
    const csrfToken = root.dataset.csrfToken;
    const isWorker = ['worker', 'admin'].includes(role);

    function showMessage(text, kind) {
        message.textContent = text;
        message.className = `alert alert-${kind}`;
        message.classList.remove('d-none');
    }

    function cell(row, text, label) {
        const node = document.createElement('td');
        node.textContent = text || '—';
        if (label) node.dataset.label = label;
        row.append(node);
        return node;
    }

    function money(value) {
        return `${Number(value).toLocaleString('uk-UA', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} грн`;
    }

    function statusInfo(status) {
        return {
            new: 'Нове',
            accepted: 'Прийняте',
            shipped: 'Відвантажене',
            cancelled: 'Скасоване'
        }[status] || status;
    }

    async function request(url, options = {}) {
        const response = await fetch(url, {
            ...options,
            headers: {
                Accept: 'application/json',
                ...(options.body ? { 'Content-Type': 'application/json' } : {}),
                ...(options.method && options.method !== 'GET' ? { 'X-CSRF-Token': csrfToken } : {})
            }
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || 'Запит не виконано.');
        return data;
    }

    function actionButton(label, kind, handler) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = `btn btn-sm btn-${kind} me-1 mb-1`;
        button.textContent = label;
        button.addEventListener('click', handler);
        return button;
    }

    async function showDetails(orderId, row, button) {
        const existing = row.nextElementSibling;
        if (existing && existing.dataset.detailsFor === String(orderId)) {
            existing.remove();
            button.textContent = 'Деталі';
            return;
        }

        try {
            const data = await request(`../api/orders.php?id=${encodeURIComponent(orderId)}`);
            const detailsRow = document.createElement('tr');
            detailsRow.dataset.detailsFor = String(orderId);
            const cell = document.createElement('td');
            cell.dataset.label = 'Деталі замовлення';
            cell.colSpan = 8;
            const list = document.createElement('ul');
            list.className = 'mb-0';
            for (const item of data.items) {
                const line = document.createElement('li');
                line.textContent = `${item.product_name} — ${item.quantity} ${item.unit} × ${money(item.unit_price)}`;
                list.append(line);
            }
            const contact = document.createElement('p');
            contact.className = 'mt-2 mb-0';
            contact.textContent = `Контакт: ${data.item.customer_email}${data.item.customer_phone ? `, ${data.item.customer_phone}` : ''}`;
            cell.append(contact);
            if (data.item.note) {
                const note = document.createElement('p');
                note.className = 'mt-2 mb-0 text-muted';
                note.textContent = `Примітка: ${data.item.note}`;
                cell.append(note);
            }
            cell.prepend(list);
            detailsRow.append(cell);
            row.after(detailsRow);
            button.textContent = 'Сховати';
        } catch (error) {
            showMessage(error.message, 'danger');
        }
    }

    async function processOrder(order, action) {
        const labels = { accept: 'прийняти', ship: 'відвантажити', cancel: 'скасувати' };
        if (!window.confirm(`Дійсно ${labels[action]} замовлення ${order.order_number}?`)) return;
        try {
            await request('../api/order_action.php', {
                method: 'POST',
                body: JSON.stringify({ order_id: order.id, action })
            });
            if (await loadOrders()) showMessage('Статус замовлення оновлено.', 'success');
        } catch (error) {
            showMessage(error.message, 'danger');
        }
    }

    async function loadOrders() {
        table.setAttribute('aria-busy', 'true');
        try {
            const data = await request('../api/orders.php');
            tbody.replaceChildren();
            if (data.items.length === 0) {
                const row = document.createElement('tr');
                const empty = cell(row, 'Замовлень поки немає.');
                empty.colSpan = 8;
                empty.className = 'text-center text-muted py-4';
                tbody.append(row);
                return true;
            }

            for (const order of data.items) {
                const row = document.createElement('tr');
                cell(row, order.order_number, 'Номер');
                cell(row, order.created_at, 'Дата');
                cell(row, order.customer_name, 'Замовник');
                const status = statusInfo(order.status);
                const statusCell = document.createElement('td');
                statusCell.dataset.label = 'Статус';
                const badge = document.createElement('span');
                badge.className = `badge status-badge status-${order.status}`;
                badge.textContent = status;
                statusCell.append(badge);
                row.append(statusCell);
                cell(row, String(order.item_count), 'Позицій');
                cell(row, money(order.total), 'Сума');
                const shipmentCell = cell(
                    row,
                    order.shipment_document_id ? `#${order.shipment_document_id}` : '—',
                    'Видаткова накладна'
                );
                shipmentCell.dataset.secondary = 'true';

                const actions = document.createElement('td');
                actions.dataset.label = 'Дії';
                actions.className = 'text-nowrap';
                const detailsButton = actionButton('Деталі', 'outline-secondary', () =>
                    showDetails(order.id, row, detailsButton)
                );
                actions.append(detailsButton);
                if (isWorker && order.status === 'new') {
                    actions.append(actionButton('Прийняти', 'outline-primary', () => processOrder(order, 'accept')));
                    actions.append(actionButton('Скасувати', 'outline-danger', () => processOrder(order, 'cancel')));
                } else if (isWorker && order.status === 'accepted') {
                    actions.append(actionButton('Відвантажити', 'success', () => processOrder(order, 'ship')));
                    actions.append(actionButton('Скасувати', 'outline-danger', () => processOrder(order, 'cancel')));
                }
                row.append(actions);
                tbody.append(row);
            }
            return true;
        } catch (error) {
            showMessage(error.message, 'danger');
            return false;
        } finally {
            table.removeAttribute('aria-busy');
        }
    }

    loadOrders();
})();
