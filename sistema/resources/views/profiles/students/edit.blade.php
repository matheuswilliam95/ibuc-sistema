@extends('layouts.structure')
@section('structure-description', $student->name.' · '.$unit->name)

@section('structure-content')
    <form method="POST" action="{{ route('profiles.students.update', ['person' => $student->id] + $filters) }}" class="structure-form structure-page">
        @csrf
        @method('PATCH')
        <article class="panel structure-create-page">
            <x-ui.form-header title="Dados cadastrais" icon="user" />
            <fieldset>
                <x-ui.input name="birth_date" type="date" label="Data de nascimento" :value="old('birth_date', $profile?->birth_date)"
                    :error="$errors->first('birth_date')" :max="now($unit->region->timezone)->toDateString()" optional />
                <div class="structure-form-row">
                    <x-ui.input name="city" label="Cidade" icon="pin" maxlength="120" :value="old('city', $profile?->city)" :error="$errors->first('city')" />
                    <x-ui.select name="state" label="UF" icon="pin" :error="$errors->first('state')">
                        <option value="">Selecione a UF</option>
                        @foreach(explode(' ', 'AC AL AP AM BA CE DF ES GO MA MT MS MG PA PB PR PE PI RJ RN RS RO RR SC SP SE TO') as $state)
                            <option value="{{ $state }}" @selected(old('state', $profile?->state) === $state)>{{ $state }}</option>
                        @endforeach
                    </x-ui.select>
                </div>
            </fieldset>
        </article>
        <article class="panel structure-create-page">
            <x-ui.form-header title="Contatos dos responsáveis" icon="phone" />
            <fieldset id="phones">
                @forelse($guardians as $guardian)
                    <x-ui.input :name="'phones['.$guardian->id.']'" :id="'phones.'.$guardian->id" type="tel" :label="'Telefone de '.$guardian->guardian->name"
                        maxlength="24" autocomplete="off" :value="old('phones.'.$guardian->id, $contacts->get($guardian->id)?->phone)"
                        :error="$errors->first('phones.'.$guardian->id)" optional />
                @empty
                    <p>Os contatos ficam disponíveis após a conferência do vínculo.</p>
                @endforelse
            </fieldset>
        </article>
        <div class="structure-create-page account-actions">
            <x-ui.button type="submit" icon="check">Salvar perfil</x-ui.button>
            <x-ui.button :href="route('profiles.students.show', ['person' => $student->id] + $filters)" variant="secondary" icon="arrow-left">Cancelar e voltar</x-ui.button>
        </div>
    </form>
@endsection
