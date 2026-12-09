<div>
    <h2>{{ $date->title() }}</h2>
    <p><time datetime="{{ $date->starts_at->toIso8601String() }}">{{ $date->starts_at->setTimezone($timezone)->format('d/m/Y \à\s H:i') }}</time> · {{ $timezone }}</p>
</div>
