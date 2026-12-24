export function initTreasuryForms() {
    document.querySelectorAll('[data-treasury-upload]').forEach((group) => {
        const inputs = Array.from(group.querySelectorAll('input[type="file"]'));
        const picker = group.querySelector('[data-treasury-files]');
        const preview = group.querySelector('[data-treasury-previews]');
        const drop = group.querySelector('[data-treasury-drop]');
        let imageUrls = [];

        function renderFiles() {
            imageUrls.forEach((url) => URL.revokeObjectURL(url));
            imageUrls = [];
            preview.replaceChildren();
            for (const file of inputs.flatMap((input) => Array.from(input.files))) {
                const item = document.createElement('li');
                if (/^image\/(jpeg|png|webp)$/.test(file.type)) {
                    const image = document.createElement('img');
                    image.alt = '';
                    image.src = URL.createObjectURL(file);
                    imageUrls.push(image.src);
                    item.append(image);
                }
                const name = document.createElement('span');
                name.textContent = file.name;
                item.append(name);
                preview.append(item);
            }
            preview.hidden = preview.childElementCount === 0;
        }

        inputs.forEach((input) => input.addEventListener('change', renderFiles));
        if (typeof DataTransfer === 'function' && matchMedia('(pointer: fine)').matches) {
            drop.hidden = false;
            drop.addEventListener('dragover', (event) => {
                event.preventDefault();
                drop.classList.add('is-over');
            });
            drop.addEventListener('dragleave', () => drop.classList.remove('is-over'));
            drop.addEventListener('drop', (event) => {
                event.preventDefault();
                drop.classList.remove('is-over');
                picker.files = event.dataTransfer.files;
                renderFiles();
            });
        }
    });

    document.querySelectorAll('[data-treasury-supplier]').forEach((group) => {
        const search = group.querySelector('[data-treasury-supplier-search]');
        const input = search.querySelector('input');
        const select = group.querySelector('select');
        const fold = (value) => value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLocaleLowerCase('pt-BR').trim();
        search.hidden = false;
        input.addEventListener('input', () => {
            const needle = fold(input.value);
            const taxId = needle.replace(/[./\s-]/g, '');
            for (const option of select.options) {
                option.hidden = Boolean(option.value) && !option.selected
                    && !fold(option.textContent).includes(needle)
                    && !(taxId && fold(option.dataset.taxId ?? '').includes(taxId));
            }
        });
    });

    document.querySelectorAll('[data-treasury-form]').forEach((form) => {
        const feedback = form.querySelector('[data-treasury-sending]');
        if (feedback) form.addEventListener('submit', () => { feedback.hidden = false; });
    });
}
