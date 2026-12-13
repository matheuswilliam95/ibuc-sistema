@php
    $monthKey = $calendarMonth->format('Y-m');
    $monthLabel = \Illuminate\Support\Str::ucfirst($calendarMonth->locale('pt_BR')->translatedFormat('F \d\e Y'));
    $compact = $period->mode !== 'monthly';
@endphp

<section @class(['panel calendar-month', 'calendar-month--reference' => $compact && $calendarMonth->isSameMonth($period->month)])
    id="agenda-mes-{{ $monthKey }}" aria-label="{{ $monthLabel }}">
    @if($compact)
        <h3 class="calendar-month-title">
            <a href="{{ route('calendar.index', ['view' => 'monthly', 'month' => $monthKey] + $periodFilters) }}" aria-label="Abrir {{ mb_strtolower($monthLabel) }}">
                {{ $monthLabel }} <x-ui.icon name="arrow-up-right" :size="16" />
            </a>
        </h3>
    @endif
    <div class="calendar-weekdays" aria-hidden="true">
        @foreach(['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'] as $weekday)
            <span @class(['calendar-weekday--sunday' => $loop->first])>{{ $weekday }}</span>
        @endforeach
    </div>
    <div class="calendar-days">
        @for($blank = 0; $blank < $calendarMonth->dayOfWeek; $blank++)<span aria-hidden="true"></span>@endfor
        @for($number = 1; $number <= $calendarMonth->daysInMonth; $number++)
            @php
                $cellDay = $calendarMonth->day($number);
                $cellKey = $cellDay->toDateString();
                $count = $dayCounts[$cellKey] ?? 0;
                $cellHolidays = $holidaysByDay[$cellKey] ?? [];
                $cellLabel = \Illuminate\Support\Str::ucfirst($cellDay->locale('pt_BR')->translatedFormat('l, j \d\e F \d\e Y'));
            @endphp
            <a @class(['calendar-day', 'calendar-day--event' => $count > 0, 'calendar-day--sunday' => $cellDay->isSunday(),
                    'calendar-day--holiday' => $cellHolidays !== [], 'calendar-day--today' => $cellKey === $todayKey,
                    'calendar-day--selected' => $cellKey === $dayKey])
                id="agenda-data-{{ $cellKey }}" href="{{ route('calendar.index', ['day' => $cellKey] + $periodFilters) }}#agenda-dia"
                aria-label="{{ $cellLabel }}, {{ $count }} {{ $count === 1 ? 'evento' : 'eventos' }}{{ $cellHolidays ? ', feriado: '.implode(', ', array_unique(array_column($cellHolidays, 'name'))) : '' }}{{ $cellKey === $dayKey ? ', data selecionada' : '' }}"
                @if($cellKey === $todayKey) aria-current="date" @endif>
                <time datetime="{{ $cellKey }}">{{ $number }}</time>
                @if($count > 0)<small aria-hidden="true">{{ $count > 99 ? '99+' : $count }}</small>@endif
            </a>
        @endfor
    </div>
</section>
