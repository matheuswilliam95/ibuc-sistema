@extends('layouts.structure')
@section('structure-description', 'Encaminhe um convite de uso único ao e-mail do adulto responsável.')
@section('structure-content')
    <article class="panel structure-create-page">
        <x-ui.form-header title="Destinatário e núcleo" icon="mail" />
        <form method="POST" action="{{ route('accounts.invitations.store', ['region' => $region->id]) }}" class="account-form">
            @csrf
            <x-ui.input name="email" type="email" label="E-mail de demonstração" placeholder="nome@example.invalid"
                autocomplete="off" maxlength="254" :value="old('email')" :error="$errors->first('email')" required />
            <x-ui.select name="local_unit_id" label="Núcleo" icon="building" :error="$errors->first('local_unit_id')" required>
                <option value="">Selecione o núcleo</option>
                @foreach($units as $unit)
                    <option value="{{ $unit->id }}" @selected((string) old('local_unit_id') === (string) $unit->id)>{{ $unit->name }} · {{ $unit->code }}</option>
                @endforeach
            </x-ui.select>
            <div class="account-actions">
                <x-ui.button type="submit" icon="mail">Emitir convite</x-ui.button>
                <x-ui.button :href="route('accounts.invitations', ['region' => $region->id])" variant="secondary">Cancelar e voltar</x-ui.button>
            </div>
        </form>
    </article>
@endsection
