@extends('layouts.structure')
@section('structure-description', 'Confira a mensagem e o alcance antes de publicar.')

@section('structure-content')
    @php($cancelRoute = $revision ? route('announcements.published.show', ['announcement' => $revision['announcement']] + $filters) : route('announcements.index', $filters))
    @if(session('audience_changed'))
        <x-ui.alert tone="warning" title="Confira o público atualizado">A audiência mudou. Revise a prévia antes de publicar.</x-ui.alert>
    @endif

    <article class="panel structure-record structure-create-page">
        <x-ui.form-header title="Mensagem a publicar" icon="message" />
        @php($priority = \App\Announcements\Priority::from($fields['priority']))
        <div class="structure-record-actions">
            <x-ui.badge>{{ \App\Announcements\AnnouncementKind::from($fields['kind'] ?? 'notice')->label() }}</x-ui.badge>
            <x-ui.badge :tone="$priority->tone()" dot>{{ $priority->label() }}</x-ui.badge>
            @if($revision)<x-ui.badge>Versão {{ $revision['number'] + 1 }}</x-ui.badge>@endif
            @if($fields['requires_acknowledgement'] ?? false)<x-ui.badge tone="warning">Ciência necessária</x-ui.badge>@endif
        </div>
        <h2>{{ $fields['title'] }}</h2>
        <div class="announcement-message">{{ $fields['body'] }}</div>
    </article>

    <article class="panel structure-record structure-create-page">
        <x-ui.form-header title="Alcance da publicação" icon="users" />
        <div><strong data-announcement-audience-total>{{ $total }} {{ $total === 1 ? 'destinatário' : 'destinatários' }}</strong></div>
        <p>{{ \App\Announcements\Audience::from($fields['audience'])->label() }}</p>
        <ul class="announcement-targets">@foreach($targets as $target)<li>{{ $target['label'] }}</li>@endforeach</ul>
        @if($fields['requires_acknowledgement'] ?? false)
            <p>{{ $obligationTotal }} {{ $obligationTotal === 1 ? 'confirmação esperada' : 'confirmações esperadas' }} nesta versão.</p>
        @endif
        @if($total === 0)<p>Escolha um público com destinatários vigentes para publicar.</p>@endif
    </article>

    @if($attachments->isNotEmpty())
        <article class="panel structure-record structure-create-page">
            <x-ui.form-header title="Anexos em PDF" icon="book" />
            <ul class="announcement-targets">@foreach($attachments as $pdf)<li>{{ $pdf->title }}</li>@endforeach</ul>
        </article>
    @endif

    <form method="POST" action="{{ route('announcements.publish', ['draft' => $draft]) }}" class="structure-create-page account-actions">
        @csrf
        <input type="hidden" name="reviewed_audience" value="{{ $fingerprint }}">
        @if($total > 0)<x-ui.button type="submit" icon="check">{{ $revision ? 'Publicar nova versão' : 'Publicar no mural' }}</x-ui.button>@endif
        <x-ui.button :href="$editRoute" variant="secondary" icon="arrow-left">Voltar e editar</x-ui.button>
        <x-ui.button :href="$cancelRoute" variant="ghost" icon="close">Cancelar</x-ui.button>
    </form>
@endsection
