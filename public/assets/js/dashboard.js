(() => {
    const message = document.querySelector('#dashboard-message');
    const period = document.querySelector('#dashboard-period');
    const lowStockList = document.querySelector('#low-stock-list');
    const table = lowStockList.closest('.table-responsive');
    const charts = document.querySelectorAll('.dashboard-chart');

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
            cell.dataset.label = 'Товари';
            cell.colSpan = 4;
            cell.className = 'text-center text-muted py-3';
            cell.textContent = 'Активних товарів із малим залишком немає.';
            row.append(cell);
            lowStockList.append(row);
            return;
        }

        for (const item of items) {
            const row = document.createElement('tr');
            for (const [label, value] of [
                ['Товар', `${item.name} (${item.unit})`],
                ['Штрихкод', item.barcode],
                ['Залишок', formatQuantity(item.quantity)],
                ['Мінімум', formatQuantity(item.min_stock)]
            ]) {
                const cell = document.createElement('td');
                cell.dataset.label = label;
                if (label === 'Штрихкод') cell.dataset.secondary = 'true';
                cell.textContent = value;
                row.append(cell);
            }
            lowStockList.append(row);
        }
    }

    function createCharts(data) {
        if (typeof window.Chart !== 'function') {
            throw new Error('Не вдалося завантажити Chart.js. Перевірте доступ до CDN.');
        }

        const styles = getComputedStyle(document.documentElement);
        const color = (token) => styles.getPropertyValue(token).trim();
        const categoryItems = data.stock_by_category;
        new window.Chart(document.querySelector('#stock-chart'), {
            type: 'bar',
            data: {
                labels: categoryItems.map((item) => item.name),
                datasets: [{
                    label: 'Залишок',
                    data: categoryItems.map((item) => Number(item.quantity)),
                    backgroundColor: color('--info')
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: { y: { beginAtZero: true } }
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
                        borderColor: color('--success'),
                        backgroundColor: color('--success'),
                        tension: 0.2
                    },
                    {
                        label: 'Видаток',
                        data: data.movements.map((item) => Number(item.issue)),
                        borderColor: color('--danger'),
                        backgroundColor: color('--danger'),
                        tension: 0.2
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                scales: { y: { beginAtZero: true } }
            }
        });

        new window.Chart(document.querySelector('#top-products-chart'), {
            type: 'bar',
            data: {
                labels: data.top_products.map((item) => `${item.name} (${item.unit})`),
                datasets: [{
                    label: 'Видаток за 30 днів',
                    data: data.top_products.map((item) => Number(item.quantity)),
                    backgroundColor: color('--accent')
                }]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                scales: { x: { beginAtZero: true } }
            }
        });
    }

    async function loadDashboard() {
        table.setAttribute('aria-busy', 'true');
        charts.forEach((chart) => chart.setAttribute('aria-busy', 'true'));
        try {
            const response = await fetch('../api/dashboard.php', {
                headers: { Accept: 'application/json' }
            });
            const data = await response.json();
            if (!response.ok) throw new Error(data.error || 'Не вдалося завантажити дашборд.');

            period.textContent = `Період руху: ${data.period.from} — ${data.period.to}`;
            renderLowStock(data.low_stock);
            createCharts(data);
        } catch (error) {
            showMessage(error.message);
        } finally {
            table.removeAttribute('aria-busy');
            charts.forEach((chart) => chart.removeAttribute('aria-busy'));
        }
    }

    loadDashboard();
})();
