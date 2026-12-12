import { all, one, initDialogs, initPasswordToggles } from './ui';

initDialogs();
initPasswordToggles();
all('a[href^="#"]').forEach((link) => link.addEventListener('click', () => {
    link.closest('dialog')?.close();
}));

const form = one('[data-structure-form]');
const edition = form ? one('[data-edition-selector]', form) : null;
const offering = form ? one('[data-offering-selector]', form) : null;
const classroomUnit = form ? one('[data-classroom-unit]', form) : null;

function filterOptions(select, key, value) {
    let hasOptions = false;
    [...select.options].forEach((option) => {
        if (!option.value) return;
        const compatible = option.dataset[key] === value;
        option.hidden = !compatible;
        option.disabled = !compatible;
        if (!compatible && option.selected) select.value = '';
        hasOptions ||= compatible;
    });
    return hasOptions;
}

function filterEditionOptions() {
    if (!form) return;
    const selected = edition?.value ?? offering?.selectedOptions[0]?.dataset.edition ?? '';
    all('[data-edition-options]', form).forEach((select) => {
        filterOptions(select, 'edition', selected);
    });
}

function filterClassroomOfferings() {
    if (classroomUnit && offering) {
        const hasOfferings = filterOptions(offering, 'unit', classroomUnit.value);
        const help = one('[data-no-offerings]', form);
        if (help) help.hidden = hasOfferings || (!classroomUnit.value && offering.options.length > 1);
    }
    filterEditionOptions();
}

edition?.addEventListener('change', filterEditionOptions);
offering?.addEventListener('change', filterEditionOptions);
classroomUnit?.addEventListener('change', filterClassroomOfferings);
filterClassroomOfferings();
one('[data-error-summary]')?.focus();

const bell = one('[data-announcement-bell]');
if (bell) {
    const badge = one('[data-announcement-count]', bell);
    let requesting = false;

    function updateBell(unread) {
        badge.hidden = unread === 0;
        badge.textContent = unread > 99 ? '99+' : String(unread);
        const label = unread === 1 ? '1 aviso novo' : unread + ' avisos novos';
        bell.setAttribute('aria-label', 'Notificações, ' + label);
    }

    async function refreshBell() {
        if (requesting || document.hidden || !bell.isConnected) return;
        requesting = true;
        try {
            const response = await fetch(bell.dataset.announcementBell, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            if ([401, 403, 404].includes(response.status)) {
                updateBell(0);
            } else if (response.ok) {
                const { unread } = await response.json();
                if (Number.isInteger(unread) && unread >= 0) updateBell(unread);
            }
        } catch {
            // Keep the last count while the connection is unavailable.
        } finally {
            requesting = false;
        }
    }

    window.setInterval(refreshBell, 30000);
    document.addEventListener('visibilitychange', refreshBell);
}

// Prevent a previous account/context's private DOM from reappearing through browser history.
window.addEventListener('pagehide', () => { document.body.replaceChildren(); });
window.addEventListener('pageshow', (event) => { if (event.persisted) window.location.reload(); });
