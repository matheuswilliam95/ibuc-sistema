@extends('layouts.structure', ['focusRegionalSelection' => true])
@section('structure-description', 'Escolha uma visualização e selecione um dia para consultar eventos e feriados.')

@section('structure-actions')
    <div class="calendar-header-actions">
        @if($canPublish)
            <x-ui.button :href="route('calendar.create', $filters)" icon="plus">Novo evento</x-ui.button>
            <x-ui.button :href="route('calendar.publications.index', $filters)" variant="secondary" icon="list">Meus eventos</x-ui.button>
        @endif
        @if($currentContext->kind === 'family')
            <x-ui.button :href="route('calendar.registrations.index', $filters)" variant="secondary" icon="list">Minhas inscrições</x-ui.button>
        @endif
        @if($canFollowUp)
            <x-ui.button :href="route('calendar.followups.index', $filters)" variant="secondary" icon="message">Acompanhamento de faltas</x-ui.button>
        @endif
        @if($canComplement)
            <x-ui.button :href="route('calendar.complements.index', $filters)" variant="secondary" icon="pin">Orientações locais</x-ui.button>
        @endif
        @if($canReview)
            <x-ui.button :href="route('calendar.pastoral.index', $filters)" variant="secondary" icon="check">Aprovações pastorais</x-ui.button>
        @endif
        @if($canConfigure)
            <x-ui.button :href="route('calendar.pastoral.settings', $filters)" variant="secondary" icon="sliders">Configurar aprovação</x-ui.button>
        @endif
    </div>
@endsection

@section('structure-content')
    @if($scopes)
        @php
            $periodFilters = \Illuminate\Support\Arr::except($filters, ['day', 'page']);
            $dayKey = $day?->toDateString();
            $todayKey = $today->toDateString();
        @endphp
        @include('calendar.partials.period-controls')

        @if($day)
            <section class="panel calendar-day-panel" id="agenda-dia" tabindex="-1" aria-labelledby="agenda-day-title">
                <header class="calendar-day-heading">
                    <h2 id="agenda-day-title"><time datetime="{{ $dayKey }}">{{ \Illuminate\Support\Str::ucfirst($day->locale('pt_BR')->translatedFormat('l, j \d\e F \d\e Y')) }}</time></h2>
                    <div class="calendar-day-actions">
                        @if($canPublish)
                            <x-ui.button :href="route('calendar.create', $filters)" icon="plus">Novo evento nesta data</x-ui.button>
                        @endif
                        <x-ui.button :href="route('calendar.index', $periodFilters).'#agenda-data-'.$dayKey" variant="secondary" icon="calendar">Voltar ao calendário</x-ui.button>
                    </div>
                </header>
                @if(isset($holidaysByDay[$dayKey]))
                    <div class="calendar-holiday-group">
                        <h3>Feriados nesta data</h3>
                        @include('calendar.partials.holiday-items', ['dayHolidays' => $holidaysByDay[$dayKey]])
                    </div>
                @endif
                @forelse($events->flatten(1) as $date)
                    @include('calendar.partials.event-card')
                @empty
                    <p>Nenhum evento nesta data.</p>
                @endforelse
            </section>
        @endif

        <div @class(['calendar-months', 'calendar-months--compact' => $period->mode !== 'monthly']) aria-labelledby="agenda-period">
            @foreach($period->months() as $calendarMonth)
                @include('calendar.partials.period-month')
            @endforeach
        </div>

        @if(!$day && $period->mode === 'monthly')
            @if($holidaysByDay)
                <section class="panel calendar-holiday-panel" aria-labelledby="agenda-holidays-title">
                    <h2 id="agenda-holidays-title">Feriados do mês</h2>
                    @foreach($holidaysByDay as $holidayDate => $dayHolidays)
                        <div class="calendar-holiday-group">
                            <h3>
                                <a class="text-link" href="{{ route('calendar.index', ['day' => $holidayDate] + $periodFilters) }}#agenda-dia">
                                    <time datetime="{{ $holidayDate }}">{{ \Carbon\CarbonImmutable::parse($holidayDate)->locale('pt_BR')->translatedFormat('d \d\e F') }}</time>
                                </a>
                            </h3>
                            @include('calendar.partials.holiday-items')
                        </div>
                    @endforeach
                </section>
            @endif
            @forelse($events as $eventDay => $dayEvents)
                <section class="calendar-event-list" id="agenda-{{ $eventDay }}" aria-labelledby="date-{{ $eventDay }}">
                    <h2 id="date-{{ $eventDay }}">{{ \Carbon\CarbonImmutable::parse($eventDay, $timezone)->locale('pt_BR')->translatedFormat('d \d\e F') }}</h2>
                    @foreach($dayEvents as $date)
                        @include('calendar.partials.event-card')
                    @endforeach
                </section>
            @empty
                <p class="panel structure-empty">Nenhum evento neste mês e nesta agenda.</p>
            @endforelse
        @endif
    @else
        <div class="panel structure-empty"><p>Nenhuma turma vigente neste contexto.</p></div>
    @endif
@endsection
