import test from 'node:test';
import assert from 'node:assert/strict';
import { createMunicipalitySearch } from '../../resources/js/municipality-picker.js';

test('busca sem acentos e diferencia municípios homônimos pela UF', () => {
    const goias = { code: '5219803', label: 'São Domingos · GO' };
    const bahia = { code: '2928950', label: 'São Domingos · BA' };
    const search = createMunicipalitySearch([goias, bahia]);

    assert.deepEqual(search('sao domingos'), [goias, bahia]);
    assert.deepEqual(search('São Domingos, BA'), [bahia]);
    assert.deepEqual(search('domingos go'), [goias]);
    assert.deepEqual(search('São Domingos MG'), []);
});

test('evita sugestões para buscas curtas e destaca correspondências no início do nome', () => {
    const vitoria = { code: '3205309', label: 'Vitória · ES' };
    const santaVitoria = { code: '4317301', label: 'Santa Vitória do Palmar · RS' };
    const saoPaulo = { code: '3550308', label: 'São Paulo · SP' };
    const search = createMunicipalitySearch([santaVitoria, vitoria, saoPaulo]);

    assert.deepEqual(search(''), []);
    assert.deepEqual(search('v'), []);
    assert.deepEqual(search('vitoria'), [vitoria, santaVitoria]);
    assert.deepEqual(search('sao pa'), [saoPaulo]);
});
