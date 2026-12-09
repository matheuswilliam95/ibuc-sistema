@extends('layouts.structure')
@section('structure-description', $contact->mark->person->name.' · '.$contact->lesson->attendanceList->classroom->name)

@section('structure-content')
    <form class="panel structure-create-page structure-form" method="POST"
        action="{{ route('calendar.followups.store', ['contact' => $contact->id] + $filters) }}">
        @csrf
        <input type="hidden" name="request_key" value="{{ is_string(old('request_key')) ? old('request_key') : (string) \Illuminate\Support\Str::uuid() }}">
        <input type="hidden" name="revision" value="{{ $contact->revision() }}">
        <x-ui.form-header title="Resultado do acolhimento" icon="message" />
        <fieldset>
            <x-ui.select name="outcome" label="Resultado do contato" icon="list" :error="$errors->first('outcome')" required>
                <option value="">Selecione o resultado</option>
                @foreach(\App\Models\AbsenceContactAttempt::OUTCOMES as $value => $label)
                    <option value="{{ $value }}" @selected(old('outcome') === $value)>{{ $label }}</option>
                @endforeach
            </x-ui.select>
            <x-ui.input type="date" name="next_contact_on" label="Data do próximo contato" icon="calendar" :value="old('next_contact_on')"
                hint="Informe a data se agendou um retorno. Deixe o campo vazio ao concluir a tarefa."
                :error="$errors->first('next_contact_on')" />
            <x-ui.textarea name="note" label="Observação" icon="message" rows="3" maxlength="300" :optional="true"
                hint="Registre somente o necessário para o retorno. Evite diagnósticos e detalhes pessoais."
                :error="$errors->first('note')" />
            <div class="account-actions">
                <x-ui.button type="submit" icon="check">Salvar tentativa</x-ui.button>
                <x-ui.button :href="route('calendar.followups.show', ['contact' => $contact->id] + $filters)" variant="secondary" icon="arrow-left">Cancelar e voltar</x-ui.button>
            </div>
        </fieldset>
    </form>
@endsection
