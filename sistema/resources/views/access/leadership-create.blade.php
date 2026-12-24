@extends('layouts.structure', ['isStructureForm' => true, 'focusRegionalSelection' => true])
@section('structure-description', $initial ? 'Administração global' : 'Direção regional · '.$region->name)

@section('structure-content')
    @php($timezone = $initial ? 'America/Sao_Paulo' : $region->timezone)
    <form method="POST" action="{{ route('access.leadership.store', ['kind' => $kind, 'region' => $region?->id]) }}" class="structure-form structure-create-record">
        @csrf
        <input type="hidden" name="request_key" value="{{ old('request_key', $requestKey) }}">
        <section class="panel">
            <x-ui.form-header title="Pessoa indicada" icon="user" />
            <fieldset>
                <x-ui.input name="name" label="Nome completo" maxlength="120" :value="old('name')" :error="$errors->first('name')" required />
                <x-ui.input name="email" type="email" label="E-mail individual" maxlength="254" :error="$errors->first('email')" autocomplete="off" required />
                <p class="structure-form-hint">A custódia entrega o código ao e-mail informado. A pessoa aceita o convite antes da aprovação.
                    @if($initial)
                        A conta de Administração global também precisa configurar o autenticador.
                    @endif
                </p>
            </fieldset>
        </section>
        <section class="panel">
            <x-ui.form-header title="Vigência e motivo" icon="calendar" />
            <fieldset>
                <div class="structure-form-row">
                    <x-ui.input name="starts_at" label="Início" type="datetime-local"
                        :value="old('starts_at', now()->setTimezone($timezone)->format('Y-m-d\TH:i'))" :error="$errors->first('starts_at')" required />
                    <x-ui.input name="ends_at" label="Término" type="datetime-local" :value="old('ends_at')" :error="$errors->first('ends_at')" optional />
                </div>
                <x-ui.textarea name="reason" label="Motivo da nomeação" maxlength="500" :value="old('reason')" :error="$errors->first('reason')" required />
                <p class="structure-form-hint">{{ $initial ? 'A ativação da segunda conta requer a autorização institucional registrada pela custódia.' : 'Outra conta de Administração global confere e aprova a nomeação.' }}</p>
            </fieldset>
        </section>
        <div class="structure-record-actions">
            <x-ui.button type="submit" icon="check">Registrar solicitação</x-ui.button>
            <x-ui.button :href="route($initial ? 'access.assignments' : 'structure.regions.show', ['region' => $region?->id])" variant="secondary" icon="arrow-left">Cancelar e voltar</x-ui.button>
        </div>
    </form>
@endsection
