<x-ui.input name="decision_reference" label="Referência fictícia" icon="hash" maxlength="40" autocomplete="off"
    :value="old('decision_reference')" :error="$errors->first('decision_reference')"
    hint="Use DEMO- seguido de letras, números ou hífens." required />
