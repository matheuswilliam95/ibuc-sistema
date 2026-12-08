<x-ui.input name="password" type="password" label="Nova senha" autocomplete="new-password" minlength="15" maxlength="72"
    hint="Use pelo menos 15 caracteres. Uma frase longa é mais fácil de lembrar." :error="$errors->first('password')" required />
<x-ui.input name="password_confirmation" type="password" label="Confirmar senha" autocomplete="new-password" minlength="15" maxlength="72" required />
