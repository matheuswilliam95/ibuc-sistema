@extends('layouts.structure', ['showRegionalSelection' => false, 'isStructureForm' => true])
@section('structure-description', 'Digitalize o documento após a assinatura em papel.')

@section('structure-actions')
    <x-ui.button :href="route('waitlist.entries.sheet', ['entry' => $entry->id] + $listRoute)" variant="secondary" icon="book">Imprimir ficha preenchida</x-ui.button>
    <x-ui.button :href="route('waitlist.entries.show', ['entry' => $entry->id] + $listRoute)" variant="secondary" icon="arrow-left">Voltar à solicitação</x-ui.button>
@endsection

@section('structure-content')
    <article class="panel structure-record">
        <x-ui.form-header :title="$details['child_name']" icon="user" />
        <dl class="structure-details structure-record-details">
            <div><dt>Turma</dt><dd>{{ $entry->preparedClassroom->name }}</dd></div>
            <div><dt>Oferta</dt><dd>{{ $entry->preparedClassroom->offering->name }}</dd></div>
            <div><dt>Responsável informado</dt><dd>{{ $details['guardian_name'] }}</dd></div>
        </dl>
        <x-ui.button :href="route('waitlist.entries.enroll.form', ['entry' => $entry->id] + $listRoute)" variant="secondary" icon="users">Revisar turma e cadastro</x-ui.button>
    </article>

    <article class="panel structure-create-page">
        <x-ui.form-header title="Documento assinado em papel" icon="book" />
        <form method="POST" action="{{ route('waitlist.entries.enroll', ['entry' => $entry->id] + $listRoute) }}" enctype="multipart/form-data" class="structure-form">
            @csrf
            <input type="hidden" name="preparation_version" value="{{ $entry->preparation_version }}">
            <fieldset>
                @foreach(['classroom_id', 'person_id', 'preparation_version'] as $field)
                    @error($field)<x-ui.alert tone="warning">{{ $message }}</x-ui.alert>@enderror
                @endforeach
                <p>Confira o aluno, a turma e a referência da ficha impressa. A referência desta preparação é Solicitação {{ $entry->id }} · Preparação {{ $entry->preparation_version }}.</p>
                <x-ui.input type="file" name="file" label="Digitalização assinada" icon="book" :error="$errors->first('file')"
                    hint="PDF, JPG ou PNG de até 10 MB. Para várias páginas, envie um único PDF." accept="application/pdf,image/jpeg,image/png" required />
                <x-ui.switch name="confirmed" value="1" label="Conferi o vínculo do responsável e a assinatura em papel no documento digitalizado"
                    :aria-invalid="$errors->has('confirmed') ? 'true' : null" :aria-describedby="$errors->has('confirmed') ? 'confirmed-error' : null" required />
                @error('confirmed')<p id="confirmed-error" class="field__message field__message--error">{{ $message }}</p>@enderror
                <div class="account-actions">
                    <x-ui.button type="submit" icon="check">Registrar assinatura e efetivar</x-ui.button>
                </div>
            </fieldset>
        </form>
    </article>
@endsection
