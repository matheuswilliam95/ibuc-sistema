@php($note = $document ?? null)
<div class="treasury-grid">
    <x-ui.select name="kind" label="Tipo de documento" :error="$errors->first('kind')">
        <option value="">Selecione</option>
        @foreach(\App\Models\TreasuryDocument::KINDS as $kind => $label)
            <option value="{{ $kind }}" @selected(old('kind', $note?->kind) === $kind)>{{ $label }}</option>
        @endforeach
    </x-ui.select>
    <x-ui.input name="issuer" label="Emitente" maxlength="160" :value="old('issuer', $note?->issuer ?? $expense->supplier_name)" :error="$errors->first('issuer')" />
    <x-ui.input name="issued_on" type="date" label="Data de emissão" :value="old('issued_on', $note?->issued_on?->toDateString())" :error="$errors->first('issued_on')" />
    <x-ui.input name="amount" label="Valor do documento em reais" inputmode="decimal" maxlength="25" placeholder="0,00"
        :value="old('amount', $note?->amount_cents ? \App\Treasury\TreasuryValues::decimal($note->amount_cents) : '')" :error="$errors->first('amount')" />
    <x-ui.input name="number" label="Número do documento" maxlength="60" :value="old('number', $note?->number)" :error="$errors->first('number')" />
    <x-ui.input name="series" label="Série" maxlength="20" :value="old('series', $note?->series)" :error="$errors->first('series')" optional />
    <x-ui.input name="issuer_tax_id" label="CPF ou CNPJ do emitente" maxlength="22" :value="old('issuer_tax_id', $note?->issuer_tax_id)" :error="$errors->first('issuer_tax_id')" optional />
    <x-ui.input name="recipient_tax_id" label="CPF ou CNPJ do destinatário" maxlength="22" :value="old('recipient_tax_id', $note?->recipient_tax_id)" :error="$errors->first('recipient_tax_id')" optional />
    <x-ui.input name="access_key" label="Chave da nota fiscal" inputmode="numeric" maxlength="44" :value="old('access_key', $note?->access_key)" :error="$errors->first('access_key')" optional />
</div>
