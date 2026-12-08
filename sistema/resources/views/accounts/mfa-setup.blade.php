@extends('layouts.account', ['title' => 'Configurar autenticador', 'icon' => 'lock'])

@section('account-content')
    @if($secret)
        <p>Adicione a conta ao seu aplicativo autenticador e informe o código de seis dígitos.</p>
        <div class="account-authenticator">
            <img src="{{ $qr }}" width="196" height="196" alt="QR code para adicionar o IBUC ao autenticador">
            <details>
                <summary>Digitar a chave no autenticador</summary>
                <p>Adicione uma conta baseada em tempo e copie esta chave para o aplicativo.</p>
                <code class="account-secret">{{ $secret }}</code>
            </details>
        </div>
        <form method="POST" action="{{ route('accounts.mfa.enable') }}" class="account-form">
            @csrf
            <x-ui.input name="mfa_code" label="Código do autenticador" icon="hash" inputmode="numeric" autocomplete="one-time-code"
                maxlength="6" pattern="[0-9]{6}" :error="$errors->first('mfa_code')" required />
            <x-ui.button type="submit" icon="check">Ativar segundo fator</x-ui.button>
        </form>
    @else
        <p>O acesso da equipe exige um segundo fator. Tenha um aplicativo autenticador à mão para configurar sua conta.</p>
        <form method="POST" action="{{ route('accounts.mfa.start') }}" class="account-form">
            @csrf
            <x-ui.button type="submit" icon="arrow-right">Começar configuração</x-ui.button>
        </form>
    @endif
@endsection
