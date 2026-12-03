(() => {
    const list = document.querySelector('#barcode-list');
    const message = document.querySelector('#barcodes-message');
    const printButton = document.querySelector('#print-barcodes');

    const leftA = ['0001101', '0011001', '0010011', '0111101', '0100011', '0110001', '0101111', '0111011', '0110111', '0001011'];
    const leftB = ['0100111', '0110011', '0011011', '0100001', '0011101', '0111001', '0000101', '0010001', '0001001', '0010111'];
    const right = ['1110010', '1100110', '1101100', '1000010', '1011100', '1001110', '1010000', '1000100', '1001000', '1110100'];
    const parity = ['AAAAAA', 'AABABB', 'AABBAB', 'AABBBA', 'ABAABB', 'ABBAAB', 'ABBBAA', 'ABABAB', 'ABABBA', 'ABBABA'];

    function ean13Bits(value) {
        if (!/^\d{13}$/.test(value)) return null;
        const checksum = Array.from(value.slice(0, 12))
            .reduce((sum, digit, index) => sum + Number(digit) * (index % 2 === 0 ? 1 : 3), 0);
        if ((10 - (checksum % 10)) % 10 !== Number(value[12])) return null;

        const firstDigit = Number(value[0]);
        let bits = '101';
        for (let index = 1; index <= 6; index++) {
            const digit = Number(value[index]);
            bits += parity[firstDigit][index - 1] === 'A' ? leftA[digit] : leftB[digit];
        }
        bits += '01010';
        for (let index = 7; index <= 12; index++) {
            bits += right[Number(value[index])];
        }
        return `${bits}101`;
    }

    function renderBarcode(value) {
        const bits = ean13Bits(value);
        if (!bits) return null;

        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('viewBox', '0 0 113 68');
        svg.setAttribute('role', 'img');
        svg.setAttribute('aria-label', `Штрихкод ${value}`);
        svg.classList.add('barcode-graphic');

        for (let index = 0; index < bits.length; index++) {
            if (bits[index] !== '1') continue;
            const bar = document.createElementNS('http://www.w3.org/2000/svg', 'rect');
            const guard = index < 3 || (index >= 45 && index < 50) || index >= 92;
            bar.setAttribute('x', String(index + 11));
            bar.setAttribute('y', '3');
            bar.setAttribute('width', '1');
            bar.setAttribute('height', guard ? '53' : '45');
            bar.setAttribute('fill', 'currentColor');
            svg.append(bar);
        }
        return svg;
    }

    function showError(text) {
        message.textContent = text;
        message.className = 'alert alert-danger';
        message.classList.remove('d-none');
    }

    async function loadBarcodes() {
        list.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch('../api/products.php', {
                headers: { Accept: 'application/json' }
            });
            const data = await response.json();
            if (!response.ok) throw new Error(data.error || 'Не вдалося завантажити товари.');

            list.replaceChildren();
            let invalidCount = 0;
            for (const product of data.items) {
                const label = document.createElement('article');
                label.className = 'barcode-label';
                const name = document.createElement('h2');
                name.className = 'barcode-name';
                name.textContent = product.name;
                label.append(name);
                const graphic = renderBarcode(product.barcode);
                if (!graphic) {
                    invalidCount++;
                    continue;
                }
                label.append(graphic);
                const number = document.createElement('p');
                number.className = 'barcode-number';
                number.textContent = product.barcode;
                label.append(number);
                list.append(label);
            }
            if (list.childElementCount === 0) {
                showError('Немає товарів із коректними штрихкодами EAN-13 для друку.');
            } else if (invalidCount > 0) {
                showError(`Пропущено товарів із некоректним EAN-13: ${invalidCount}.`);
            }
        } catch (error) {
            showError(error.message);
        } finally {
            list.removeAttribute('aria-busy');
        }
    }

    printButton.addEventListener('click', () => window.print());
    loadBarcodes();
})();
