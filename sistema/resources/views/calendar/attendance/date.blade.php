<div>
    <h2>{{ $date->title() }}</h2>
    <p><time datetime="{{ $date->starts_at->toIso8601String() }}">{{ $date->starts_at->setTimezone($date->event->timezone)->format('d/m/Y \à\s H:i') }}</time>
        · {{ $date->event->timezone }}</p>
</div>
