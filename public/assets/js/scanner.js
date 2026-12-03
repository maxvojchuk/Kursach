(() => {
    const root = document.querySelector('#scanner-page');
    const message = document.querySelector('#scanner-message');
    const cameraStart = document.querySelector('#camera-start');
    const cameraStop = document.querySelector('#camera-stop');
    const manualForm = document.querySelector('#barcode-form');
    const barcodeInput = document.querySelector('#barcode-input');
    const unknownPanel = document.querySelector('#unknown-product-panel');
    const newProductForm = document.querySelector('#new-product-form');
    const categorySelect = document.querySelector('#new-product-category');
    const productList = document.querySelector('#scanned-products');
    const sendButton = document.querySelector('#send-to-document');
    const csrfToken = root.dataset.csrfToken;
    const storageKey = 'warehouse-scanner-items';
    const products = [];
    let scanner = null;
    let cameraRunning = false;
    let categoriesLoaded = false;
    let isProcessing = false;

    function showMessage(text, kind = 'info') {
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
        if (!response.ok) {
            const error = new Error(data.error || 'Запит не виконано.');
            error.status = response.status;
            throw error;
        }
        return data;
    }

    function parseQuantity(value) {
        const match = String(value).trim().match(/^(\d{1,9})(?:\.(\d{1,3}))?$/);
        if (!match) return null;
        return Number(match[1]) * 1000 + Number((match[2] || '').padEnd(3, '0'));
    }

    function quantityText(quantityMilli) {
        return `${Math.floor(quantityMilli / 1000)}.${String(quantityMilli % 1000).padStart(3, '0')}`;
    }

    function renderProducts() {
        productList.replaceChildren();
        for (const product of products) {
            const row = document.createElement('tr');
            const name = document.createElement('td');
            name.dataset.label = 'Товар';
            name.textContent = `${product.name} (${product.unit})`;
            row.append(name);

            const barcode = document.createElement('td');
            barcode.dataset.label = 'Штрихкод';
            barcode.textContent = product.barcode;
            row.append(barcode);

            const quantityCell = document.createElement('td');
            quantityCell.dataset.label = 'Кількість';
            const quantity = document.createElement('input');
            quantity.className = 'form-control scanner-quantity';
            quantity.type = 'number';
            quantity.min = '0.001';
            quantity.step = '0.001';
            quantity.value = quantityText(product.quantityMilli);
            quantity.setAttribute('aria-label', `Кількість: ${product.name}`);
            quantity.addEventListener('change', () => {
                const nextQuantity = parseQuantity(quantity.value);
                if (nextQuantity === null || nextQuantity < 1) {
                    quantity.value = quantityText(product.quantityMilli);
                    showMessage('Кількість має бути більшою за нуль і містити не більше трьох знаків після крапки.', 'warning');
                    return;
                }
                product.quantityMilli = nextQuantity;
            });
            quantityCell.append(quantity);
            row.append(quantityCell);

            const actionCell = document.createElement('td');
            actionCell.dataset.label = 'Дії';
            const remove = document.createElement('button');
            remove.className = 'btn btn-sm btn-outline-danger';
            remove.type = 'button';
            remove.textContent = 'Видалити';
            remove.addEventListener('click', () => {
                products.splice(products.indexOf(product), 1);
                renderProducts();
            });
            actionCell.append(remove);
            row.append(actionCell);
            productList.append(row);
        }

        if (products.length === 0) {
            const row = document.createElement('tr');
            const empty = document.createElement('td');
            empty.colSpan = 4;
            empty.className = 'text-center text-muted py-3';
            empty.textContent = 'Ще не додано товарів.';
            row.append(empty);
            productList.append(row);
        }
        sendButton.disabled = products.length === 0;
    }

    function addProduct(product) {
        if (Number(product.is_active) !== 1) {
            showMessage('Товар знайдено, але він неактивний і не може бути доданий до накладної.', 'warning');
            return;
        }

        const existing = products.find((item) => Number(item.id) === Number(product.id));
        if (existing) {
            if (existing.quantityMilli > 999999998999) {
                showMessage('Кількість товару перевищила допустиму межу.', 'warning');
                return;
            }
            existing.quantityMilli += 1000;
        } else {
            products.push({
                id: Number(product.id),
                name: product.name,
                barcode: product.barcode,
                unit: product.unit,
                quantityMilli: 1000
            });
        }
        unknownPanel.hidden = true;
        renderProducts();
        showMessage(`Додано: ${product.name}. Повторне сканування збільшує кількість.`, 'success');
    }

    async function loadCategories() {
        if (categoriesLoaded) return;
        categorySelect.setAttribute('aria-busy', 'true');
        try {
            const data = await request('../api/categories.php');
            categorySelect.replaceChildren();
            for (const category of data.items) {
                const option = document.createElement('option');
                option.value = category.id;
                option.textContent = category.name;
                categorySelect.append(option);
            }
            categoriesLoaded = true;
        } finally {
            categorySelect.removeAttribute('aria-busy');
        }
    }

    async function showNewProductForm(barcode) {
        unknownPanel.hidden = false;
        newProductForm.reset();
        newProductForm.elements.barcode.value = barcode;
        newProductForm.elements.unit.value = 'шт.';
        newProductForm.elements.price.value = '0.00';
        newProductForm.elements.min_quantity.value = '0.000';
        try {
            await loadCategories();
            if (categorySelect.options.length === 0) {
                showMessage('Спочатку створіть групу товарів у розділі керування даними.', 'warning');
                return;
            }
            categorySelect.selectedIndex = 0;
            document.querySelector('#new-product-name').focus();
            showMessage(`Штрихкод ${barcode} не знайдено. Заповніть форму нового товару.`, 'warning');
        } catch (error) {
            showMessage(error.message, 'danger');
        }
    }

    async function lookupBarcode(rawBarcode) {
        const barcode = String(rawBarcode).trim();
        if (!/^\d{13}$/.test(barcode)) {
            showMessage('Введіть 13 цифр штрихкоду EAN-13.', 'warning');
            return;
        }

        unknownPanel.hidden = true;
        barcodeInput.value = barcode;
        isProcessing = true;
        cameraStart.disabled = true;
        try {
            const data = await request(`../api/product_by_barcode.php?barcode=${encodeURIComponent(barcode)}`);
            addProduct(data.item);
        } catch (error) {
            if (error.status === 404) {
                await showNewProductForm(barcode);
            } else {
                showMessage(error.message, 'danger');
            }
        } finally {
            isProcessing = false;
            cameraStart.disabled = false;
        }
    }

    async function stopCamera() {
        if (!cameraRunning || !scanner) return;
        try {
            await scanner.stop();
            scanner.clear();
        } finally {
            cameraRunning = false;
            cameraStart.disabled = false;
            cameraStop.disabled = true;
        }
    }

    async function startCamera() {
        if (isProcessing || cameraRunning) return;
        const isLocalhost = ['localhost', '127.0.0.1', '::1'].includes(window.location.hostname);
        if (!window.isSecureContext && !isLocalhost) {
            showMessage('Камера доступна лише через HTTPS або localhost. Скористайтеся ручним введенням.', 'warning');
            return;
        }
        if (typeof window.Html5Qrcode === 'undefined' || !window.Html5QrcodeSupportedFormats) {
            showMessage('Не вдалося завантажити html5-qrcode. Перевірте доступ до CDN або введіть код вручну.', 'danger');
            return;
        }

        cameraStart.disabled = true;
        try {
            scanner = new window.Html5Qrcode('barcode-reader', {
                formatsToSupport: [window.Html5QrcodeSupportedFormats.EAN_13],
                verbose: false
            });
            await scanner.start(
                { facingMode: 'environment' },
                { fps: 10, qrbox: { width: 280, height: 140 } },
                async (decodedText) => {
                    if (isProcessing) return;
                    await stopCamera();
                    await lookupBarcode(decodedText);
                },
                () => {}
            );
            cameraRunning = true;
            cameraStart.disabled = true;
            cameraStop.disabled = false;
            showMessage('Камеру ввімкнено. Наведіть її на штрихкод EAN-13.', 'info');
        } catch (error) {
            cameraRunning = false;
            cameraStart.disabled = false;
            cameraStop.disabled = true;
            showMessage(`Не вдалося запустити камеру: ${error.message || error}. Перевірте дозвіл браузера або введіть код вручну.`, 'danger');
        }
    }

    cameraStart.addEventListener('click', startCamera);
    cameraStop.addEventListener('click', () => {
        stopCamera().catch((error) => showMessage(error.message, 'danger'));
    });

    manualForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!manualForm.reportValidity()) return;
        try {
            await stopCamera();
        } catch (error) {
            showMessage(`Не вдалося зупинити камеру: ${error.message || error}.`, 'danger');
            return;
        }
        await lookupBarcode(barcodeInput.value);
    });

    newProductForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (!newProductForm.reportValidity()) return;
        const payload = Object.fromEntries(new FormData(newProductForm));
        try {
            const data = await request('../api/products.php', {
                method: 'POST',
                body: JSON.stringify(payload)
            });
            unknownPanel.hidden = true;
            addProduct({ ...data.item, is_active: 1 });
        } catch (error) {
            showMessage(error.message, 'danger');
        }
    });

    sendButton.addEventListener('click', async () => {
        if (products.length === 0) return;
        try {
            sessionStorage.setItem(storageKey, JSON.stringify(products.map((product) => ({
                product_id: product.id,
                quantity: quantityText(product.quantityMilli)
            }))));
            window.location.href = 'documents.php?new=1';
        } catch (error) {
            showMessage('Не вдалося передати товари. Перевірте налаштування сховища браузера.', 'danger');
        }
    });

    renderProducts();
})();
