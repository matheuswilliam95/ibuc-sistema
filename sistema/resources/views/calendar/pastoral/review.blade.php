@extends('layouts.structure')
@section('structure-description', $unit->name)

@section('structure-content')
    <article class="panel structure-record structure-create-page">
        <x-ui.form-header :title="$kind === 'evento' ? 'Evento em análise' : 'Evento de origem'" icon="calendar" />
        @include('calendar.partials.event-details', ['item' => $event])
    </article>
    <section class="panel structure-record structure-create-page">
        <x-ui.form-header :title="$kind === 'evento' ? 'Decisão pastoral' : 'Orientação em análise'" icon="check" />
        <div class="structure-record-actions">
            <x-ui.badge :tone="$record->status->tone()" dot>{{ $record->status->label() }}</x-ui.badge>
            @if($kind === 'orientacao')<x-ui.badge>Versão {{ $record->version }}</x-ui.badge>@endif
        </div>
        <p>Enviado por {{ $record->author->name }}</p>
        @if($kind === 'orientacao')<div class="announcement-message">{{ $record->body }}</div>@endif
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
