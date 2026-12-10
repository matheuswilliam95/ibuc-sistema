const [site, packageName, fingerprint] = process.argv.slice(2);
const expected = fingerprint?.toUpperCase();

async function verify() {
    if (!site || !packageName || !/^(?:[0-9A-F]{2}:){31}[0-9A-F]{2}$/.test(expected ?? '')) {
        throw new Error('Use node verify-association.mjs https://dominio pacote SHA256_COM_DOIS_PONTOS.');
    }

    const origin = new URL(site);
    if (origin.protocol !== 'https:' || origin.pathname !== '/' || origin.search || origin.hash || origin.username || origin.password) {
        throw new Error('Informe a origem HTTPS sem caminho, query ou credenciais.');
    }

    const destination = new URL('/.well-known/assetlinks.json', origin);
    const response = await fetch(destination, { redirect: 'error', signal: AbortSignal.timeout(10000) });
    const mediaType = response.headers.get('content-type')?.split(';')[0].trim().toLowerCase();
    if (response.status !== 200 || mediaType !== 'application/json') {
        throw new Error('A associação precisa responder com HTTP 200 e application/json.');
    }

    const statements = await response.json();
    const associated = Array.isArray(statements) && statements.some(statement => {
        const target = statement?.target;
        return Array.isArray(statement?.relation) && statement.relation.includes('delegate_permission/common.handle_all_urls')
            && target?.namespace === 'android_app' && target.package_name === packageName
            && Array.isArray(target.sha256_cert_fingerprints) && target.sha256_cert_fingerprints.includes(expected);
    });
    if (!associated) throw new Error('O certificado e o pacote do APK não correspondem à associação publicada.');

    console.log(`Associação conferida em ${origin.origin} para ${packageName}.`);
}

verify().catch(error => {
    console.error(error.message);
    process.exitCode = 1;
});
