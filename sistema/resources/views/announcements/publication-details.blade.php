@extends('layouts.structure')
@section('structure-description', $notice->region->name)

@section('structure-content')
    <article class="panel structure-record structure-create-page">
        <div class="structure-record-actions">
            @if($version->kind === \App\Announcements\AnnouncementKind::Guidance)<x-ui.badge>Orientação</x-ui.badge>@endif
            <x-ui.badge :tone="$version->priority->tone()" dot>{{ $version->priority->label() }}</x-ui.badge>
            <x-ui.badge>Versão {{ $version->number }}</x-ui.badge>
        </div>
        <h2>{{ $version->title }}</h2>
        <div class="announcement-message">{{ $version->body }}</div>
        <div class="account-actions">
            @if($version->number === $current && $notice->calendar_cancellation_id === null)
                <x-ui.button :href="route('announcements.revise', ['announcement' => $notice->public_id] + $filters)" variant="secondary" icon="edit">Revisar aviso</x-ui.button>
            @endif
            @if($version->requires_acknowledgement)
                <x-ui.button :href="route('announcements.acknowledgements.index', ['notice' => $notice->public_id, 'region' => $region?->id]
                    + ($version->number === $current ? [] : ['version' => $version->number, 'status' => 'all']))"
                    variant="secondary" icon="check">Acompanhar ciências</x-ui.button>
            @endif
        </div>
    </article>
    @if($attachments->isNotEmpty())
        <article class="panel structure-record structure-create-page">
            <x-ui.form-header title="Anexos em PDF" icon="book" />
            <ul class="announcement-targets">@foreach($attachments as $pdf)<li>{{ $pdf->title }}</li>@endforeach</ul>
        </article>
    @endif
    <article class="panel structure-record structure-create-page">
        <x-ui.form-header title="Entregas do aviso" icon="bell" />
        <p>{{ $version->audience->label() }}</p>
        <ul class="announcement-targets">@foreach($version->targets as $target)<li>{{ $target->label }}</li>@endforeach</ul>
        <dl class="structure-details">
            <div><dt>Destinatários na publicação</dt><dd>{{ $total }}</dd></div>
            <div><dt>Entregues no aplicativo</dt><dd>{{ $delivered }}</dd></div>
            @if($suppressed > 0)<div><dt>Bloqueados na revalidação</dt><dd>{{ $suppressed }}</dd></div>@endif
            @if($version->requires_acknowledgement)
                <div><dt>Ciências confirmadas</dt><dd>{{ $confirmed }} de {{ $obligations }}</dd></div>
            @endif
        </dl>
        @if(!$version->dispatch->processed_at)
            <x-ui.alert tone="warning" title="Entrega pendente">
                {{ $version->dispatch->last_failure_at ? 'Houve uma falha no processamento. Uma nova tentativa está disponível para a operação.' : 'As notificações aguardam processamento.' }}
            </x-ui.alert>
        @endif
    </article>
    @if($versions->count() > 1)
        <section class="panel structure-record structure-create-page">
            <x-ui.form-header title="Histórico de versões" icon="clock" />
            <div class="account-actions">
                @foreach($versions as $savedVersion)
                    @if($savedVersion->number === $version->number)
                        <x-ui.badge tone="success">Versão {{ $savedVersion->number }} em exibição</x-ui.badge>
                    @else
                        <x-ui.button :href="route('announcements.published.show', ['announcement' => $notice->public_id, 'version' => $savedVersion->number] + $filters)"
                            variant="secondary" icon="eye">Ver versão {{ $savedVersion->number }}</x-ui.button>
                    @endif
                @endforeach
            </div>
        </section>
    @endif
    <div class="structure-create-page"><x-ui.button :href="route('announcements.published.index', ['region' => $region?->id])"
        variant="secondary" icon="arrow-left">Voltar às publicações</x-ui.button></div>
@endsection
