import test from 'node:test';
import assert from 'node:assert/strict';
import {
    formatWaitlistBirthDate, formatWaitlistPhone, validWaitlistBirthDate, validWaitlistPhone,
} from '../../resources/js/waitlist-form.js';

test('mascara telefones fixos e celulares e aceita códigos de país', () => {
    assert.equal(formatWaitlistPhone('3130000000'), '(31) 3000-0000');
    assert.equal(formatWaitlistPhone('31999990000'), '(31) 99999-0000');
    assert.equal(formatWaitlistPhone('5531999990000'), '+55 (31) 99999-0000');
    assert.equal(formatWaitlistPhone('+55 (31) 99999-0000'), '+55 (31) 99999-0000');
    assert.equal(formatWaitlistPhone('+1 (202) 555-0100'), '+12025550100');
    assert.equal(validWaitlistPhone('+55 (31) 9999-000'), false);
    assert.equal(validWaitlistPhone('(31) 3000-0000'), true);
    assert.equal(validWaitlistPhone('+55 (31) 99999-0000'), true);
    assert.equal(validWaitlistPhone('+12025550100'), true);
});

test('formata somente os dígitos da data e verifica dias, bissextos e limites', () => {
    const latest = '2026-12-13';

    assert.equal(formatWaitlistBirthDate('2a9x022016'), '29/02/2016');
    assert.equal(formatWaitlistBirthDate('2016-02-29'), '29/02/2016');
    assert.equal(formatWaitlistBirthDate('3104'), '31/04');
    assert.equal(validWaitlistBirthDate('29/02/2016', latest), true);
    assert.equal(validWaitlistBirthDate('29/02/2017', latest), false);
    assert.equal(validWaitlistBirthDate('31/04/2016', latest), false);
    assert.equal(validWaitlistBirthDate('01/01/1900', latest), false);
    assert.equal(validWaitlistBirthDate('13/12/2026', latest), true);
    assert.equal(validWaitlistBirthDate('14/12/2026', latest), false);
});
