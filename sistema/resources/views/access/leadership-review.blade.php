@extends('layouts.structure', ['showRegionalSelection' => false, 'focusRegionalSelection' => true])
@section('structure-description', $appointment->initial_approver ? 'Segunda conta de Administração global' : 'Direção regional · '.$appointment->region->name)

@section('structure-actions')
    <x-ui.button :href="route($appointment->initial_approver ? 'access.assignments' : 'access.assignments.regional', ['region' => $region?->id])"
        variant="secondary" icon="arrow-left">Voltar às atribuições</x-ui.button>
@endsection

@section('structure-content')
    @php
        $account = $appointment->user;
        $link = $appointment->leadershipLink;
        $ready = $account->is_active && $account->hasVerifiedEmail();
        $waitingForMfa = $appointment->role === 'global_admin' && $account->mfa_confirmed_at === null;
        $pending = $appointment->status === 'pending';
        $timezone = $appointment->region?->timezone ?? 'America/Sao_Paulo';
    @endphp
    <section class="panel structure-record" aria-label="Dados da nomeação">
        <x-ui.form-header :title="$account->name" icon="user" />
        <dl class="structure-details">
            <div><dt>Protocolo da nomeação</dt><dd>{{ $appointment->id }}</dd></div>
            <div><dt>E-mail</dt><dd>{{ $account->email }}</dd></div>
            <div><dt>Vigência</dt><dd>{{ $appointment->starts_at->setTimezone($timezone)->format('d/m/Y H:i') }} até {{ $appointment->ends_at?->setTimezone($timezone)->format('d/m/Y H:i') ?? 'prazo indeterminado' }}</dd></div>
            <div><dt>Motivo</dt><dd>{{ $appointment->reason }}</dd></div>
            @if($appointment->approved_at)
                <div><dt>Referência da aprovação</dt><dd>{{ $appointment->decision_reference }}</dd></div>
            @endif
        </dl>
    </section>

    @if($pending)
        @if($link && !$link->consumed_at)
            <section class="panel structure-record" aria-label="Convite individual">
                <x-ui.form-header title="Convite individual" icon="mail" />
                <p>Protocolo de entrega {{ $link->id }}. A custódia encaminha o código ao e-mail informado.</p>
                <p>O destinatário usa o código na tela <a href="{{ route('accounts.leadership-invitation') }}">Aceitar convite de direção</a>.</p>
                @if($appointment->requested_by === auth()->id())
                    <form method="POST" action="{{ route('access.leadership.renew', $recordRoute) }}" class="structure-record-actions">
                        @csrf
                        <x-ui.button type="submit" variant="secondary" icon="mail">Gerar novo convite</x-ui.button>
                    </form>
                @endif
            </section>
        @elseif(!$ready)
            <x-ui.alert tone="info" title="Aguardando confirmação da conta">A pessoa indicada precisa de uma conta ativa com o e-mail confirmado.</x-ui.alert>
        @elseif($waitingForMfa)
            <x-ui.alert tone="info" title="Aguardando segundo fator">A pessoa indicada precisa configurar o autenticador na própria conta.</x-ui.alert>
        @elseif($appointment->initial_approver)
            <x-ui.alert tone="info" title="Aguardando autorização institucional">A custódia registra a decisão independente usando o protocolo da nomeação.</x-ui.alert>
        @elseif(in_array(auth()->id(), [$appointment->requested_by, $appointment->user_id], true))
            <x-ui.alert tone="info" title="Aguardando outro administrador">Outra conta de Administração global deve aprovar esta nomeação.</x-ui.alert>
        @else
            <form method="POST" action="{{ route('access.leadership.approve', $recordRoute) }}" class="panel structure-form structure-record">
                @csrf
                <x-ui.form-header title="Aprovar Direção regional" icon="check" />
                <x-ui.input name="reference" label="Referência da decisão institucional" maxlength="250" :value="old('reference')" :error="$errors->first('reference')" required />
                <x-ui.button type="submit" icon="check">Aprovar nomeação</x-ui.button>
            </form>
        @endif
    @elseif($appointment->status === 'revoked')
        <x-ui.badge tone="neutral">Revogada</x-ui.badge>
    @else
        <x-ui.badge tone="success">Aprovada</x-ui.badge>
    @endif
@endsection
