@php($minimumLength = \App\Accounts\AccountInput::MIN_PASSWORD_LENGTH)

<x-ui.input name="password" type="password" label="Nova senha" autocomplete="new-password" :minlength="$minimumLength" maxlength="72"
    :hint="'Use pelo menos '.$minimumLength.' caracteres. Uma frase longa é mais fácil de lembrar.'" :error="$errors->first('password')" required />
<x-ui.input name="password_confirmation" type="password" label="Confirmar senha" autocomplete="new-password" :minlength="$minimumLength" maxlength="72" required />
