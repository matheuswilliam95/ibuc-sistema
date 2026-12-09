@extends('layouts.structure')
@section('structure-description', 'Consulte os eventos da sua agenda e das agendas de origem.')

@section('structure-actions')
    @if($currentContext->kind === 'family')
        <x-ui.button :href="route('calendar.registrations.index', $filters)" variant="secondary" icon="list">Minhas inscrições</x-ui.button>
    @endif
    @if($canFollowUp)
        <x-ui.button :href="route('calendar.followups.index', $filters)" variant="secondary" icon="message">Acompanhamento de faltas</x-ui.button>
    @endif
    @if($canPublish)
        <x-ui.button :href="route('calendar.create', $filters)" icon="plus">Novo evento</x-ui.button>
        <x-ui.button :href="route('calendar.publications.index', $filters)" variant="secondary" icon="list">Meus eventos</x-ui.button>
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
@endsection

@section('structure-content')
    @if($scopes)
        <section class="panel" aria-label="Filtrar agenda">
            <form class="structure-context-form" method="GET" action="{{ route('calendar.index') }}">
                @if($region)<input type="hidden" name="region" value="{{ $region->id }}">@endif
                <x-ui.select name="calendar" label="Agenda" icon="calendar">
                    @if($canSelectAll)<option value="all" @selected($selected === 'all')>Todas as turmas do contexto</option>@endif
                    @foreach($scopes as $key => $scope)
                        <option value="{{ $key }}" @selected($selected === $key)>{{ $scope->label }}</option>
                    @endforeach
                </x-ui.select>
                <x-ui.input name="month" type="month" label="Mês" icon="calendar" :value="$month->format('Y-m')" required />
                <x-ui.button type="submit" icon="search" variant="secondary">Consultar agenda</x-ui.button>
            </form>
        </section>

        <section class="panel structure-record" aria-labelledby="agenda-month">
            <h2 id="agenda-month">{{ \Illuminate\Support\Str::ucfirst($month->locale('pt_BR')->translatedFormat('F \d\e Y')) }}</h2>
            <p>Horários em {{ $timezone }}</p>
            @include('calendar.partials.month-navigation', ['monthRoute' => 'calendar.index'])
            <div class="calendar-weekdays" aria-hidden="true">
                @foreach(['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'] as $weekday)<span>{{ $weekday }}</span>@endforeach
            </div>
            <div class="calendar-days">
                @for($blank = 0; $blank < $month->dayOfWeek; $blank++)<span aria-hidden="true"></span>@endfor
                @for($number = 1; $number <= $month->daysInMonth; $number++)
                    @php($date = $month->day($number)->format('Y-m-d'))
                    @if($dayEvents = $events->get($date))
                        <a class="calendar-day calendar-day--event" href="#agenda-{{ $date }}"
                            aria-label="{{ $month->day($number)->format('d/m/Y') }}, {{ $dayEvents->count() }} {{ $dayEvents->count() === 1 ? 'evento' : 'eventos' }}">
                            {{ $number }} <small>{{ $dayEvents->count() }}</small>
                        </a>
                    @else
                        <span class="calendar-day">{{ $number }}</span>
                    @endif
                @endfor
            </div>
        </section>

        @forelse($events as $day => $dayEvents)
            <section class="structure-page calendar-date-section" id="agenda-{{ $day }}" tabindex="-1" aria-labelledby="date-{{ $day }}">
                <h2 id="date-{{ $day }}">{{ \Carbon\CarbonImmutable::parse($day, $timezone)->locale('pt_BR')->translatedFormat('d \d\e F') }}</h2>
                <div class="structure-records">
                    @foreach($dayEvents as $date)
                        @php($item = $date->event)
                        <article class="panel structure-record">
                            <div class="structure-record-actions">
                                <x-ui.badge :tone="$item->mandatory ? 'warning' : 'neutral'">{{ $item->mandatory ? 'Obrigatório' : 'Facultativo' }}</x-ui.badge>
                                @if($date->isCancelled())
                                    <x-ui.badge tone="danger" dot>Cancelado</x-ui.badge>
                                @else
                                    <x-ui.badge tone="info">{{ $item->audience->label() }}</x-ui.badge>
                                @endif
                            </div>
                            <h3>{{ $date->title() }}</h3>
                            <p>{{ $item->scope_label }}@if($item->series) · {{ $item->series->frequency->label() }}@endif</p>
                            <time class="announcement-time" datetime="{{ $date->starts_at->toIso8601String() }}">
                                {{ $date->starts_at->setTimezone($timezone)->format('d/m/Y \à\s H:i') }}
                            </time>
                            <div><x-ui.button :href="route('calendar.occurrences.show', ['event' => $item->public_id, 'occurrence' => $date->public_id] + $filters)"
                                variant="secondary" icon="arrow-right">Abrir evento</x-ui.button></div>
                        </article>
                    @endforeach
                </div>
            </section>
        @empty
            <div class="panel structure-empty"><p>Nenhum evento neste mês e nesta agenda.</p></div>
        @endforelse
    @else
        <div class="panel structure-empty"><p>Nenhuma turma vigente neste contexto.</p></div>
    @endif
@endsection
