@extends('layouts.structure')
@section('structure-description', $notice->region->name)

@section('structure-content')
    <article class="panel structure-record structure-create-page">
        <div class="structure-record-actions">
            <x-ui.badge :tone="$version->priority->tone()" dot>{{ $version->priority->label() }}</x-ui.badge>
            <x-ui.badge>Versão {{ $version->number }}</x-ui.badge>
        </div>
        <h2>{{ $version->title }}</h2>
        <div class="announcement-message">{{ $version->body }}</div>
    </article>
    <article class="panel structure-record structure-create-page">
        <x-ui.form-header title="Entregas do aviso" icon="bell" />
        <p>{{ $version->audience->label() }}</p>
        <ul class="announcement-targets">@foreach($version->targets as $target)<li>{{ $target->label }}</li>@endforeach</ul>
        <dl class="structure-details">
            <div><dt>Destinatários na publicação</dt><dd>{{ $total }}</dd></div>
            <div><dt>Entregues no aplicativo</dt><dd>{{ $delivered }}</dd></div>
            @if($suppressed > 0)<div><dt>Bloqueados na revalidação</dt><dd>{{ $suppressed }}</dd></div>@endif
        </dl>
        @if(!$version->dispatch->processed_at)
            <x-ui.alert tone="warning" title="Entrega pendente">
                {{ $version->dispatch->last_failure_at ? 'Houve uma falha no processamento. Uma nova tentativa está disponível para a operação.' : 'As notificações aguardam processamento.' }}
            </x-ui.alert>
        @endif
    </article>
    <div class="structure-create-page"><x-ui.button :href="route('announcements.published.index', ['region' => $region?->id])"
        variant="secondary" icon="arrow-left">Voltar às publicações</x-ui.button></div>
@endsection
