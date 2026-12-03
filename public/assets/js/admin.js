(() => {
    const root = document.querySelector('#admin-page');
    const message = document.querySelector('#admin-message');
    const usersList = document.querySelector('#admin-users-list');
    const auditList = document.querySelector('#admin-audit-list');
    const backupsList = document.querySelector('#admin-backups-list');
    const csrfToken = root.dataset.csrfToken;
    const currentUserId = Number(root.dataset.userId);

    function showMessage(text, kind = 'success') {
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
                ...(options.method && options.method !== 'GET' ? { 'X-CSRF-Token': csrfToken } : {})
            }
        });
        const data = await response.json();
        if (!response.ok) throw new Error(data.error || 'Запит не виконано.');
        return data;
    }

    async function loadTableData(target, url) {
        const table = target.closest('.table-responsive');
        table.setAttribute('aria-busy', 'true');
        try {
            return await request(url);
        } finally {
            table.removeAttribute('aria-busy');
        }
    }

    function addCell(row, value, label, secondary = false) {
        const cell = document.createElement('td');
        cell.textContent = value === null || value === undefined || value === '' ? '—' : String(value);
        if (label) cell.dataset.label = label;
        if (secondary) cell.dataset.secondary = 'true';
        row.append(cell);
        return cell;
    }

    function showEmptyRow(target, text, columns) {
        const row = document.createElement('tr');
        const cell = document.createElement('td');
        cell.colSpan = columns;
        cell.className = 'text-center text-muted py-3';
        cell.textContent = text;
        row.append(cell);
        target.append(row);
    }

    async function loadUsers() {
        const data = await loadTableData(usersList, '../api/admin_users.php');
        usersList.replaceChildren();
        for (const user of data.users) {
            const row = document.createElement('tr');
            addCell(row, user.name, 'Користувач');
            addCell(row, user.email, 'Email', true);

            const roleCell = document.createElement('td');
            roleCell.dataset.label = 'Роль';
            const roleSelect = document.createElement('select');
            roleSelect.className = 'form-select';
            roleSelect.setAttribute('aria-label', `Роль користувача ${user.email}`);
            for (const role of data.roles) {
                const option = document.createElement('option');
                option.value = role.id;
                option.textContent = role.name;
                roleSelect.append(option);
            }
            roleSelect.value = String(user.role_id);
            roleCell.append(roleSelect);
            row.append(roleCell);

            const activeCell = document.createElement('td');
            activeCell.dataset.label = 'Стан';
            const activeLabel = document.createElement('label');
            activeLabel.className = 'form-check';
            const active = document.createElement('input');
            active.className = 'form-check-input';
            active.type = 'checkbox';
            active.checked = Number(user.is_active) === 1;
            active.setAttribute('aria-label', `Активний користувач ${user.email}`);
            activeLabel.append(active);
            activeCell.append(activeLabel);
            row.append(activeCell);

            addCell(row, user.created_at, 'Створено', true);
            const actionCell = document.createElement('td');
            actionCell.dataset.label = 'Дія';
            const save = document.createElement('button');
            save.className = 'btn btn-sm btn-primary';
            save.type = 'button';
            save.textContent = 'Зберегти';
            if (Number(user.id) === currentUserId) {
                roleSelect.disabled = true;
                active.disabled = true;
                save.disabled = true;
            } else {
                save.addEventListener('click', async () => {
                    save.disabled = true;
                    try {
                        await request('../api/admin_users.php', {
                            method: 'PUT',
                            body: JSON.stringify({
                                user_id: user.id,
                                role_id: roleSelect.value,
                                is_active: active.checked
                            })
                        });
                        if (await loadUsers()) {
                            await loadAudit();
                            showMessage(`Дані користувача ${user.email} оновлено.`);
                        }
                    } catch (error) {
                        showMessage(error.message, 'danger');
                        save.disabled = false;
                    }
                });
            }
            actionCell.append(save);
            row.append(actionCell);
            usersList.append(row);
        }
        if (data.users.length === 0) showEmptyRow(usersList, 'Користувачів немає.', 6);
        return true;
    }

    async function loadAudit() {
        const data = await loadTableData(auditList, '../api/admin_audit.php?limit=100');
        auditList.replaceChildren();
        for (const item of data.items) {
            const row = document.createElement('tr');
            addCell(row, item.created_at, 'Дата');
            addCell(row, item.user_name, 'Користувач');
            addCell(row, item.action, 'Дія');
            addCell(row, item.entity_type, 'Об’єкт');
            addCell(row, item.entity_id, 'ID', true);
            addCell(row, item.details, 'Деталі');
            addCell(row, item.ip_address, 'IP', true);
            auditList.append(row);
        }
        if (data.items.length === 0) showEmptyRow(auditList, 'Записів журналу поки немає.', 7);
        return true;
    }

    function formatBytes(value) {
        const bytes = Number(value);
        if (!Number.isFinite(bytes) || bytes < 0) return 'Недоступно';
        const units = ['Б', 'КБ', 'МБ', 'ГБ', 'ТБ'];
        let size = bytes;
        let unitIndex = 0;
        while (size >= 1024 && unitIndex < units.length - 1) {
            size /= 1024;
            unitIndex++;
        }
        return `${size.toLocaleString('uk-UA', { maximumFractionDigits: 2 })} ${units[unitIndex]}`;
    }

    async function loadServerInfo() {
        const data = await request('../api/admin_system.php');
        document.querySelector('#server-php-version').textContent = data.php_version;
        document.querySelector('#server-disk-free').textContent = formatBytes(data.disk_free_bytes);
        document.querySelector('#server-disk-total').textContent = formatBytes(data.disk_total_bytes);
    }

    async function loadBackups() {
        const data = await loadTableData(backupsList, '../api/admin_backups.php');
        backupsList.replaceChildren();
        for (const backup of data.items) {
            const row = document.createElement('tr');
            addCell(row, backup.filename, 'Файл');
            addCell(row, backup.created_at, 'Створено');
            addCell(row, formatBytes(backup.size_bytes), 'Розмір');
            const actionCell = document.createElement('td');
            actionCell.dataset.label = 'Завантажити';
            const download = document.createElement('a');
            download.className = 'btn btn-sm btn-outline-primary';
            download.href = `admin_backup_download.php?filename=${encodeURIComponent(backup.filename)}`;
            download.textContent = 'Завантажити';
            actionCell.append(download);
            row.append(actionCell);
            backupsList.append(row);
        }
        if (data.items.length === 0) showEmptyRow(backupsList, 'Резервних копій ще немає.', 4);
        return true;
    }

    document.querySelector('#audit-refresh').addEventListener('click', () => {
        loadAudit().catch((error) => showMessage(error.message, 'danger'));
    });

    document.querySelector('#backup-create').addEventListener('click', async (event) => {
        const button = event.currentTarget;
        button.disabled = true;
        button.textContent = 'Створення…';
        try {
            const data = await request('../api/admin_backups.php', {
                method: 'POST',
                body: JSON.stringify({})
            });
            await loadBackups();
            await loadAudit();
            showMessage(`Резервну копію ${data.filename} створено.`);
        } catch (error) {
            showMessage(error.message, 'danger');
        } finally {
            button.disabled = false;
            button.textContent = 'Створити дамп .sql';
        }
    });

    Promise.all([loadUsers(), loadAudit(), loadBackups(), loadServerInfo()])
        .catch((error) => showMessage(error.message, 'danger'));
})();
