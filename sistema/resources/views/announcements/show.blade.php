@extends('layouts.structure')
@section('structure-description', $version->announcement->region->name)

@section('structure-content')
    <article class="panel structure-record structure-create-page">
        <div class="structure-record-actions">
            <x-ui.badge :tone="$version->priority->tone()" dot>{{ $version->priority->label() }}</x-ui.badge>
            <x-ui.badge>Versão {{ $version->number }}</x-ui.badge>
        </div>
        <h2>{{ $version->title }}</h2>
        <time class="announcement-time" datetime="{{ $version->published_at->toIso8601String() }}">
            {{ $version->published_at->setTimezone($version->announcement->region->timezone)->format('d/m/Y \à\s H:i') }}
        </time>
        <div class="announcement-message">{{ $version->body }}</div>
        <div><x-ui.button :href="route($returnRoute, $filters)" variant="secondary" icon="arrow-left">Voltar aos avisos</x-ui.button></div>
    </article>
@endsection
