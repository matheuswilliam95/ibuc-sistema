@extends('layouts.structure')
@section('structure-description', $date->title())

@section('structure-content')
    @if($assignments->isNotEmpty())
        <form class="panel structure-create-page structure-form" method="POST" action="{{ route('calendar.staff.invite', $routeKeys + $filters) }}">
            @csrf
            <x-ui.form-header title="Nova convocação" icon="users" />
            <fieldset>
                <x-ui.select name="assignment" label="Colaborador e atribuição" icon="users" :error="$errors->first('assignment')" required>
                    <option value="">Selecione um colaborador</option>
                    @foreach($assignments as $assignment)
                        <option value="{{ $assignment->id }}" @selected(is_scalar(old('assignment')) && (string) old('assignment') === (string) $assignment->id)>
                            {{ $assignment->user->name }} · {{ \App\Access\RoleCatalog::LABELS[$assignment->role] }}
                            {{ $assignment->localUnit ? ' · '.$assignment->localUnit->name : '' }}{{ $assignment->classroom ? ' · '.$assignment->classroom->name : '' }}
                        </option>
                    @endforeach
                </x-ui.select>
                <div class="account-actions">
                    <x-ui.button type="submit" icon="check">Registrar convocação</x-ui.button>
                    <x-ui.button :href="route('calendar.staff.index', $routeKeys + $filters)" variant="secondary" icon="arrow-left">Cancelar e voltar</x-ui.button>
                </div>
            </fieldset>
        </form>
    @else
        <div class="panel structure-record structure-create-page">
            <h2>Nenhum colaborador disponível</h2>
            <p>A lista mostra atribuições elegíveis de colaboradores que ainda não participam desta data.</p>
            <div><x-ui.button :href="route('calendar.staff.index', $routeKeys + $filters)" variant="secondary" icon="arrow-left">Voltar à equipe</x-ui.button></div>
        </div>
    @endif
@endsection
