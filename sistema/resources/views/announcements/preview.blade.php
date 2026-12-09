@extends('layouts.structure')
@section('structure-description', 'Confira a mensagem e o alcance antes de publicar.')

@section('structure-content')
    @if(session('audience_changed'))
        <x-ui.alert tone="warning" title="Confira o público atualizado">A audiência mudou. Revise a prévia antes de publicar.</x-ui.alert>
    @endif

    <article class="panel structure-record structure-create-page">
        <x-ui.form-header title="Mensagem a publicar" icon="message" />
        @php($priority = \App\Announcements\Priority::from($fields['priority']))
        <div><x-ui.badge :tone="$priority->tone()" dot>{{ $priority->label() }}</x-ui.badge></div>
        <h2>{{ $fields['title'] }}</h2>
        <div class="announcement-message">{{ $fields['body'] }}</div>
    </article>

    <article class="panel structure-record structure-create-page">
        <x-ui.form-header title="Alcance do aviso" icon="users" />
        <div><strong data-announcement-audience-total>{{ $total }} {{ $total === 1 ? 'destinatário' : 'destinatários' }}</strong></div>
        <p>{{ \App\Announcements\Audience::from($fields['audience'])->label() }}</p>
        <ul class="announcement-targets">@foreach($targets as $target)<li>{{ $target['label'] }}</li>@endforeach</ul>
        @if($total === 0)<p>Escolha um público com destinatários vigentes para publicar.</p>@endif
    </article>

    <form method="POST" action="{{ route('announcements.publish', ['draft' => $draft]) }}" class="structure-create-page account-actions">
        @csrf
        <input type="hidden" name="reviewed_audience" value="{{ $fingerprint }}">
        @if($total > 0)<x-ui.button type="submit" icon="check">Publicar aviso</x-ui.button>@endif
        <x-ui.button :href="route('announcements.create', ['edit' => $draft] + $filters)" variant="secondary" icon="arrow-left">Voltar e editar</x-ui.button>
        <x-ui.button :href="route('announcements.index', $filters)" variant="ghost" icon="close">Cancelar</x-ui.button>
    </form>
@endsection
