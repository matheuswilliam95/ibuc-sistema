<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#326748">
    <title>Sem conexão · IBUC</title>
    <style>{!! $styles !!}</style>
</head>
<body class="offline-page">
    <main class="panel offline-shell">
        <x-ui.form-header title="Sem conexão" icon="phone" page-title />
        <div class="offline-content">
            <img src="data:image/png;base64,{{ $icon }}" width="64" height="64" alt="IBUC">
            <p>Conecte-se à internet para consultar os avisos, a agenda e as pendências.</p>
            <x-ui.button href="/app" icon="reset">Tentar novamente</x-ui.button>
        </div>
    </main>
</body>
</html>
