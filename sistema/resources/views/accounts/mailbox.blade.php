@extends('layouts.account', ['title' => 'Caixa de demonstração', 'icon' => 'mail'])

@section('account-content')
    <p class="account-description">Consulte mensagens de teste em endereços @example.invalid.</p>
    <form method="GET" action="{{ route('accounts.mailbox') }}" class="account-form">
        <x-ui.input name="email" type="email" label="E-mail de demonstração" :value="$email"
            autocomplete="off" placeholder="nome@example.invalid" maxlength="254" :error="$errors->first('email')" required />
        <x-ui.button type="submit" icon="search">Consultar mensagens</x-ui.button>
    </form>
    @if($email)
        <ul class="account-messages" aria-label="Mensagens disponíveis">
            @forelse($messages as $message)
                <li class="account-message">
                    <h2>{{ $message->purpose->title() }}</h2>
                    @if($message->staffInvitation)
                        <p>{{ $message->staffInvitation->placementLabel() }}</p>
                    @endif
                    @if($message->localUnit)
                        <p>Código do núcleo <strong>{{ $message->localUnit->code }}</strong></p>
                    @endif
                    <p>Válido até {{ $message->expires_at->setTimezone('America/Sao_Paulo')->format('d/m/Y H:i') }}</p>
                    <form method="POST" action="{{ route('accounts.mailbox.open') }}">
                        @csrf
                        <input type="hidden" name="email" value="{{ $email }}">
                        <input type="hidden" name="message" value="{{ $message->id }}">
                        <x-ui.button type="submit" variant="secondary" size="sm" icon="arrow-right">Abrir {{ mb_strtolower($message->purpose->title()) }}</x-ui.button>
                    </form>
                </li>
            @empty
                <li class="account-message">Nenhuma mensagem disponível para este endereço.</li>
            @endforelse
        </ul>
    @endif
@endsection

@section('account-actions')
    <x-ui.button :href="route('accounts.login')" variant="ghost" size="sm">Voltar à entrada</x-ui.button>
@endsection
