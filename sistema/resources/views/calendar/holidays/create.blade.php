@extends('layouts.structure', ['focusRegionalSelection' => true, 'isStructureForm' => true])
@section('structure-description', 'Adicione uma cidade aos feriados de '.$holidayRegion->name.'.')
@section('structure-actions')
    <x-ui.button :href="route('calendar.holidays.index', $filters)" icon="arrow-left" variant="secondary">Voltar</x-ui.button>
@endsection

@section('structure-content')
    <section class="panel structure-create" aria-labelledby="holiday-municipality-title">
        <x-ui.form-header title="Município dos feriados" icon="pin" id="holiday-municipality-title" />
        <form class="structure-context-form" method="GET" action="{{ route('calendar.holidays.create') }}">
            @foreach($filters as $name => $value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endforeach
            <x-ui.select name="uf" label="Estado" icon="pin" :error="$errors->first('uf')" required>
                <option value="">Selecione o estado</option>
                @foreach(\App\Calendar\IbgeMunicipalities::STATES as $code => $name)
                    <option value="{{ $code }}" @selected($uf === $code)>{{ $name }} · {{ $code }}</option>
                @endforeach
            </x-ui.select>
            <x-ui.button type="submit" variant="secondary" icon="search">Carregar municípios</x-ui.button>
        </form>
        @if($municipalities === null)
            <x-ui.alert tone="warning" title="IBGE temporariamente indisponível">Use Carregar municípios para tentar novamente.</x-ui.alert>
        @elseif($available)
            <form method="POST" action="{{ route('calendar.holidays.store', $filters) }}" class="structure-form" aria-label="Vincular município">
                @csrf
                <input type="hidden" name="uf" value="{{ $uf }}">
                <fieldset>
                    <x-ui.select name="ibge_code" label="Município" icon="pin" :error="$errors->first('ibge_code')" required>
                        <option value="">Selecione o município</option>
                        @foreach($available as $code => $name)
                            <option value="{{ $code }}" @selected(old('ibge_code') == $code)>{{ $name }}</option>
                        @endforeach
                    </x-ui.select>
                    <x-ui.button type="submit" icon="plus">Vincular município</x-ui.button>
                </fieldset>
            </form>
        @elseif($uf)
            <p>Os municípios deste estado já estão vinculados à regional.</p>
        @endif
    </section>
@endsection
