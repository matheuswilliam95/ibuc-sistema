@extends('layouts.structure')
@section('structure-description', $material->scopeLabel())

@section('structure-content')
    <article class="panel structure-record structure-create-page">
        <div class="structure-card-heading">
            <h2>{{ $material->title }}</h2>
            <x-ui.badge>{{ strtoupper($material->format->value) }}</x-ui.badge>
        </div>
        <dl class="structure-details">
            <div><dt>Enviado por</dt><dd>{{ $material->author->name }}</dd></div>
            <div><dt>Data do envio</dt><dd>{{ $material->created_at->setTimezone($material->region->timezone)->format('d/m/Y \à\s H:i') }}</dd></div>
            <div><dt>Público</dt><dd>{{ $material->audience->label() }}</dd></div>
            <div><dt>Tamanho</dt><dd>{{ number_format($material->size_bytes / 1024, 1, ',', '.') }} KB</dd></div>
        </dl>
        <div class="structure-record-actions">
            <x-ui.button :href="$download" icon="arrow-right">Baixar arquivo</x-ui.button>
            @if($canWithdraw)
                <x-ui.button :href="route('library.withdraw.form', ['file' => $material->public_id] + $filters)" variant="secondary" icon="lock">Retirar do acervo</x-ui.button>
            @endif
            <x-ui.button :href="route('library.index', $filters)" variant="ghost" icon="arrow-left">Voltar ao acervo</x-ui.button>
        </div>
    </article>
@endsection
