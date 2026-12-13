const digitsOnly = (value) => value.replace(/\D/g, '');

function formatLocalPhone(digits) {
    if (!digits) return '';
    if (digits.length <= 2) return '(' + digits;

    const area = digits.slice(0, 2);
    const number = digits.slice(2);
    const split = number.length > 8 ? 5 : 4;
    const suffix = number.length > split ? '-' + number.slice(split) : '';

    return '(' + area + ') ' + number.slice(0, split) + suffix;
}

export function formatWaitlistPhone(value) {
    const digits = digitsOnly(value);
    const international = value.trimStart().startsWith('+');
    if (digits.startsWith('55') && (international || digits.length > 11)) {
        const local = formatLocalPhone(digits.slice(2));
        return local ? '+55 ' + local : '+55';
    }
    if (international) return '+' + digits;

    return digits.length > 11 ? digits : formatLocalPhone(digits);
}

export function validWaitlistPhone(value) {
    const compact = value.replace(/[(). -]/g, '');
    if (compact.startsWith('+55')) return /^\+55[1-9]\d{9,10}$/.test(compact);

    return /^(?:[1-9]\d{9,10}|55[1-9]\d{9,10}|\+[1-9]\d{9,14})$/.test(compact);
}

export function formatWaitlistBirthDate(value) {
    const localized = /^\d{4}-\d{2}-\d{2}$/.test(value) ? value.split('-').reverse().join('/') : value;
    const digits = digitsOnly(localized).slice(0, 8);

    return [digits.slice(0, 2), digits.slice(2, 4), digits.slice(4)].filter(Boolean).join('/');
}

export function validWaitlistBirthDate(value, latestDate) {
    const parts = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(value);
    if (!parts) return false;

    const [, day, month, year] = parts;
    const iso = [year, month, day].join('-');
    if (iso <= '1900-01-01' || iso > latestDate) return false;

    const date = new Date(Date.UTC(Number(year), Number(month) - 1, Number(day)));
    return date.toISOString().slice(0, 10) === iso;
}

function applyMask(input) {
    const mask = input.dataset.waitlistMask;
    if (!mask) return;

    const original = input.value;
    const formatted = mask === 'phone' ? formatWaitlistPhone(original) : formatWaitlistBirthDate(original);
    if (original === formatted) return;

    const digitsBefore = digitsOnly(original.slice(0, input.selectionStart)).length;
    input.value = formatted;
    if (document.activeElement !== input) return;

    let caret = 0;
    let count = 0;
    while (caret < formatted.length && count < digitsBefore) {
        if (/\d/.test(formatted[caret])) count++;
        caret++;
    }
    input.setSelectionRange(caret, caret);
}

const filled = (input) => input.type === 'checkbox' ? input.checked : input.value.trim() !== '';

function validationMessage(input) {
    if (!filled(input)) {
        if (!input.required) return '';
        if (input.name === 'consent') return 'Marque o consentimento obrigatório.';

        const name = input.labels[0].textContent.trim();
        return 'Preencha o campo “' + name + '”.';
    }

    const value = input.value.trim();
    if (input.dataset.waitlistMask === 'phone' && !validWaitlistPhone(value)) {
        return input.name === 'guardian_phone' ? 'Informe um telefone com DDD.' : 'Informe um segundo telefone com DDD.';
    }
    if (input.dataset.waitlistMask === 'date' && !validWaitlistBirthDate(value, input.dataset.latestDate)) {
        return 'Informe uma data de nascimento válida no formato DD/MM/AAAA.';
    }
    if (input.validity.typeMismatch) return 'Informe um e-mail válido.';
    if (input.minLength > 0 && [...value].length < input.minLength) return 'Informe pelo menos dois caracteres no nome.';
    if (input.maxLength > 0 && [...value].length > input.maxLength) return 'Use até ' + input.maxLength + ' caracteres.';

    const consent = input.dataset.waitlistConsent;
    if (consent && !input.form.elements.namedItem(consent).checked) return input.dataset.consentMessage;

    return '';
}

function paint({input, wrapper, message}, error) {
    wrapper.dataset.waitlistState = error ? 'error' : (filled(input) ? 'valid' : 'optional');
    if (input.name === 'child_sex') input.dataset.waitlistChoice = input.value;

    const descriptions = new Set(input.getAttribute('aria-describedby')?.split(/\s+/).filter(Boolean));
    if (error) {
        input.setAttribute('aria-invalid', 'true');
        descriptions.add(message.id);
    } else {
        input.removeAttribute('aria-invalid');
        descriptions.delete(message.id);
    }
    if (descriptions.size) input.setAttribute('aria-describedby', [...descriptions].join(' '));
    else input.removeAttribute('aria-describedby');

    if (message.textContent.trim() !== error) message.textContent = error;
    message.hidden = !error;
}

function focusProblem(input) {
    const disclosure = input.closest('details');
    if (disclosure) disclosure.open = true;

    input.focus({preventScroll: true});
    input.closest('.field, .representation-choice').scrollIntoView({block: 'center'});
}

function errorLink(input, text) {
    const link = document.createElement('a');
    link.href = '#' + input.id;
    link.textContent = text;
    link.addEventListener('click', (event) => {
        event.preventDefault();
        focusProblem(input);
    });

    return link;
}

export function initWaitlistForm(form) {
    const summary = document.getElementById('waitlist-errors');
    const list = summary.querySelector('[data-waitlist-errors]');
    const dismiss = summary.querySelector('[data-waitlist-dismiss]');
    form.noValidate = true;
    summary.dataset.waitlistFloating = '';
    dismiss.hidden = false;

    const fields = [...form.elements]
        .filter((input) => input.id && input.matches('input:not([type="hidden"]), select, textarea') && !input.matches(':disabled'))
        .map((input) => {
            const wrapper = input.closest('.field, .representation-choice');
            const describedBy = input.getAttribute('aria-describedby');
            const serverMessage = input.getAttribute('aria-invalid') === 'true'
                ? document.getElementById(describedBy)
                : null;
            const message = serverMessage ?? document.createElement('p');
            if (!serverMessage) {
                message.id = input.id + '-validation';
                message.className = 'field__message field__message--error';
                message.hidden = true;
                if (input.type === 'checkbox') wrapper.after(message);
                else wrapper.append(message);
            }
            applyMask(input);

            const serverError = serverMessage?.textContent.trim() ?? '';
            if (serverError || filled(input)) paint({input, wrapper, message}, serverError || validationMessage(input));
            return {input, wrapper, message, serverError, reviewed: Boolean(serverError)};
        });

    const errorFor = (field) => field.serverError || validationMessage(field.input);
    const firstServerProblem = fields.find((field) => field.serverError)?.input;
    let submitted = Boolean(firstServerProblem);
    let summaryState = '';
    let dismissed = false;
    let lastFocused = firstServerProblem ?? form.querySelector('button[type="submit"]');

    for (const item of list.querySelectorAll('[data-waitlist-error-field]')) {
        const field = fields.find(({input}) => input.name === item.dataset.waitlistErrorField);
        if (field) item.replaceChildren(errorLink(field.input, item.textContent.trim()));
    }

    if (!summary.hidden) {
        if (firstServerProblem) focusProblem(firstServerProblem);
        else summary.focus({preventScroll: true});
    }

    dismiss.addEventListener('click', () => {
        const restoreFocus = summary.contains(document.activeElement);
        dismissed = true;
        summary.hidden = true;
        if (restoreFocus) lastFocused.focus({preventScroll: true});
    });

    function review(field) {
        field.reviewed = true;
        applyMask(field.input);
        const error = errorFor(field);
        paint(field, error);

        return error;
    }

    function summarize(reviewAll = false) {
        const pending = fields.flatMap((field) => {
            const error = reviewAll ? review(field) : errorFor(field);
            return error ? [{input: field.input, error}] : [];
        });
        const nextState = JSON.stringify(pending.map(({input, error}) => [input.id, error]));
        if (nextState !== summaryState) {
            const items = pending.map(({input, error}) => {
                const item = document.createElement('li');
                item.append(errorLink(input, error));
                return item;
            });
            list.replaceChildren(...items);
            summaryState = nextState;
        }
        summary.hidden = dismissed || pending.length === 0;

        return pending[0]?.input;
    }

    function updateField(event) {
        const field = fields.find(({input}) => input === event.target);
        if (!field || event.isComposing) return;

        field.serverError = '';
        applyMask(field.input);
        const error = errorFor(field);
        if (field.reviewed || (!error && filled(field.input))) paint(field, error);
        else delete field.wrapper.dataset.waitlistState;

        const dependent = fields.find(({input}) => input.dataset.waitlistConsent === field.input.name);
        if (dependent && (dependent.reviewed || filled(dependent.input))) {
            dependent.serverError = '';
            review(dependent);
        }
        if (submitted) summarize();
    }

    form.addEventListener('input', updateField);
    form.addEventListener('change', updateField);

    form.addEventListener('focusin', (event) => {
        const index = fields.findIndex(({input}) => input === event.target);
        if (index < 0) return;

        lastFocused = event.target;
        fields.slice(0, index).forEach(review);
    });

    form.addEventListener('focusout', (event) => {
        const field = fields.find(({input}) => input === event.target);
        if (field) review(field);
    });

    form.addEventListener('submit', (event) => {
        submitted = true;
        dismissed = false;
        const firstProblem = summarize(true);
        if (firstProblem) {
            event.preventDefault();
            focusProblem(firstProblem);
        }
    });
}
