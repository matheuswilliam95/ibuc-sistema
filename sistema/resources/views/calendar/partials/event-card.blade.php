@php
    $item = $date->event;
    $origin = match (true) {
        $item->classroom_id !== null => 'Turma',
        $item->local_unit_id !== null => 'Núcleo',
        $item->region_id !== null => 'Regional',
        default => 'Global',
    };
@endphp

<article class="calendar-event">
    <div class="calendar-event-content">
        <div class="calendar-event-badges">
            <x-ui.badge tone="info">{{ $origin }}</x-ui.badge>
            <x-ui.badge :tone="$item->mandatory ? 'warning' : 'neutral'">{{ $item->mandatory ? 'Obrigatório' : 'Facultativo' }}</x-ui.badge>
            @if($date->isCancelled())
                <x-ui.badge tone="danger" dot>Cancelado</x-ui.badge>
            @else
                <x-ui.badge>{{ $item->audience->label() }}</x-ui.badge>
            @endif
        </div>
        <h3>{{ $date->title() }}</h3>
        <p>{{ $item->scope_label }}@if($item->series) · {{ $item->series->frequency->label() }}@endif</p>
        <time class="calendar-event-time" datetime="{{ $date->starts_at->toIso8601String() }}">
            <x-ui.icon name="clock" :size="16" /> {{ $date->starts_at->setTimezone($timezone)->format('d/m/Y \à\s H:i') }}
        </time>
    </div>
    <x-ui.button :href="route('calendar.occurrences.show', ['event' => $item->public_id, 'occurrence' => $date->public_id] + $filters)"
        variant="secondary" icon="arrow-right" size="sm" :aria-label="'Abrir evento '.$date->title()">Abrir evento</x-ui.button>
</article>
