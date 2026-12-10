@extends('layouts.structure')
@section('structure-description', $date->title())

@php
    $decisionRoute = $routeKeys + ['subject' => $decision->public_id];
    $current = $version->number === $versions->first();
@endphp

@section('structure-actions')
    <x-ui.button :href="route('calendar.minutes.index', $routeKeys + \Illuminate\Support\Arr::except($filters, ['page']))"
        variant="secondary" icon="arrow-left">Voltar à ata</x-ui.button>
    @if($current)
        <x-ui.button :href="route('calendar.minutes.edit', $decisionRoute + $filters)" icon="text">Revisar decisão</x-ui.button>
    @endif
@endsection

@section('structure-content')
    @if($versions->count() > 1)
        <section class="panel" aria-label="Histórico da decisão">
            <form method="GET" action="{{ route('calendar.minutes.show', $decisionRoute) }}" class="structure-context-form">
                @foreach(\Illuminate\Support\Arr::only($filters, ['region', 'month', 'calendar']) as $field => $value)
                    <input type="hidden" name="{{ $field }}" value="{{ $value }}">
                @endforeach
                <x-ui.select name="version" label="Versão da decisão" icon="clock">
                    @foreach($versions as $number)
                        <option value="{{ $number }}" @selected($version->number === $number)>Versão {{ $number }}{{ $number === $versions->first() ? ' · Vigente' : '' }}</option>
                    @endforeach
                </x-ui.select>
                <x-ui.button type="submit" variant="secondary" icon="book">Abrir versão</x-ui.button>
            </form>
        </section>
    @endif
    <article class="panel structure-record structure-create-page">
        <x-ui.form-header :title="$version->title" icon="book" />
        <p>Versão {{ $version->number }}{{ $current ? ' · Vigente' : ' · Anterior' }}
            · {{ $version->published_at->setTimezone($date->event->timezone)->format('d/m/Y \à\s H:i') }}</p>
        <div class="announcement-message">{{ $version->body }}</div>
    </article>
    <section class="structure-records" aria-label="Ciências desta versão">
        @foreach($obligations as $obligation)
            @php($delivery = $obligation->participants->first()?->delivery)
            <article class="panel structure-record">
                <h2>{{ $obligation->staff->name }}</h2>
                <div><x-ui.badge :tone="$obligation->confirmation ? 'success' : 'warning'" dot>
                    {{ $obligation->confirmation ? 'Ciência confirmada' : ($current ? 'Ciência pendente' : 'Versão encerrada sem ciência') }}
                </x-ui.badge></div>
                @if($obligation->confirmation)
                    <p>Confirmada em {{ $obligation->confirmation->confirmed_at->setTimezone($date->event->timezone)->format('d/m/Y \à\s H:i') }}</p>
                @elseif($delivery?->opened_at)
                    <p>Leitura aberta em {{ $delivery->opened_at->setTimezone($date->event->timezone)->format('d/m/Y \à\s H:i') }}</p>
                @elseif($delivery?->delivered_at)
                    <p>Disponível no sininho do colaborador.</p>
                @elseif($current)
                    <p>{{ $delivery?->suppressed_at ? 'O vínculo da entrega foi encerrado.' : 'Envio pendente.' }}</p>
                @endif
            </article>
        @endforeach
    </section>
    @include('enrollment.partials.pagination', ['pages' => $obligations])
@endsection
