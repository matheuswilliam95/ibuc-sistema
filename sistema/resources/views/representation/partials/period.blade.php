<div class="structure-form-row">
    <x-ui.input name="starts_on" type="date" label="Início da vigência" :value="old('starts_on', $today)"
        :error="$errors->first('starts_on')" />
    <x-ui.input name="ends_on" type="date" label="Fim da vigência" :value="old('ends_on')"
        :hint="$endHint" :error="$errors->first('ends_on')" optional />
</div>
