if (window.isSecureContext && 'serviceWorker' in navigator) {
    navigator.serviceWorker.register('/service-worker.js').catch(error => {
        console.warn('O modo sem conexão está indisponível.', error);
    });
}

const installButtons = document.querySelectorAll('[data-ibuc-install]');
let installPrompt;

function hideInstallButtons() {
    installPrompt = undefined;
    installButtons.forEach(button => { button.hidden = true; });
}

window.addEventListener('beforeinstallprompt', event => {
    if (!installButtons.length) return;
    event.preventDefault();
    installPrompt = event;
    installButtons.forEach(button => { button.hidden = false; });
});

installButtons.forEach(button => {
    button.addEventListener('click', () => {
        const prompt = installPrompt;
        hideInstallButtons();
        if (prompt) void prompt.prompt().catch(() => {});
    });
});
window.addEventListener('appinstalled', hideInstallButtons);

window.addEventListener('pageshow', event => {
    if (event.persisted && document.body.hasAttribute('data-ibuc-private')) window.location.reload();
});
