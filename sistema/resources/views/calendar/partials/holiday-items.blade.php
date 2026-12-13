<ul class="calendar-holiday-list" role="list">
    @foreach($dayHolidays as $holiday)
        <li>
            <span class="calendar-holiday-dot" aria-hidden="true"></span>
            <div>
                <strong>{{ $holiday['name'] }}</strong>
                <span class="calendar-holiday-note">{{ $holiday['area'] }}</span>
            </div>
            @if($holiday['source'])
                <a class="text-link" href="{{ $holiday['source'] }}">Fonte oficial</a>
            @elseif(!$holiday['verified'])
                <x-ui.badge tone="warning">A confirmar</x-ui.badge>
            @endif
        </li>
    @endforeach
</ul>
