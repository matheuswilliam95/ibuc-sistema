@extends('layouts.structure', ['showRegionalSelection' => false, 'isStructureForm' => true])
@section('structure-description', $person->name.($unit ? ' · '.$unit->name : ($region ? ' · '.$region->name : '')))

@section('structure-actions')
    <x-ui.button :href="route('team.show', ['account' => $person->id] + $filters)" variant="secondary" icon="arrow-left">Voltar à ficha</x-ui.button>
@endsection

@section('structure-content')
    @if(!$unit && $managementAreas !== [] && $units->isNotEmpty())
        <form action="{{ route('team.functions.create', ['account' => $person->id]) }}" method="GET" class="panel structure-record team-filters">
            @foreach(\Illuminate\Support\Arr::only($filters, ['region', 'q', 'page']) as $key => $value)
                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
            @endforeach
            <x-ui.select name="unit" label="Núcleo para a designação" required>
                <option value="">Selecione o núcleo</option>
                @foreach($units as $item)
                    <option value="{{ $item->id }}">{{ $item->name }}</option>
                @endforeach
            </x-ui.select>
            <div class="structure-record-actions"><x-ui.button type="submit" variant="secondary" icon="building">Selecionar núcleo</x-ui.button></div>
        </form>
    @endif
    @if($areas !== [] || $roles !== [])
        <form action="{{ route('team.functions.create', ['account' => $person->id]) }}" method="GET" class="panel structure-record team-filters">
            @foreach($filters as $key => $value)
                <input type="hidden" name="{{ $key }}" value="{{ $value }}">
            @endforeach
            <x-ui.select name="function" label="Função" icon="users" :error="$errors->first('function')"
                :hint="$canContinue ? null : 'Todas as opções estão indisponíveis. Confira o motivo no seletor.'" required>
                <option value="">Selecione a função</option>
                @if($areas !== [])
                    <optgroup label="Designações do núcleo">
                        @foreach($areas as $value => $option)
                            <option value="{{ $value }}" @disabled($option['reason'] !== null)>{{ $option['label'] }}{{ $option['reason'] ? ' · '.$option['reason'] : '' }}</option>
                        @endforeach
                    </optgroup>
                @endif
                @if($roles !== [])
                    <optgroup label="Acessos do piloto">
                        @foreach($roles as $value => $option)
                            <option value="{{ $value }}" @disabled($option['reason'] !== null)>{{ $option['label'] }}{{ $option['reason'] ? ' · '.$option['reason'] : '' }}</option>
                        @endforeach
                    </optgroup>
                @endif
            </x-ui.select>
            <div class="structure-record-actions">
                <x-ui.button type="submit" icon="arrow-right" :disabled="!$canContinue">Continuar</x-ui.button>
                <x-ui.button :href="route('team.show', ['account' => $person->id] + $filters)" variant="secondary">Cancelar</x-ui.button>
            </div>
        </form>
    @elseif($unit || $managementAreas === [])
        <x-ui.alert tone="info" title="Funções disponíveis por contexto">
            As opções dependem das permissões do contexto ativo e do vínculo da pessoa com o núcleo. Para designações do quadro, use um contexto da Direção autorizada.
        </x-ui.alert>
        <div class="structure-record-actions">
            <x-ui.button :href="route('access.contexts')" variant="secondary" icon="users">Trocar contexto</x-ui.button>
        </div>
    @endif
@endsection
