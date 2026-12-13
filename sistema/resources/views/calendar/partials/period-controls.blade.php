@php
    $previous = $period->adjacentMonth(-1);
    $next = $period->adjacentMonth(1);
    $previousLabel = $period->mode === 'yearly' ? 'Ano anterior' : 'Mês anterior';
    $nextLabel = $period->mode === 'yearly' ? 'Próximo ano' : 'Próximo mês';
@endphp

<section class="panel calendar-toolbar" aria-label="Controles da agenda">
    <div class="calendar-toolbar-heading">
        <div>
            <h2 id="agenda-period">{{ $period->label() }}</h2>
            <p class="calendar-timezone">Horários em {{ $timezone }}</p>
        </div>
        <div class="calendar-toolbar-actions">
            <nav class="calendar-modes" aria-label="Visualização do calendário">
                @foreach(\App\Calendar\CalendarPeriod::MODES as $mode => $label)
                    <x-ui.button :href="route('calendar.index', ['view' => $mode] + $periodFilters)" size="sm"
                        :variant="$mode === $period->mode ? 'primary' : 'ghost'" :aria-current="$mode === $period->mode ? 'true' : null">{{ $label }}</x-ui.button>
                @endforeach
            </nav>
            <nav class="calendar-period-navigation" aria-label="Navegação do período">
                @if($previous)
                    <x-ui.button :href="route('calendar.index', ['month' => $previous] + $periodFilters)" variant="secondary" size="sm" icon="arrow-left"
                        :aria-label="$previousLabel" :title="$previousLabel" />
                @endif
                <x-ui.button :href="route('calendar.index', ['month' => $today->format('Y-m')] + $periodFilters)" variant="secondary" size="sm">Hoje</x-ui.button>
                @if($next)
                    <x-ui.button :href="route('calendar.index', ['month' => $next] + $periodFilters)" variant="secondary" size="sm" icon="arrow-right"
                        :aria-label="$nextLabel" :title="$nextLabel" />
                @endif
            </nav>
        </div>
    </div>

    <details class="calendar-filter-panel">
        <summary class="calendar-filter-toggle">
            <x-ui.icon name="sliders" :size="18" />
            <span>Filtros</span>
            <span class="calendar-filter-current">{{ $selectedScope?->label ?? 'Todas as turmas do contexto' }}</span>
            <x-ui.icon name="chevron-down" :size="16" />
        </summary>
        <form class="structure-context-form structure-context--featured calendar-filters" method="GET" action="{{ route('calendar.index') }}">
            <input type="hidden" name="view" value="{{ $period->mode }}">
            @if($region)<input type="hidden" name="region" value="{{ $region->id }}">@endif
            @if(isset($filters['holidays']))<input type="hidden" name="holidays" value="{{ $filters['holidays'] }}">@endif
            <x-ui.select name="calendar" label="Agenda" icon="calendar">
                @if($canSelectAll)<option value="all" @selected($selected === 'all')>Todas as turmas do contexto</option>@endif
                @foreach($scopes as $key => $scope)
                    <option value="{{ $key }}" @selected($selected === $key)>{{ $scope->label }}</option>
                @endforeach
            </x-ui.select>
            <x-ui.input name="month" type="month" label="Mês de referência" icon="calendar" :value="$period->month->format('Y-m')" min="1000-01" max="9999-12" required />
            @if($holidayRegions->isNotEmpty())
                <x-ui.select name="holiday_region" label="Feriados locais" icon="pin">
                    <option value="0" @selected($holidayRegionId === 0)>Apenas feriados nacionais</option>
                    @foreach($holidayRegions as $holidayRegion)
                        <option value="{{ $holidayRegion->id }}" @selected($holidayRegionId === $holidayRegion->id)>{{ $holidayRegion->name }}</option>
                    @endforeach
                </x-ui.select>
            @endif
            <x-ui.button type="submit" icon="search" variant="secondary">Consultar agenda</x-ui.button>
        </form>
    </details>

    <div class="calendar-holiday-toolbar">
        <div class="calendar-legend" aria-label="Legenda do calendário">
            <span><i class="calendar-legend-sunday" aria-hidden="true"></i> Domingo</span>
            @if($showHolidays)
                <span><i class="calendar-legend-holiday" aria-hidden="true"></i> Feriado</span>
            @endif
        </div>
        <div class="calendar-day-actions">
            <x-ui.button :href="route('calendar.index', ['holidays' => $showHolidays ? '0' : '1'] + $filters)"
                variant="secondary" size="sm" icon="calendar">{{ $showHolidays ? 'Ocultar feriados' : 'Mostrar feriados' }}</x-ui.button>
            @if($canManageHolidayMunicipalities)
                <x-ui.button :href="route('calendar.holidays.index', $filters)" variant="secondary" size="sm" icon="pin">Municípios dos feriados</x-ui.button>
            @endif
        </div>
    </div>
    @if($showHolidays && !$holidayCatalogReady)
        <p class="calendar-holiday-note">Aguardando a primeira atualização do catálogo de feriados.</p>
    @endif
</section>
