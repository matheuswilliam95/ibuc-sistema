@extends('layouts.structure', ['showRegionalSelection' => false, 'isStructureForm' => true])
@section('structure-description', $account ? 'Acrescente uma função à conta de '.$account->name.'.' : 'Cadastre um acesso individual com e-mail e senha inicial.')

@section('structure-actions')
    <x-ui.button :href="$teamBack ?? route('accounts.pilot.index', $filters)" variant="secondary" icon="arrow-left">{{ $teamBack ? 'Voltar à equipe' : 'Voltar às contas' }}</x-ui.button>
@endsection

@section('structure-content')
    @if(!$account)
        <x-ui.alert tone="info" title="Cadastro direto do piloto">
            A pessoa poderá entrar com as credenciais cadastradas, sem confirmar o e-mail nesta etapa. Ela pode atualizar seus dados de entrada em Minha conta.
        </x-ui.alert>
    @endif
    <form method="POST" action="{{ $account ? route('accounts.pilot.contexts.store', ['account' => $account->id] + $filters) : route('accounts.pilot.store', $filters) }}" class="structure-form" data-pilot-account-form>
        @csrf
        @unless($account)
            <article class="panel structure-create-page">
                <x-ui.form-header title="Dados da conta" icon="user" />
                <fieldset>
                    <x-ui.input name="name" label="Nome completo" :value="old('name')" :error="$errors->first('name')" autocomplete="off" maxlength="120" required />
                    <x-ui.input name="email" label="E-mail de acesso" type="email" autocomplete="off" maxlength="254"
                        hint="Informe um endereço individual. O recebimento de mensagens será confirmado quando a pessoa atualizar sua conta." :error="$errors->first('email')" required />
                    <x-ui.input name="password" label="Senha inicial" type="password" autocomplete="new-password" :minlength="\App\Accounts\AccountInput::MIN_PASSWORD_LENGTH" maxlength="72"
                        hint="Mínimo de 8 caracteres." :error="$errors->first('password')" reveal-password required />
                    <x-ui.input name="password_confirmation" label="Confirmar senha inicial" type="password" autocomplete="new-password" :minlength="\App\Accounts\AccountInput::MIN_PASSWORD_LENGTH" maxlength="72" reveal-password required />
                </fieldset>
            </article>
        @endunless
        <article class="panel structure-create-page">
            <x-ui.form-header title="Função e local de atuação" icon="building" />
            <fieldset>
                <x-ui.select name="role" label="Função" icon="users" :error="$errors->first('role')" required data-pilot-role>
                    <option value="">Selecione a função</option>
                    @foreach($roles as $role)
                        <option value="{{ $role }}" data-scope="{{ \App\Accounts\PilotAccounts::scopeFor($role) }}" @selected(old('role', $presetRole) === $role)>{{ \App\Accounts\PilotAccounts::LABELS[$role] }}</option>
                    @endforeach
                </x-ui.select>
                <div data-pilot-placement>
                    <x-ui.select name="scope_key" label="Local de atuação" icon="building" :error="$errors->first('scope_key')" data-pilot-scope>
                        <option value="">Selecione a regional, o núcleo ou a turma</option>
                        <optgroup label="Regionais" data-pilot-group="region">
                            @foreach($regions as $candidate)
                                <option value="region:{{ $candidate->id }}" data-scope="region" @selected(old('scope_key', $presetScope) === 'region:'.$candidate->id)>{{ $candidate->name }}</option>
                            @endforeach
                        </optgroup>
                        <optgroup label="Núcleos" data-pilot-group="unit">
                            @foreach($units as $unit)
                                <option value="unit:{{ $unit->id }}" data-scope="unit" @selected(old('scope_key', $presetScope) === 'unit:'.$unit->id)>{{ $unit->region->name }} · {{ $unit->name }}</option>
                            @endforeach
                        </optgroup>
                        <optgroup label="Turmas" data-pilot-group="classroom">
                            @foreach($classrooms as $classroom)
                                <option value="classroom:{{ $classroom->id }}" data-scope="classroom" @selected(old('scope_key', $presetScope) === 'classroom:'.$classroom->id)>{{ $classroom->region->name }} · {{ $classroom->localUnit->name }} · {{ $classroom->name }}</option>
                            @endforeach
                        </optgroup>
                    </x-ui.select>
                    <p data-pilot-no-scope hidden>Cadastre primeiro um local de atuação para a função escolhida.</p>
                </div>
                <p data-pilot-role-hint="global_admin" hidden>Este contexto global permite testar a administração durante o piloto.</p>
                <p data-pilot-role-hint="unit_team" hidden>Depois de cadastrar a conta, escolha-a em Responsáveis do núcleo para definir a área de atuação.</p>
                <p data-pilot-role-hint="family" hidden>A conta pode iniciar o pedido de representação no núcleo. A secretaria confere o vínculo com o dependente.</p>
            </fieldset>
        </article>
        <div class="structure-create-page account-actions">
            <x-ui.button type="submit" icon="check">{{ $account ? 'Liberar contexto' : 'Cadastrar conta' }}</x-ui.button>
            <x-ui.button :href="$teamBack ?? route('accounts.pilot.index', $filters)" variant="secondary" icon="arrow-left">Cancelar</x-ui.button>
        </div>
    </form>
@endsection
