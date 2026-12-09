@extends('layouts.structure')
@section('structure-description', 'Acrescente orientações do seu núcleo aos eventos globais e regionais.')

@section('structure-actions')
    <x-ui.button :href="route('calendar.index', $filters)" variant="secondary" icon="arrow-left">Voltar à agenda</x-ui.button>
@endsection

@section('structure-content')
    <section class="panel structure-record">
        <h2>{{ $unit->name }} · {{ \Illuminate\Support\Str::ucfirst($month->locale('pt_BR')->translatedFormat('F \d\e Y')) }}</h2>
        @include('calendar.partials.month-navigation', ['monthRoute' => 'calendar.complements.index'])
    </section>
    <div class="structure-records">
        @forelse($events as $item)
            <article class="panel structure-record">
                @if($latest = $item->complements->first())
                    <div><x-ui.badge :tone="$latest->status->tone()">{{ $latest->status->label() }}</x-ui.badge></div>
                @endif
                <h2>{{ $item->title }}</h2>
                <p>{{ $item->scope_label }} · {{ $item->audience->label() }}</p>
                @php($firstDate = \Carbon\CarbonImmutable::parse($item->first_date))
                <time class="announcement-time" datetime="{{ $firstDate->toIso8601String() }}">
                    {{ $firstDate->setTimezone($unit->region->timezone)->format('d/m/Y \à\s H:i') }}
                </time>
                <div><x-ui.button :href="route('calendar.complements.create', ['event' => $item->public_id, 'page' => $events->currentPage()] + $filters)"
                    variant="secondary" icon="pin">{{ $latest ? 'Acompanhar orientação' : 'Acrescentar orientação' }}</x-ui.button></div>
            </article>
        @empty
            <div class="panel structure-empty"><p>Nenhum evento global ou regional neste mês.</p></div>
        @endforelse
    </div>
    @include('enrollment.partials.pagination', ['pages' => $events])
@endsection
