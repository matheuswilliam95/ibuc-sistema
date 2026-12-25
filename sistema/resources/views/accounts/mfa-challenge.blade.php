@extends('layouts.account', ['title' => $recovery ? 'Usar código de recuperação' : 'Confirmar segundo fator', 'icon' => 'lock'])

@section('account-content')
    <form method="POST" action="{{ route($recovery ? 'accounts.mfa.use-recovery' : 'accounts.mfa.verify') }}" class="account-form">
        @csrf
        @if($recovery)
            <x-ui.input name="recovery_code" type="password" label="Código de recuperação" icon="hash" autocomplete="off"
                hint="Use um dos códigos salvos na configuração." maxlength="20" :error="$errors->first('recovery_code')" required />
        @else
            <x-ui.input name="mfa_code" label="Código do autenticador" icon="hash" inputmode="numeric" autocomplete="one-time-code"
                hint="Informe os seis dígitos exibidos no aplicativo." maxlength="6" pattern="[0-9]{6}" :error="$errors->first('mfa_code')" required />
        @endif
        <x-ui.button type="submit" icon="check">Confirmar acesso</x-ui.button>
    </form>
@endsection

@section('account-actions')
    <x-ui.button :href="route($recovery ? 'accounts.mfa.challenge' : 'accounts.mfa.recovery')" variant="ghost" size="sm">
        {{ $recovery ? 'Usar autenticador' : 'Usar código de recuperação' }}
    </x-ui.button>
    <form method="POST" action="{{ route('access.logout') }}">
        @csrf
        <x-ui.button type="submit" variant="secondary" size="sm" icon="close">Cancelar login</x-ui.button>
    </form>
@endsection
