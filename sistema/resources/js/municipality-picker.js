const suggestionLimit = 10;

function normalize(value) {
    return value.normalize('NFD')
        .replace(/\p{M}/gu, '')
        .toLowerCase()
        .replace(/['’]/g, '')
        .replace(/[^a-z0-9]+/g, ' ')
        .trim();
}

export function createMunicipalitySearch(municipalities) {
    const entries = municipalities.map((municipality) => {
        const [name, uf] = municipality.label.split(' · ');
        return { municipality, name: normalize(name), uf: uf.toLowerCase() };
    });

    return (value) => {
        const query = normalize(value);
        if (query.length < 2) return [];

        const terms = query.split(' ');
        const suffix = terms.at(-1);
        const withUf = terms.length > 1 && suffix.length === 2;
        const nameTerms = withUf ? terms.slice(0, -1) : terms;
        return entries
            .filter(({ name, uf }) => {
                if (name.includes(query) || uf === query) return true;
                return (!withUf || uf === suffix) && nameTerms.every((term) => name.includes(term));
            })
            .sort((a, b) => Number(b.name.startsWith(query)) - Number(a.name.startsWith(query)))
            .slice(0, suggestionLimit)
            .map(({ municipality }) => municipality);
    };
}

export function initMunicipalityPicker(form) {
    const select = form.elements.namedItem('ibge_code');
    const input = form.elements.namedItem('municipality_query');
    const list = form.querySelector('[role="listbox"]');
    const status = form.querySelector('[role="status"]');
    const submit = form.querySelector('button[type="submit"]');
    const search = createMunicipalitySearch([...select.options].slice(1).map(({ value, label }) => ({
        code: value,
        label,
    })));
    let active = null;

    function setActive(option) {
        active?.setAttribute('aria-selected', 'false');
        active = option;
        if (active) {
            active.setAttribute('aria-selected', 'true');
            input.setAttribute('aria-activedescendant', active.id);
            active.scrollIntoView({ block: 'nearest' });
        } else {
            input.removeAttribute('aria-activedescendant');
        }
    }

    function close() {
        setActive(null);
        list.hidden = true;
        input.setAttribute('aria-expanded', 'false');
        status.textContent = '';
    }

    function show() {
        close();
        if (select.value || normalize(input.value).length < 2) return;

        const options = search(input.value).map(({ code, label }) => {
            const option = document.createElement('li');
            option.id = `municipality-option-${code}`;
            option.dataset.code = code;
            option.textContent = label;
            option.setAttribute('role', 'option');
            option.setAttribute('aria-selected', 'false');
            return option;
        });
        list.replaceChildren(...options);
        list.hidden = options.length === 0;
        input.setAttribute('aria-expanded', String(!list.hidden));
        status.textContent = list.hidden ? 'Nenhum município disponível para essa busca.' : '';
    }

    function choose(option) {
        select.value = option.dataset.code;
        input.value = option.textContent;
        submit.disabled = false;
        close();
    }

    form.querySelector('[data-municipality-select]').hidden = true;
    form.querySelector('[data-municipality-search]').hidden = false;
    select.required = false;
    input.required = true;
    if (select.value) input.value = select.selectedOptions[0].label;
    submit.disabled = !select.value;

    input.addEventListener('input', () => {
        select.value = '';
        submit.disabled = true;
        show();
    });
    input.addEventListener('focus', show);
    input.addEventListener('blur', close);
    list.addEventListener('mousedown', (event) => {
        if (event.target.closest('[role="option"]')) event.preventDefault();
    });
    list.addEventListener('click', (event) => {
        const option = event.target.closest('[role="option"]');
        if (option) choose(option);
    });
    input.addEventListener('keydown', (event) => {
        if (event.isComposing) return;

        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            if (list.hidden) show();
            if (list.hidden) return;
            event.preventDefault();
            const next = event.key === 'ArrowDown'
                ? active?.nextElementSibling ?? list.firstElementChild
                : active?.previousElementSibling ?? list.lastElementChild;
            setActive(next);
        } else if (event.key === 'Enter' && active) {
            event.preventDefault();
            choose(active);
        } else if (event.key === 'Escape' && !list.hidden) {
            event.preventDefault();
            close();
        }
    });
}
