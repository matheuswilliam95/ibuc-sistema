@extends('layouts.structure')
@section('structure-description', $item->name)

@section('structure-content')
    <form class="panel structure-create-page structure-form" method="POST" action="{{ route('calendar.pastoral.update', ['unit' => $item->id] + $filters) }}">
        @csrf
        <x-ui.form-header title="Aprovação pastoral" icon="check" />
        <fieldset>
            <x-ui.select name="requires_approval" label="Fluxo de publicação" icon="sliders" :error="$errors->first('requires_approval')" required>
                <option value="0" @selected((string) old('requires_approval', (int) ($setting?->requires_approval ?? false)) === '0')>Publicação direta</option>
                <option value="1" @selected((string) old('requires_approval', (int) ($setting?->requires_approval ?? false)) === '1')>Exigir aprovação pastoral</option>
            </x-ui.select>
            <x-ui.select name="approver_assignment_id" label="Pessoa designada para aprovar" icon="user"
                hint="Escolha uma direção local vigente para simular a aprovação pastoral neste núcleo."
                :error="$errors->first('approver_assignment_id')">
                <option value="">Selecione uma atribuição</option>
                @foreach($approvers as $approver)
                    <option value="{{ $approver->id }}" @selected((string) old('approver_assignment_id', $setting?->approver_assignment_id) === (string) $approver->id)>
                        {{ $approver->user->name }} · Direção local
                    </option>
                @endforeach
            </x-ui.select>
            <div class="account-actions">
                <x-ui.button type="submit" icon="check">Salvar configuração</x-ui.button>
                <x-ui.button :href="route('calendar.pastoral.settings', $filters)" variant="secondary" icon="arrow-left">Cancelar e voltar</x-ui.button>
            </div>
        </fieldset>
    </form>
@endsection
