@extends('layouts.structure')
@section('structure-description', $member->user->name.' · '.\App\Access\RoleCatalog::LABELS[$member->role])

@section('structure-content')
    <article class="panel structure-create-page">
        <x-ui.form-header title="Contato operacional" icon="phone" />
        <form method="POST" action="{{ route('profiles.collaborators.update', ['assignment' => $member->id] + $filters) }}" class="structure-form">
            @csrf
            @method('PATCH')
            <fieldset>
                <x-ui.input name="preferred_name" label="Nome de preferência" icon="user" maxlength="120" autocomplete="off"
                    :value="old('preferred_name', $profile?->preferred_name)" :error="$errors->first('preferred_name')" optional />
                <x-ui.input name="phone" label="Telefone de contato" type="tel" maxlength="24" autocomplete="off"
                    :value="old('phone', $profile?->phone)" :error="$errors->first('phone')" optional />
                <div class="account-actions">
                    <x-ui.button type="submit" icon="check">Salvar contato</x-ui.button>
                    <x-ui.button :href="route('profiles.collaborators.show', ['assignment' => $member->id] + $filters)" variant="secondary" icon="arrow-left">Cancelar e voltar</x-ui.button>
                </div>
            </fieldset>
        </form>
    </article>
@endsection
