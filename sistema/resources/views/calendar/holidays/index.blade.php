@extends('layouts.structure', ['focusRegionalSelection' => true])
@section('structure-description', 'Escolha as cidades cujos feriados estaduais e municipais aparecem na agenda da regional.')
@section('structure-actions')
    <x-ui.button :href="route('calendar.index', $filters)" icon="arrow-left" variant="secondary">Voltar à agenda</x-ui.button>
@endsection

@section('structure-content')
    @if($holidayRegion)
        <section class="panel" aria-label="Regional dos feriados">
            <form method="GET" action="{{ route('calendar.holidays.index') }}" class="structure-context-form structure-context--featured">
                @foreach(\Illuminate\Support\Arr::except($filters, ['holiday_region']) as $name => $value)
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endforeach
                <x-ui.select name="holiday_region" label="Regional dos feriados" icon="building">
                    @foreach($holidaySetupRegions as $item)
                        <option value="{{ $item->id }}" @selected($item->id === $holidayRegion->id)>{{ $item->name }}</option>
                    @endforeach
                </x-ui.select>
                @if($holidaySetupRegions->count() > 1)
                    <x-ui.button type="submit" variant="secondary" icon="arrow-right">Abrir regional</x-ui.button>
                @endif
            </form>
        </section>
        <section class="panel calendar-holiday-panel" aria-labelledby="calendar-cities-title">
            <header class="calendar-day-heading">
                <h2 id="calendar-cities-title">Municípios vinculados</h2>
                <x-ui.button :href="route('calendar.holidays.create', $filters)" icon="plus">Adicionar município</x-ui.button>
            </header>
            @if($municipalities->isEmpty())
                <p>Adicione as cidades onde a regional atua para incluir os feriados locais.</p>
            @else
                <ul class="calendar-holiday-list" role="list">
                    @foreach($municipalities as $municipality)
                        <li>
                            <x-ui.icon name="pin" :size="20" />
                            <div>
                                <strong>{{ $municipality->name }} · {{ $municipality->uf }}</strong>
                                <span class="calendar-holiday-note">IBGE {{ $municipality->ibge_code }}</span>
                            </div>
                            <form method="POST" action="{{ route('calendar.holidays.destroy', ['municipality' => $municipality->id] + $filters) }}">
                                @csrf
                                @method('DELETE')
                                <x-ui.button type="submit" variant="secondary" size="sm" icon="close"
                                    :aria-label="'Desvincular '.$municipality->name">Desvincular</x-ui.button>
                            </form>
                        </li>
                    @endforeach
                </ul>
            @endif
            <p class="calendar-holiday-note">A cobertura de datas municipais varia conforme a cidade. <a class="text-link" href="{{ config('calendar_holidays.data_source') }}">Fonte dos feriados</a></p>
        </section>
    @else
        <div class="panel structure-empty"><p>Cadastre uma regional para vincular municípios à agenda.</p></div>
    @endif
@endsection
