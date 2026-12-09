@extends('layouts.structure')
@section('structure-description', $item->scope_label)

@section('structure-content')
    @php
        $returnFilters = \Illuminate\Support\Arr::except($filters, ['from']);
        $keys = ['event' => $item->public_id, 'occurrence' => $date->public_id];
    @endphp
    <section class="panel structure-record structure-create-page">
        <x-ui.form-header title="Situação das inscrições" icon="list" />
        @include('calendar.registrations.date', ['timezone' => $item->timezone])
        @if($date->isCancelled())<div><x-ui.badge tone="danger" dot>Ocorrência cancelada</x-ui.badge></div>@endif
        <dl class="structure-details">
            @if($fromPublication || $registrations === null)
                <div><dt>Vagas da ocorrência</dt><dd>{{ $window->capacity }}</dd></div>
            @endif
            @foreach(\App\Calendar\RegistrationStatus::cases() as $state)
                <div><dt>{{ $state->label() }}</dt><dd>{{ $counts->get($state->value, 0) }}</dd></div>
            @endforeach
        </dl>
        @if($fromPublication && $date->canChange())
            <div><x-ui.button :href="route('calendar.registrations.settings', $keys + $returnFilters)" variant="secondary" icon="sliders">Configurar inscrições</x-ui.button></div>
        @endif
    </section>

    @if($registrations !== null)
        <div class="structure-records">
            @forelse($registrations as $entry)
                <article class="panel structure-record">
                    <div><x-ui.badge :tone="$entry->status->tone()" dot>{{ $entry->status->label() }}</x-ui.badge></div>
                    <h2>{{ $entry->dependent->name }}</h2>
                    <p>{{ $entry->classroom->name }}</p>
                </article>
            @empty
                <div class="panel structure-empty"><p>Nenhuma inscrição disponível no seu escopo.</p></div>
            @endforelse
        </div>
        @include('enrollment.partials.pagination', ['pages' => $registrations])
    @endif
    <div class="structure-create-page">
        <x-ui.button :href="$fromPublication ? route('calendar.publications.show', ['event' => $item->public_id] + $returnFilters)
            : route('calendar.occurrences.show', $keys + \Illuminate\Support\Arr::except($returnFilters, ['dates']))"
            variant="secondary" icon="arrow-left">{{ $fromPublication ? 'Voltar às datas' : 'Voltar ao evento' }}</x-ui.button>
    </div>
@endsection
