@extends('layouts.structure')
@section('structure-description', $unit->name)

@section('structure-content')
    <article class="panel structure-record structure-create-page">
        <x-ui.form-header :title="$kind === 'evento' ? 'Evento em análise' : 'Evento de origem'" icon="calendar" />
        @include('calendar.partials.event-details', ['item' => $event, 'date' => $kind === 'alteracao' ? $record->anchor : null])
        @if($event->recipientClassrooms->isNotEmpty())
            <dl class="structure-details">
                <div><dt>Turmas destinatárias</dt><dd>{{ $event->recipientClassrooms->sortBy('name')->pluck('name')->join(', ') }}</dd></div>
            </dl>
        @endif
    </article>
    <section class="panel structure-record structure-create-page">
        <x-ui.form-header :title="match ($kind) {
            'alteracao' => 'Alteração de data em análise', 'orientacao' => 'Orientação em análise', default => 'Decisão pastoral',
        }" icon="check" />
        <div class="structure-record-actions">
            <x-ui.badge :tone="$record->status->tone()" dot>{{ $record->status->label() }}</x-ui.badge>
            @if($kind === 'orientacao')<x-ui.badge>Versão {{ $record->version }}</x-ui.badge>@endif
        </div>
        <p>Enviado por {{ $record->author->name }}</p>
        @if($kind === 'orientacao')<div class="announcement-message">{{ $record->body }}</div>@endif
        @if($kind === 'alteracao')
            <h2>{{ $record->data['title'] }}</h2>
            <p>{{ $record->scope->label() }} · {{ $event->timezone }}</p>
            @if($record->data['location'])<p>{{ $record->data['location'] }}</p>@endif
            @if($record->data['body'])<div class="announcement-message">{{ $record->data['body'] }}</div>@endif
            <details>
                <summary>{{ count($record->data['dates']) }} {{ count($record->data['dates']) === 1 ? 'data proposta' : 'datas propostas' }}</summary>
                <ul class="announcement-targets">
                    @foreach(collect($record->data['dates'])->sortBy('starts_at') as $proposed)
                        <li>{{ \Carbon\CarbonImmutable::parse($proposed['starts_at'])->setTimezone($event->timezone)->format('d/m/Y \à\s H:i') }}
                            até {{ \Carbon\CarbonImmutable::parse($proposed['ends_at'])->setTimezone($event->timezone)->format('d/m/Y \à\s H:i') }}</li>
                    @endforeach
                </ul>
            </details>
        @endif
        @if($record->reviewed_at)
            <time class="announcement-time" datetime="{{ $record->reviewed_at->toIso8601String() }}">
                {{ $record->reviewed_at->setTimezone($timezone)->format('d/m/Y \à\s H:i') }}
            </time>
        @else
            <form class="account-actions" method="POST" action="{{ route('calendar.pastoral.decide', [
                'kind' => $kind, 'publication' => $record->public_id, 'status' => $state,
            ] + $filters) }}">
                @csrf
                <x-ui.button type="submit" name="decision" value="approve" icon="check">Aprovar publicação</x-ui.button>
                <x-ui.button type="submit" name="decision" value="reject" variant="danger" icon="close">Recusar publicação</x-ui.button>
            </form>
        @endif
    </section>
    <div class="structure-create-page">
        <x-ui.button :href="route('calendar.pastoral.index', ['kind' => $kind, 'status' => $state] + $filters)"
            variant="secondary" icon="arrow-left">Voltar às aprovações</x-ui.button>
    </div>
@endsection
