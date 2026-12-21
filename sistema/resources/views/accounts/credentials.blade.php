@extends('layouts.account', ['title' => 'Minha conta', 'icon' => 'user'])

@section('account-content')
    <dl class="structure-details">
        <div><dt>Nome</dt><dd>{{ $account->name }}</dd></div>
        <div><dt>E-mail de entrada</dt><dd>{{ $account->email }}</dd></div>
    </dl>
    <div><x-ui.badge :tone="$account->hasVerifiedEmail() ? 'success' : 'warning'">{{ $account->hasVerifiedEmail() ? 'E-mail confirmado' : 'E-mail provisório' }}</x-ui.badge></div>

    <form method="POST" action="{{ route('accounts.credentials.email') }}" class="account-form">
        @csrf
        <x-ui.form-header title="Confirmar ou alterar e-mail" icon="mail" />
        @if($account->pending_email)
            <x-ui.alert tone="info" title="Confirmação em andamento">
                Novo endereço {{ $account->pending_email }}. Solicite à custódia o código de confirmação para esse e-mail.
            </x-ui.alert>
            <x-ui.button :href="route('accounts.verification')" variant="secondary" icon="mail">Tenho o código</x-ui.button>
        @else
            <p>O endereço de entrada será atualizado após a confirmação do novo e-mail.</p>
        @endif
        <x-ui.input name="new_email" label="E-mail para confirmação" type="email" autocomplete="email"
            :value="$account->pending_email ?? ($account->hasVerifiedEmail() ? '' : $account->email)" :error="$errors->first('new_email')" maxlength="254" required />
        <x-ui.input name="current_password" id="email-current-password" type="password" label="Senha atual" autocomplete="current-password" maxlength="72" :error="$errors->first('current_password')" required />
        <x-ui.button type="submit" icon="mail">Solicitar confirmação</x-ui.button>
    </form>

    <form method="POST" action="{{ route('accounts.credentials.password') }}" class="account-form">
        @csrf
        <x-ui.form-header title="Alterar senha" icon="lock" />
        <x-ui.input name="current_password" id="change-current-password" type="password" label="Senha atual" autocomplete="current-password" maxlength="72" :error="$errors->first('current_password')" required />
        @include('accounts.partials.password-fields')
        <x-ui.button type="submit" icon="check">Salvar nova senha</x-ui.button>
    </form>
@endsection

@section('account-actions')
    <x-ui.button :href="route('accounts.home')" variant="secondary" icon="arrow-left">Voltar à minha área</x-ui.button>
@endsection
