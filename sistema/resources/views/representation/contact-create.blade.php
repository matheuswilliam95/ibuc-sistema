@extends('layouts.structure')
@section('structure-description', 'Cadastre o contato para o atendimento '.$case->dependent_code.'.')
@section('structure-content')
    @php($parameters = ['case' => $case->id, 'region' => $region->id])
    <article class="panel structure-create-page">
        <x-ui.form-header title="Dados do contato" icon="user" />
        <form method="POST" action="{{ route('representation.review.contacts.store', $parameters) }}" class="structure-form">
            @csrf
            <fieldset>
                <x-ui.input name="name" label="Nome fictício do contato" maxlength="120" autocomplete="off"
                    :value="old('name')" :error="$errors->first('name')" required />
                <x-ui.select name="kind" label="Tipo de contato" icon="users" :error="$errors->first('kind')" required>
                    <option value="">Selecione o tipo</option>
                    <option value="emergency" @selected(old('kind') === 'emergency')>Contato de emergência</option>
                    <option value="pickup" @selected(old('kind') === 'pickup')>Pessoa autorizada a buscar</option>
                </x-ui.select>
                <label class="representation-choice">
                    <input type="checkbox" name="sponsor_confirmed" value="1" @checked(old('sponsor_confirmed'))
                        @if($errors->has('sponsor_confirmed')) aria-invalid="true" aria-describedby="sponsor-error" @endif>
                    <span>Para retirada, conferi a indicação feita pelo responsável.</span>
                </label>
                @if($errors->has('sponsor_confirmed'))
                    <p id="sponsor-error" class="field__message field__message--error">{{ $errors->first('sponsor_confirmed') }}</p>
                @endif
                <x-ui.input name="decision_reference" label="Referência fictícia da conferência" icon="hash" maxlength="40"
                    autocomplete="off" :value="old('decision_reference')" :error="$errors->first('decision_reference')"
                    hint="Use DEMO- seguido de letras, números ou hífens." required />
                @include('representation.partials.period', ['endHint' => 'Obrigatório para retirada. A autorização vence no início desta data.'])
                <div class="account-actions">
                    <x-ui.button type="submit" icon="check">Salvar contato</x-ui.button>
                    <x-ui.button :href="route('representation.review.show', $parameters)" variant="secondary">Cancelar e voltar</x-ui.button>
                </div>
            </fieldset>
        </form>
    </article>
@endsection
