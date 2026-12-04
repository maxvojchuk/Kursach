(() => {
    const message = document.querySelector('#dashboard-message');
    const period = document.querySelector('#dashboard-period');
    const lowStockList = document.querySelector('#low-stock-list');

    function showMessage(text) {
        message.textContent = text;
        message.className = 'alert alert-danger';
        message.classList.remove('d-none');
    }

    function formatQuantity(value) {
        return Number(value).toLocaleString('uk-UA', {
            minimumFractionDigits: 0,
            maximumFractionDigits: 3
        });
    }

    function renderLowStock(items) {
        lowStockList.replaceChildren();
        if (items.length === 0) {
            const row = document.createElement('tr');
            const cell = document.createElement('td');
            cell.colSpan = 4;
            cell.className = 'text-center text-muted py-3';
            cell.textContent = 'Активних товарів із малим залишком немає.';
            row.append(cell);
            lowStockList.append(row);
            return;
        }

        for (const item of items) {
            const row = document.createElement('tr');
            for (const [value, label] of [
                [`${item.name} (${item.unit})`, 'Товар'],
                [item.barcode, 'Штрихкод'],
                [formatQuantity(item.quantity), 'Залишок'],
                [formatQuantity(item.min_stock), 'Мінімальний залишок']
            ]) {
                const cell = document.createElement('td');
                cell.textContent = value;
                cell.dataset.label = label;
                row.append(cell);
            }
            lowStockList.append(row);
        }
    }

    function createCharts(data) {
        if (typeof window.Chart !== 'function') {
            throw new Error('Не вдалося завантажити Chart.js. Перевірте доступ до CDN.');
        }

        const categoryItems = data.stock_by_category;
        new window.Chart(document.querySelector('#stock-chart'), {
            type: 'bar',
            data: {
                labels: categoryItems.map((item) => item.name),
                datasets: [{
                    label: 'Залишок',
                    data: categoryItems.map((item) => Number(item.quantity)),
                    backgroundColor: '#C2410C',
                    borderColor: '#9A3412'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: { y: { beginAtZero: true, grid: { color: '#D3D8DC' }, ticks: { color: '#454C54' } } }
            }
        });

        new window.Chart(document.querySelector('#movement-chart'), {
            type: 'line',
            data: {
                labels: data.movements.map((item) => item.date),
                datasets: [
                    {
                        label: 'Прихід',
                        data: data.movements.map((item) => Number(item.receipt)),
                        borderColor: '#2F6F4F',
                        backgroundColor: '#2F6F4F',
                        tension: 0.2
                    },
                    {
                        label: 'Видаток',
                        data: data.movements.map((item) => Number(item.issue)),
                        borderColor: '#A32A2A',
                        backgroundColor: '#A32A2A',
                        tension: 0.2
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: { y: { beginAtZero: true, grid: { color: '#D3D8DC' }, ticks: { color: '#454C54' } } }
            }
        });

        new window.Chart(document.querySelector('#top-products-chart'), {
            type: 'bar',
            data: {
                labels: data.top_products.map((item) => `${item.name} (${item.unit})`),
                datasets: [{
                    label: 'Видаток за 30 днів',
                    data: data.top_products.map((item) => Number(item.quantity)),
                    backgroundColor: '#6B747D',
                    borderColor: '#454C54'
                }]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                scales: { x: { beginAtZero: true, grid: { color: '#D3D8DC' }, ticks: { color: '#454C54' } } }
            }
        });
    }

    async function loadDashboard() {
        try {
            const response = await fetch('../api/dashboard.php', {
                headers: { Accept: 'application/json' }
            });
            const data = await response.json();
            if (!response.ok) throw new Error(data.error || 'Не вдалося завантажити дашборд.');

            period.textContent = `Період руху: ${data.period.from} — ${data.period.to}`;
            const stockTotal = data.stock_by_category.reduce(
                (total, item) => total + Number(item.quantity),
                0
            );
            const movementTotals = data.movements.reduce((totals, item) => ({
                receipt: totals.receipt + Number(item.receipt),
                issue: totals.issue + Number(item.issue)
            }), { receipt: 0, issue: 0 });
            document.querySelector('#dashboard-stock-total').textContent = formatQuantity(stockTotal);
            document.querySelector('#dashboard-receipt-total').textContent = formatQuantity(movementTotals.receipt);
            document.querySelector('#dashboard-issue-total').textContent = formatQuantity(movementTotals.issue);
            document.querySelector('#dashboard-low-stock-total').textContent = formatQuantity(data.low_stock.length);
            renderLowStock(data.low_stock);
            createCharts(data);
        } catch (error) {
            showMessage(error.message);
        }
    }

    loadDashboard();
})();
