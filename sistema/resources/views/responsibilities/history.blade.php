@extends('layouts.structure')
@section('structure-description', $designation->area->label().' · '.$unit->name)

@section('structure-actions')
    <x-ui.button :href="route('responsibilities.show', $recordRoute)" variant="secondary" icon="arrow-left">Voltar à designação</x-ui.button>
@endsection

@section('structure-content')
    <section class="panel structure-record">
        <x-ui.form-header :title="$designation->members->map->displayName()->implode(' e ')" icon="users" />
        @if($canManage && $designation->previous_id)
            <div><x-ui.button :href="route('responsibilities.show', $boardRoute + ['designation' => $designation->previous_id])"
                variant="secondary" icon="arrow-left">Ver composição anterior</x-ui.button></div>
        @endif
        @foreach($events as $event)
            <div class="access-person">
                <div><strong>{{ $labels[$event->action] }}</strong><p>{{ $event->name ?? 'Conta registrada' }}</p></div>
                <time datetime="{{ \Illuminate\Support\Carbon::parse($event->occurred_at)->toIso8601String() }}">
                    {{ \Illuminate\Support\Carbon::parse($event->occurred_at)->setTimezone($region->timezone)->format('d/m/Y \à\s H:i') }}
                </time>
            </div>
        @endforeach
        @if($canManage && $designation->decision_reference)
            <p><strong>Referência da nomeação</strong> {{ $designation->decision_reference }}</p>
        @endif
        @if($canManage && $designation->end_reason)
            <p><strong>Motivo do encerramento</strong> {{ $designation->end_reason }}</p>
        @endif
    </section>
@endsection
