(() => {
    const root = document.querySelector('#cart-page');
    const tbody = document.querySelector('#cart-items');
    const table = tbody.closest('.table-responsive');
    const total = document.querySelector('#cart-total');
    const message = document.querySelector('#cart-message');
    const form = document.querySelector('#checkout-form');
    const submitButton = document.querySelector('#checkout-submit');
    const guestFields = document.querySelector('#guest-customer-fields');
    const role = root.dataset.role;
    const csrfToken = root.dataset.csrfToken;
    let cartItems = [];

    if (role === 'customer') {
        guestFields.classList.add('d-none');
        document.querySelector('#customer-name').required = false;
        document.querySelector('#customer-email').required = false;
    } else if (role !== 'guest') {
        const notice = document.createElement('p');
        notice.className = 'text-muted';
        notice.textContent = 'Оформити замовлення можуть гість або замовник.';
        form.before(notice);
        submitButton.disabled = true;
    }

    function showMessage(text, kind) {
        message.textContent = text;
        message.className = `alert alert-${kind}`;
        message.classList.remove('d-none');
    }

    function money(value) {
        return `${Number(value).toLocaleString('uk-UA', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} грн`;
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

    function render() {
        tbody.replaceChildren();
        let totalValue = 0;
        for (const item of cartItems) {
            const row = document.createElement('tr');
            const nameCell = document.createElement('td');
            nameCell.dataset.label = 'Товар';
            const name = document.createElement('div');
            name.className = 'fw-semibold';
            name.textContent = item.name;
            nameCell.append(name);
            if (item.barcode) {
                const barcode = document.createElement('small');
                barcode.className = 'text-muted';
                barcode.textContent = item.barcode;
                nameCell.append(barcode);
            }
            row.append(nameCell);

            const price = Number(item.price);
            const quantity = Number(item.quantity);
            const available = Number(item.available_quantity);
            const lineTotal = price * quantity;
            totalValue += lineTotal;
            const priceCell = document.createElement('td');
            priceCell.dataset.label = 'Ціна';
            priceCell.textContent = money(price);
            row.append(priceCell);

            const stockCell = document.createElement('td');
            stockCell.dataset.label = 'Залишок';
            stockCell.className = item.available ? 'text-success' : 'text-danger';
            stockCell.textContent = `${available} ${item.unit}`;
            row.append(stockCell);

            const quantityCell = document.createElement('td');
            quantityCell.dataset.label = 'Кількість';
            const quantityInput = document.createElement('input');
            quantityInput.className = 'form-control cart-quantity';
            quantityInput.type = 'number';
            quantityInput.min = '0.001';
            quantityInput.step = '0.001';
            quantityInput.value = item.quantity;
            quantityInput.setAttribute('aria-label', `Кількість: ${item.name}`);
            if (available > 0) quantityInput.max = item.available_quantity;
            quantityInput.addEventListener('change', () => updateQuantity(item.product_id, quantityInput));
            quantityCell.append(quantityInput);
            row.append(quantityCell);

            const totalCell = document.createElement('td');
            totalCell.dataset.label = 'Сума';
            totalCell.textContent = money(lineTotal);
            row.append(totalCell);

            const actionCell = document.createElement('td');
            actionCell.dataset.label = 'Дії';
            const remove = document.createElement('button');
            remove.className = 'btn btn-sm btn-outline-danger';
            remove.type = 'button';
            remove.textContent = 'Видалити';
            remove.addEventListener('click', () => removeItem(item.product_id));
            actionCell.append(remove);
            row.append(actionCell);
            tbody.append(row);
        }

        if (cartItems.length === 0) {
            const row = document.createElement('tr');
            const cell = document.createElement('td');
            cell.colSpan = 6;
            cell.className = 'text-center text-muted py-4';
            cell.textContent = 'Кошик порожній. Додайте товари з каталогу.';
            row.append(cell);
            tbody.append(row);
        }

        total.textContent = money(totalValue);
        const allAvailable = cartItems.length > 0 && cartItems.every((item) => item.available);
        submitButton.disabled = cartItems.length === 0 || !allAvailable || !['guest', 'customer'].includes(role);
        if (cartItems.some((item) => !item.available)) {
            showMessage('Перевірте кількість: деяких товарів зараз недостатньо або вони недоступні.', 'warning');
        } else if (message.classList.contains('alert-warning')) {
            message.classList.add('d-none');
        }
    }

    async function loadCart() {
        table.setAttribute('aria-busy', 'true');
        try {
            const data = await request('../api/cart.php');
            cartItems = data.items;
            render();
        } catch (error) {
            showMessage(error.message, 'danger');
        } finally {
            table.removeAttribute('aria-busy');
        }
    }

    async function updateQuantity(productId, input) {
        try {
            await request('../api/cart.php', {
                method: 'PUT',
                body: JSON.stringify({ product_id: productId, quantity: input.value })
            });
            showMessage('Кількість оновлено.', 'success');
            await loadCart();
        } catch (error) {
            showMessage(error.message, 'danger');
            await loadCart();
        }
    }

    async function removeItem(productId) {
        try {
            await request('../api/cart.php', {
                method: 'DELETE',
                body: JSON.stringify({ product_id: productId })
            });
            await loadCart();
        } catch (error) {
            showMessage(error.message, 'danger');
        }
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!form.reportValidity() || cartItems.length === 0) return;
        submitButton.disabled = true;

        const payload = {
            customer_phone: document.querySelector('#customer-phone').value,
            note: document.querySelector('#order-note').value
        };
        if (role !== 'customer') {
            payload.customer_name = document.querySelector('#customer-name').value;
            payload.customer_email = document.querySelector('#customer-email').value;
        }

        try {
            const data = await request('../api/orders.php', {
                method: 'POST',
                body: JSON.stringify(payload)
            });
            cartItems = [];
            render();
            showMessage(`Замовлення ${data.order_number} оформлено. Статус: нове.`, 'success');
        } catch (error) {
            showMessage(error.message, 'danger');
            submitButton.disabled = false;
        }
    });

    loadCart();
})();
