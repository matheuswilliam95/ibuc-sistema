import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { runInNewContext } from 'node:vm';

const source = readFileSync(new URL('../../resources/js/pwa-worker.js', import.meta.url), 'utf8');
const client = readFileSync(new URL('../../resources/js/pwa.js', import.meta.url), 'utf8');
const origin = 'https://piloto.ibuc.example';

function worker() {
    const handlers = new Map();
    const stores = new Map();
    const calls = [];
    const cacheName = 'ibuc-offline-teste';
    let network = () => new Response('Sem conexão', { headers: { 'X-IBUC-Offline': 'public' } });
    let claimed = false;

    runInNewContext(source, {
        offlineVersion: 'teste', URL, Response,
        self: {
            location: { origin },
            clients: { claim: async () => { claimed = true; } },
            addEventListener: (name, callback) => handlers.set(name, callback),
        },
        fetch: async (request, options) => {
            calls.push([request, options]);
            return network();
        },
        caches: {
            keys: async () => [...stores.keys()],
            delete: async name => stores.delete(name),
            open: async name => {
                if (!stores.has(name)) stores.set(name, new Map());
                const store = stores.get(name);
                return {
                    put: async (key, response) => { store.set(key, response.clone()); },
                    match: async key => store.get(key)?.clone(),
                };
            },
        },
    });

    return {
        caches: stores, cacheName, calls,
        get claimed() { return claimed; },
        setNetwork(callback) { network = callback; },
        dispatch(name, request) {
            let result;
            const handle = promise => { result = promise; };
            handlers.get(name)({ request, waitUntil: handle, respondWith: handle });
            return result;
        },
    };
}

function navigation(path, method = 'GET') {
    return { url: new URL(path, origin).href, method, mode: 'navigate' };
}

test('instala somente a tela pública com uma requisição sem cookies', async () => {
    const sw = worker();
    await sw.dispatch('install');
    assert.deepEqual([...sw.caches.get(sw.cacheName).keys()], ['/sem-conexao']);
    const [url, options] = sw.calls[0];
    assert.equal(url, '/sem-conexao');
    assert.equal(options.credentials, 'omit');
    assert.equal(options.redirect, 'error');
});

test('recusa guardar uma resposta diferente da tela pública', async () => {
    const sw = worker();
    sw.setNetwork(() => new Response('Resposta de outra rota'));
    await assert.rejects(sw.dispatch('install'));
    assert.equal(sw.caches.size, 0);
});

test('navegação usa a rede e a tela pública só substitui uma falha de conexão', async () => {
    const sw = worker();
    await sw.dispatch('install');
    sw.setNetwork(() => new Response('Área autenticada fictícia'));
    assert.equal(await (await sw.dispatch('fetch', navigation('/minha-familia'))).text(), 'Área autenticada fictícia');
    sw.setNetwork(() => new Response('Acesso encerrado', { status: 403 }));
    assert.equal((await sw.dispatch('fetch', navigation('/minha-familia'))).status, 403);
    sw.setNetwork(() => { throw new TypeError('Sem conexão'); });
    assert.equal(await (await sw.dispatch('fetch', navigation('/minha-familia'))).text(), 'Sem conexão');
    assert.deepEqual([...sw.caches.get(sw.cacheName).keys()], ['/sem-conexao']);
});

test('requisições de envio, API, outros sites e downloads seguem pelo navegador', async () => {
    const sw = worker();
    const requests = [
        navigation('/conta/entrar', 'POST'),
        navigation('/acervo/recurso/baixar'),
        navigation('/avisos/recurso?signature=exemplo'),
        navigation('https://outro.example/'),
        { ...navigation('/avisos/notificacoes/contagem'), mode: 'cors' },
    ];
    for (const request of requests) assert.equal(sw.dispatch('fetch', request), undefined);
    assert.equal(sw.calls.length, 0);
});

test('ativação só remove versões anteriores do cache público do IBUC', async () => {
    const sw = worker();
    await sw.dispatch('install');
    sw.caches.set('ibuc-offline-antigo', new Map());
    sw.caches.set('outro-cache', new Map());
    await sw.dispatch('activate');
    assert.equal(sw.claimed, true);
    assert.deepEqual([...sw.caches.keys()], [sw.cacheName, 'outro-cache']);
});

test('a opção de instalar aparece quando o navegador oferece a instalação', () => {
    const handlers = new Map();
    const actions = new Map();
    const button = { hidden: true, addEventListener: (name, callback) => actions.set(name, callback) };
    const registered = [];
    runInNewContext(client, {
        window: { isSecureContext: true, addEventListener: (name, callback) => handlers.set(name, callback) },
        navigator: { serviceWorker: { register: async url => registered.push(url) } },
        document: { querySelectorAll: () => [button] },
    });
    assert.deepEqual(registered, ['/service-worker.js']);
    assert.equal(button.hidden, true);

    let offered = 0;
    let prevented = false;
    handlers.get('beforeinstallprompt')({ preventDefault: () => { prevented = true; }, prompt: async () => { offered++; } });
    assert.equal(prevented, true);
    assert.equal(button.hidden, false);
    actions.get('click')();
    actions.get('click')();
    assert.equal(offered, 1);
    assert.equal(button.hidden, true);
});
