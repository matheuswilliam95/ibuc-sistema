@extends('layouts.structure', ['focusRegionalSelection' => true, 'isStructureForm' => true])
@section('structure-description', $level->name.' · '.$region->name)

@section('structure-actions')
    <x-ui.button :href="$backUrl" variant="secondary" icon="arrow-left">Voltar ao currículo</x-ui.button>
@endsection

@section('structure-content')
    <form method="POST" action="{{ route('structure.levels.update', ['level' => $level->id, 'region' => $region->id, 'unit' => $filters['unit'] ?? null]) }}" class="structure-form structure-create-record">
        @csrf
        @method('PATCH')
        @include('structure.level-placement')

        <section class="panel structure-create" id="cadastro" aria-label="Formulário de edição">
            <x-ui.form-header :title="$parentLevel ? 'Dados do subnível' : 'Dados do nível'" icon="users" />
            <fieldset>
                @include('structure.level-fields')
                <div class="structure-record-actions">
                    <x-ui.button type="submit" icon="check">Salvar alterações</x-ui.button>
                    <x-ui.button :href="$backUrl" variant="secondary">Cancelar e voltar</x-ui.button>
                </div>
            </fieldset>
        </section>
    </form>
@endsection
