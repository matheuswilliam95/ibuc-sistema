@extends('layouts.structure', ['isStructureForm' => true])
@section('structure-description', $designation->area->label().' · '.$unit->name)

@section('structure-content')
    <form method="POST" action="{{ route('responsibilities.end', $recordRoute) }}" class="panel structure-record structure-create-page">
        @csrf
        <x-ui.form-header :title="$designation->members->map->displayName()->implode(' e ')" icon="users" />
        <p>O encerramento é imediato para as atribuições desta designação. Depois de confirmar, você poderá registrar a nova composição.</p>
        <x-ui.textarea name="end_reason" label="Motivo do encerramento" :value="old('end_reason')" :error="$errors->first('end_reason')" maxlength="250" required />
        <div class="structure-record-actions">
            <x-ui.button type="submit" variant="danger" icon="check">Confirmar encerramento</x-ui.button>
            <x-ui.button :href="route('responsibilities.show', $recordRoute)" variant="secondary" icon="arrow-left">Cancelar e voltar</x-ui.button>
        </div>
    </form>
@endsection
