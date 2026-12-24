@extends('treasury.layout')
@section('treasury-content')
    <form method="POST" action="{{ route($option->exists ? 'treasury.settings.update' : 'treasury.settings.store', ['kind' => $option->kind] + ($option->exists ? ['option' => $option->id] : [])) }}"
        class="panel structure-record treasury-form">
        @csrf
        @if($option->exists) @method('PUT') @endif
        <x-ui.input name="name" :label="'Nome da '.mb_strtolower(\App\Models\TreasuryOption::LABELS[$option->kind])"
            maxlength="120" :value="old('name', $option->name)" :error="$errors->first('name')" required />
        @if($option->exists)
            <x-ui.select name="active" label="Situação" :error="$errors->first('active')">
                <option value="1" @selected((bool) old('active', $option->active))>Ativa</option>
                <option value="0" @selected(!(bool) old('active', $option->active))>Inativa</option>
            </x-ui.select>
        @endif
        <div class="structure-record-actions">
            <x-ui.button type="submit" icon="check">Salvar configuração</x-ui.button>
            <x-ui.button :href="route('treasury.settings.index')" variant="ghost">Cancelar</x-ui.button>
        </div>
    </form>
@endsection
