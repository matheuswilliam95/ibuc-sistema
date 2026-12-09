@php
    $startsAt = isset($date) ? $date->starts_at : $item->starts_at;
    $endsAt = isset($date) ? $date->ends_at : $item->ends_at;
    $location = isset($date) ? $date->location() : $item->location;
    $body = isset($date) ? $date->body() : $item->body;
@endphp
<div class="structure-record-actions">
    <x-ui.badge :tone="$item->mandatory ? 'warning' : 'neutral'" dot>
        {{ $item->mandatory ? 'Obrigatório' : 'Facultativo' }}
    </x-ui.badge>
    <x-ui.badge tone="info">{{ $item->audience->label() }}</x-ui.badge>
    @if(isset($date) && $date->isCancelled())<x-ui.badge tone="danger" dot>Cancelado</x-ui.badge>@endif
</div>
<h2>{{ isset($date) ? $date->title() : $item->title }}</h2>
<dl class="structure-details">
    <div><dt>Agenda de origem</dt><dd>{{ $item->scope_label }}</dd></div>
    @if($item->series)
        <div><dt>Repetição</dt><dd>{{ $item->series->frequency->label() }} · {{ $item->series->occurrence_count }} datas</dd></div>
    @endif
    <div><dt>Início em {{ $timezone }}</dt><dd><time datetime="{{ $startsAt->toIso8601String() }}">
        {{ $startsAt->setTimezone($timezone)->format('d/m/Y \à\s H:i') }}
    </time></dd></div>
    <div><dt>Fim em {{ $timezone }}</dt><dd><time datetime="{{ $endsAt->toIso8601String() }}">
        {{ $endsAt->setTimezone($timezone)->format('d/m/Y \à\s H:i') }}
    </time></dd></div>
    @if($timezone !== $item->timezone)
        <div><dt>Horário de origem em {{ $item->timezone }}</dt><dd>
            {{ $startsAt->setTimezone($item->timezone)->format('d/m/Y H:i') }}
            até {{ $endsAt->setTimezone($item->timezone)->format('d/m/Y H:i') }}
        </dd></div>
    @endif
    @if($location)<div><dt>Local</dt><dd>{{ $location }}</dd></div>@endif
</dl>
@if($body)<div class="announcement-message">{{ $body }}</div>@endif
