<div class="structure-record-actions">
    <x-ui.badge :tone="$item->mandatory ? 'warning' : 'neutral'" dot>
        {{ $item->mandatory ? 'Obrigatório' : 'Facultativo' }}
    </x-ui.badge>
    <x-ui.badge tone="info">{{ $item->audience->label() }}</x-ui.badge>
</div>
<h2>{{ $item->title }}</h2>
<dl class="structure-details">
    <div><dt>Agenda de origem</dt><dd>{{ $item->scope_label }}</dd></div>
    <div><dt>Início em {{ $timezone }}</dt><dd><time datetime="{{ $item->starts_at->toIso8601String() }}">
        {{ $item->starts_at->setTimezone($timezone)->format('d/m/Y \à\s H:i') }}
    </time></dd></div>
    <div><dt>Fim em {{ $timezone }}</dt><dd><time datetime="{{ $item->ends_at->toIso8601String() }}">
        {{ $item->ends_at->setTimezone($timezone)->format('d/m/Y \à\s H:i') }}
    </time></dd></div>
    @if($timezone !== $item->timezone)
        <div><dt>Horário de origem em {{ $item->timezone }}</dt><dd>
            {{ $item->starts_at->setTimezone($item->timezone)->format('d/m/Y H:i') }}
            até {{ $item->ends_at->setTimezone($item->timezone)->format('d/m/Y H:i') }}
        </dd></div>
    @endif
    @if($item->location)<div><dt>Local</dt><dd>{{ $item->location }}</dd></div>@endif
</dl>
@if($item->body)<div class="announcement-message">{{ $item->body }}</div>@endif
