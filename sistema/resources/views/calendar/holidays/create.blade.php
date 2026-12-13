@extends('layouts.structure', ['focusRegionalSelection' => true, 'isStructureForm' => true])
@section('structure-description', 'Adicione uma cidade aos feriados de '.$holidayRegion->name.'.')
@section('structure-actions')
    <x-ui.button :href="route('calendar.holidays.index', $filters)" icon="arrow-left" variant="secondary">Voltar</x-ui.button>
@endsection

@section('structure-content')
    <section class="panel structure-create" aria-labelledby="holiday-municipality-title">
        <x-ui.form-header title="Município dos feriados" icon="pin" id="holiday-municipality-title" />
        @if($available === null)
            <x-ui.alert tone="warning" title="IBGE temporariamente indisponível">Atualize a página para tentar novamente.</x-ui.alert>
        @elseif($available)
            <form method="POST" action="{{ route('calendar.holidays.store', $filters) }}" class="structure-form"
                aria-label="Vincular município" data-municipality-picker>
                @csrf
                <fieldset>
                    <div data-municipality-select>
                        <x-ui.select name="ibge_code" label="Município" icon="pin" :error="$errors->first('ibge_code')" required>
                            <option value="">Selecione o município</option>
                            @foreach($available as $code => $municipality)
                                <option value="{{ $code }}" @selected(old('ibge_code') == $code)>{{ $municipality['name'] }} · {{ $municipality['uf'] }}</option>
                            @endforeach
                        </x-ui.select>
                    </div>
                    <div data-municipality-search hidden>
                        <x-ui.input name="municipality_query" id="municipality-query" label="Buscar município" icon="search"
                            placeholder="Ex.: Timóteo ou São Domingos GO"
                            hint="Digite pelo menos duas letras. Você também pode incluir a UF."
                            :error="$errors->first('ibge_code')" maxlength="125" autocomplete="off"
                            role="combobox" aria-autocomplete="list" aria-controls="municipality-options" aria-expanded="false" />
                        <ul id="municipality-options" class="calendar-municipality-options" role="listbox"
                            aria-label="Municípios encontrados" hidden></ul>
                        <p class="field__message calendar-municipality-status" role="status"></p>
                    </div>
                    <x-ui.button type="submit" icon="plus">Vincular município</x-ui.button>
                </fieldset>
            </form>
        @else
            <p>Todos os municípios já estão vinculados à regional.</p>
        @endif
    </section>
@endsection
