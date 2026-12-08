@if($imported)
    <p class="account-description">Código carregado da caixa de demonstração.</p>
@else
    <x-ui.input name="link_token" type="password" :label="$label" autocomplete="off" maxlength="64"
        :error="$errors->first('link_token')" required />
@endif
