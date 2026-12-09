@extends('layouts.structure')
@section('structure-description', 'Defina o destinatário e a atribuição que a direção vai conferir após o aceite.')

@section('structure-content')
    <form method="POST" action="{{ route('accounts.staff.store', $filters) }}" class="structure-form structure-page">
        @csrf
        <input type="hidden" name="request_key" value="{{ old('request_key', $requestKey) }}">
        <article class="panel structure-create-page">
            <x-ui.form-header title="Destinatário" icon="user" />
            <fieldset>
                <x-ui.input name="name" label="Nome do colaborador" :value="old('name')" :error="$errors->first('name')" maxlength="120" autocomplete="off" required />
                <x-ui.input name="email" label="E-mail do convite" type="email" :value="old('email')" :error="$errors->first('email')"
                    maxlength="254" autocomplete="off" hint="Use um endereço fictício terminado em @example.invalid." required />
            </fieldset>
        </article>
        <article class="panel structure-create-page">
            <x-ui.form-header title="Função e lotação" icon="building" />
            <fieldset>
                <x-ui.select name="role" label="Função" :error="$errors->first('role')" required>
                    <option value="">Selecione a função</option>
                    @foreach($roles as $role)
                        <option value="{{ $role }}" @selected(old('role') === $role)>{{ \App\Access\RoleCatalog::LABELS[$role] }}</option>
                    @endforeach
                </x-ui.select>
                <x-ui.select name="local_unit_id" label="Núcleo" icon="building" :error="$errors->first('local_unit_id')" required>
                    <option value="">Selecione o núcleo</option>
                    @foreach($units as $unit)
                        <option value="{{ $unit->id }}" @selected((int) old('local_unit_id', $units->count() === 1 ? $unit->id : 0) === $unit->id)>{{ $unit->name }}</option>
                    @endforeach
                </x-ui.select>
                <x-ui.select name="classroom_id" label="Turma" :error="$errors->first('classroom_id')" hint="Selecione a turma para coordenação, professor ou auxiliar.">
                    <option value="">Atuação no núcleo</option>
                    @foreach($classrooms as $classroom)
                        <option value="{{ $classroom->id }}" @selected((int) old('classroom_id') === $classroom->id)>{{ $classroom->localUnit->name }} · {{ $classroom->name }} · {{ $classroom->offering->name }}</option>
                    @endforeach
                </x-ui.select>
            </fieldset>
        </article>
        <article class="panel structure-create-page">
            <x-ui.form-header title="Vigência e substituição" icon="calendar" />
            <fieldset>
                <p>Horários no fuso da regional {{ $region->name }}.</p>
                <div class="structure-form-row">
                    <x-ui.input name="starts_at" label="Início da vigência" type="datetime-local" :value="old('starts_at')" :error="$errors->first('starts_at')" required />
                    <x-ui.input name="ends_at" label="Fim da vigência" type="datetime-local" :value="old('ends_at')" :error="$errors->first('ends_at')"
                        hint="Obrigatório para substituição." />
                </div>
                <x-ui.select name="replaces_assignment_id" label="Titular para substituição" icon="users" :error="$errors->first('replaces_assignment_id')"
                    hint="Escolha o titular da mesma função e local. As atribuições ficam registradas separadamente.">
                    <option value="">Atribuição regular</option>
                    @foreach($holders as $holder)
                        <option value="{{ $holder->id }}" @selected((int) old('replaces_assignment_id') === $holder->id)>{{ $holder->user->name }} · {{ \App\Access\RoleCatalog::LABELS[$holder->role] }} · {{ $holder->localUnit->name }}{{ $holder->classroom ? ' · '.$holder->classroom->name : '' }}</option>
                    @endforeach
                </x-ui.select>
            </fieldset>
        </article>
        <div class="structure-create-page account-actions">
            <x-ui.button type="submit" icon="mail">Enviar convite</x-ui.button>
            <x-ui.button :href="route('accounts.staff.index', $filters)" variant="secondary" icon="arrow-left">Cancelar e voltar</x-ui.button>
        </div>
    </form>
@endsection
