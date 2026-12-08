@extends('layouts.structure')
@section('structure-description', 'Atendimento '.$case->dependent_code.' · '.$unit->name)
@section('structure-content')
    @php($parameters = ['case' => $case->id, 'region' => $region->id])
    <article class="panel structure-create-page">
        <x-ui.form-header :title="$structurePageTitle" :icon="$operation === 'encerrar' ? 'lock' : 'alert'" />
        <form method="POST" action="{{ route('representation.review.action', $parameters + ['operation' => $operation] + array_intersect_key($target, ['contact' => true, 'dispute' => true])) }}" class="structure-form">
            @csrf
            <fieldset>
                @if($operation === 'contestar' && $case->status === 'approved')
                    <x-ui.select name="power" label="Poder em revisão" icon="lock" :error="$errors->first('power')" required>
                        <option value="">Selecione o poder</option>
                        @foreach($powers as $power)
                            <option value="{{ $power->value }}" @selected(old('power') === $power->value)>{{ $power->label() }}</option>
                        @endforeach
                    </x-ui.select>
                @elseif($operation === 'contestar')
                    <input type="hidden" name="power" value="review">
                    <p>Enquanto esta contestação estiver aberta, a decisão sobre o vínculo fica suspensa.</p>
                @elseif($operation === 'resolver' && $target['power'] !== 'review')
                    <p>{{ \App\Representation\FamilyPower::from($target['power'])->label() }}</p>
                    <x-ui.select name="outcome" label="Resultado da revisão" icon="check-circle" :error="$errors->first('outcome')" required>
                        <option value="">Selecione o resultado</option>
                        <option value="restored" @selected(old('outcome') === 'restored')>Restabelecer poder</option>
                        <option value="withdrawn" @selected(old('outcome') === 'withdrawn')>Encerrar poder</option>
                    </x-ui.select>
                @elseif($operation === 'encerrar')
                    <p>O vínculo de {{ $target['name'] }} será encerrado imediatamente. O registro da decisão permanece no histórico.</p>
                @endif
                <x-ui.input name="decision_reference" label="Referência fictícia" icon="hash" maxlength="40" autocomplete="off"
                    :value="old('decision_reference')" :error="$errors->first('decision_reference')"
                    hint="Use DEMO- seguido de letras, números ou hífens." required />
                <div class="account-actions">
                    <x-ui.button type="submit" :variant="$operation === 'encerrar' ? 'danger' : 'primary'" icon="check">{{ $structurePageTitle }}</x-ui.button>
                    <x-ui.button :href="route('representation.review.show', $parameters)" variant="secondary">Cancelar e voltar</x-ui.button>
                </div>
            </fieldset>
        </form>
    </article>
@endsection
