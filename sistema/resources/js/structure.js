import { all, one, initDialogs, initPasswordToggles, notify } from './ui';
import { initMunicipalityPicker } from './municipality-picker';
import { initWaitlistForm } from './waitlist-form';
import { initTreasuryForms } from './treasury';

initDialogs();
initPasswordToggles();
initTreasuryForms();
all('[data-team-filters]').forEach((form) => {
    const region = form.querySelector('[data-team-region]');
    const unit = form.querySelector('[data-team-unit]');
    if (!region || !unit) return;

    region.addEventListener('change', () => {
        if (unit.value && region.value && unit.selectedOptions[0]?.dataset.region !== region.value) {
            unit.value = '';
        }
    });
});
const waitlistForm = one('[data-waitlist-form]');
if (waitlistForm) initWaitlistForm(waitlistForm);
const calendarRecipientScope = one('[data-calendar-recipient-scope]');
const calendarRecipientClassrooms = one('[data-calendar-recipient-classrooms]');
if (calendarRecipientScope && calendarRecipientClassrooms) {
    const fieldset = one('fieldset', calendarRecipientClassrooms);
    const updateRecipients = () => {
        const chooseClassrooms = calendarRecipientScope.value === 'classrooms';
        calendarRecipientClassrooms.hidden = !chooseClassrooms;
        fieldset.disabled = !chooseClassrooms;
    };
    calendarRecipientScope.addEventListener('change', updateRecipients);
    updateRecipients();
}
all('[data-print-document]').forEach((button) => {
    button.addEventListener('click', () => window.print());
});
all('[data-copy-field]').forEach((button) => {
    const field = document.getElementById(button.dataset.copyField);
    if (!field) return;
    button.hidden = false;
    button.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(field.value);
            notify('Link copiado.');
        } catch {
            field.focus();
            field.select();
            notify('O link foi selecionado. Copie o endereço para compartilhar.');
        }
    });
});
const municipalityPicker = one('[data-municipality-picker]');
if (municipalityPicker) initMunicipalityPicker(municipalityPicker);
all('a[href^="#"]').forEach((link) => link.addEventListener('click', () => {
    link.closest('dialog')?.close();
}));

const form = one('[data-structure-form]');
const edition = form ? one('[data-edition-selector]', form) : null;
const offering = form ? one('[data-offering-selector]', form) : null;
const classroomUnit = form ? one('[data-classroom-unit]', form) : null;

function filterOptions(select, key, value, isAvailable = () => true) {
    let hasOptions = false;
    [...select.options].forEach((option) => {
        if (!option.value) return;
        const compatible = option.dataset[key] === value && isAvailable(option);
        option.hidden = !compatible;
        option.disabled = !compatible;
        if (!compatible && option.selected) select.value = '';
        hasOptions ||= compatible;
    });
    return hasOptions;
}

function filterEditionOptions() {
    if (!form) return;
    const selectedOffering = offering?.selectedOptions[0]?.dataset;
    const selected = edition?.value ?? selectedOffering?.edition ?? '';
    all('[data-edition-options]', form).forEach((select) => {
        filterOptions(select, 'edition', selected, (option) => !option.dataset.unit || option.dataset.unit === selectedOffering?.unit);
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

const pilotAccountForm = one('[data-pilot-account-form]');
if (pilotAccountForm) {
    const role = one('[data-pilot-role]', pilotAccountForm);
    const placement = one('[data-pilot-placement]', pilotAccountForm);
    const destination = one('[data-pilot-scope]', pilotAccountForm);

    function updatePilotPlacement() {
        const scope = role.selectedOptions[0]?.dataset.scope ?? '';
        const needsDestination = Boolean(scope && scope !== 'global');
        const hasOptions = filterOptions(destination, 'scope', scope);
        placement.hidden = !needsDestination;
        destination.disabled = !needsDestination;
        destination.required = needsDestination;
        one('[data-pilot-no-scope]', pilotAccountForm).hidden = !needsDestination || hasOptions;
        all('[data-pilot-group]', pilotAccountForm).forEach((group) => {
            group.hidden = group.dataset.pilotGroup !== scope;
        });
        all('[data-pilot-role-hint]', pilotAccountForm).forEach((hint) => {
            hint.hidden = hint.dataset.pilotRoleHint !== role.value;
        });
    }

    role.addEventListener('change', updatePilotPlacement);
    updatePilotPlacement();
}

const responsibilityForm = one('[data-responsibility-form]');
if (responsibilityForm) {
    const area = one('[data-responsibility-area]', responsibilityForm);
    const count = one('[name="member_count"]', responsibilityForm);
    const levelGroup = one('[data-responsibility-level]', responsibilityForm);
    const level = one('select', levelGroup);
    const classroomGroup = one('[data-responsibility-classrooms]', responsibilityForm);
    const classroomRows = all('[data-responsibility-class]', classroomGroup);

    function updatePlacement() {
        const option = area.selectedOptions[0];
        const usesLevel = option?.dataset.usesLevel === '1';
        const usesClasses = option?.dataset.usesClasses === '1';
        levelGroup.hidden = !usesLevel;
        level.disabled = !usesLevel;
        level.required = usesLevel;
        classroomGroup.hidden = !usesClasses;

        let available = false;
        classroomRows.forEach((row) => {
            const visible = usesClasses && (!usesLevel || row.dataset.responsibilityClass === level.value);
            row.hidden = !visible;
            one('input', row).disabled = !visible;
            available ||= visible;
        });
        one('[data-responsibility-no-classrooms]', classroomGroup).hidden = available;
    }

    function updateMembers() {
        all('[data-responsibility-member]', responsibilityForm).forEach((panel) => {
            const visible = Number(panel.dataset.responsibilityMember) < Number(count.value);
            const account = one('[data-member-account]', panel);
            const invitation = one('[data-member-invitation]', panel);
            panel.hidden = !visible;
            one('[data-member-fields]', panel).disabled = !visible;
            invitation.hidden = Boolean(account.value);
            all('input', invitation).forEach((field) => { field.disabled = Boolean(account.value); });
        });
    }

    [area, level].forEach((field) => field.addEventListener('change', updatePlacement));
    [count, ...all('[data-member-account]', responsibilityForm)].forEach((field) => field.addEventListener('change', updateMembers));
    updatePlacement();
    updateMembers();
}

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
