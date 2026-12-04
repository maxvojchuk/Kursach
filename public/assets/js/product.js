(() => {
    const container = document.querySelector('#product-details');
    if (!container) return;

    function addText(parent, tag, className, text) {
        const node = document.createElement(tag);
        node.className = className;
        node.textContent = text;
        parent.append(node);
    }

    async function loadProduct() {
        try {
            const id = encodeURIComponent(container.dataset.productId);
            const response = await fetch(`../api/public_product.php?id=${id}`, {
                headers: { Accept: 'application/json' }
            });
            const data = await response.json();
            if (!response.ok) throw new Error(data.error || 'Не вдалося завантажити товар.');

            const item = data.item;
            const card = document.createElement('article');
            card.className = 'card';
            const body = document.createElement('div');
            body.className = 'card-body p-4';
            addText(body, 'p', 'text-muted mb-2', item.category_name);
            addText(body, 'h1', 'h2', item.name);
            addText(body, 'p', 'product-sku mb-2', `Штрихкод: ${item.barcode}`);
            addText(body, 'p', 'mb-2', `Одиниця виміру: ${item.unit}`);
            addText(body, 'p', 'mb-2', `Залишок: ${Number(item.quantity)} ${item.unit}`);
            addText(body, 'p', 'fs-4 fw-semibold mb-0',
                `${Number(item.price).toLocaleString('uk-UA', { minimumFractionDigits: 2, maximumFractionDigits: 2 })} грн`);
            const addButton = document.createElement('button');
            addButton.className = 'btn btn-primary mt-3';
            addButton.type = 'button';
            addButton.textContent = 'Додати до кошика';
            addButton.disabled = Number(item.quantity) <= 0;
            addButton.addEventListener('click', async () => {
                addButton.disabled = true;
                try {
                    const cartResponse = await fetch('../api/cart.php', {
                        method: 'POST',
                        headers: {
                            Accept: 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-Token': container.dataset.csrfToken
                        },
                        body: JSON.stringify({ product_id: item.id, quantity: '1.000' })
                    });
                    const cartData = await cartResponse.json();
                    if (!cartResponse.ok) throw new Error(cartData.error || 'Не вдалося додати товар до кошика.');
                    addButton.textContent = 'Додано до кошика';
                } catch (error) {
                    addButton.textContent = error.message;
                    addButton.disabled = false;
                }
            });
            body.append(addButton);
            card.append(body);
            container.replaceChildren(card);
        } catch (error) {
            const alert = document.createElement('div');
            alert.className = 'alert alert-danger';
            alert.setAttribute('role', 'alert');
            alert.textContent = error.message;
            container.replaceChildren(alert);
        }
    }

    loadProduct();
})();
