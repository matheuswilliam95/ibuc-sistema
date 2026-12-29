<form method="POST" action="{{ $action }}" enctype="multipart/form-data" class="structure-form">
    @csrf
    <input type="hidden" name="preparation_version" value="{{ $version }}">
    <fieldset @class(['waitlist-fields' => $illustrated ?? false])>
        @foreach(['classroom_id', 'person_id', 'preparation_version'] as $field)
            @error($field)<x-ui.alert tone="warning">{{ $message }}</x-ui.alert>@enderror
        @endforeach
        <p>Confira o aluno, a turma e a referência da ficha impressa. A referência desta preparação é {{ $reference }}.</p>
        <x-ui.input type="file" name="file" label="Digitalização assinada" icon="book" :error="$errors->first('file')"
            hint="PDF, JPG ou PNG de até 10 MB. Para várias páginas, envie um único PDF." accept="application/pdf,image/jpeg,image/png" required />
        <x-ui.switch id="confirmed" name="confirmed" value="1" label="Conferi o vínculo do responsável e a assinatura em papel no documento digitalizado"
            :aria-invalid="$errors->has('confirmed') ? 'true' : null" :aria-describedby="$errors->has('confirmed') ? 'confirmed-error' : null" required />
        @error('confirmed')<p id="confirmed-error" class="field__message field__message--error">{{ $message }}</p>@enderror
        <div class="account-actions">
            <x-ui.button type="submit" icon="check">Registrar assinatura e efetivar</x-ui.button>
        </div>
    </fieldset>
</form>
