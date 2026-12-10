@extends('layouts.structure')
@section('structure-description', $date->title())

@section('structure-content')
    <form class="panel structure-create-page structure-form" method="POST" action="{{ route('calendar.staff.configure', $routeKeys + $filters) }}">
        @csrf
        <x-ui.form-header title="Inscrições nesta data" icon="sliders" />
        <fieldset>
            <x-ui.select name="enabled" label="Situação das inscrições" icon="users" :error="$errors->first('enabled')"
                hint="Colaboradores elegíveis podem se inscrever pelo próprio contexto até o início da ocorrência." required>
                <option value="0" @selected(!old('enabled', $date->staff_registration_enabled))>Fechadas</option>
                <option value="1" @selected(old('enabled', $date->staff_registration_enabled))>Abertas</option>
            </x-ui.select>
            <div class="account-actions">
                <x-ui.button type="submit" icon="check">Salvar configuração</x-ui.button>
                <x-ui.button :href="route('calendar.staff.index', $routeKeys + $filters)" variant="secondary" icon="arrow-left">Cancelar e voltar</x-ui.button>
            </div>
        </fieldset>
    </form>
@endsection
