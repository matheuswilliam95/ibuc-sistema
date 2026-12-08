@extends('layouts.structure')
@section('structure-description', 'Pedido encaminhado ao '.$unit->name.'.')
@section('structure-actions')
    <x-ui.button :href="route('representation.review.index', ['region' => $region->id])" variant="secondary" icon="arrow-left">Voltar aos pedidos</x-ui.button>
@endsection
@section('structure-content')
    @php($parameters = ['case' => $case->id, 'region' => $region->id])
    <article class="panel structure-record">
        <div class="representation-record-heading">
            <h2>Atendimento {{ $case->dependent_code }}</h2>
            <x-ui.badge :tone="$case->status === 'pending' ? 'warning' : 'neutral'" dot>{{ $case->statusLabel() }}</x-ui.badge>
        </div>
        <dl class="structure-details">
            <div><dt>Solicitante</dt><dd>{{ $case->registrationRequest->user->name }}</dd></div>
            <div><dt>Dependente neste núcleo</dt><dd>{{ $dependent?->name ?? 'Código sem correspondência vigente' }}</dd></div>
            @if($case->reviewed_at)
                <div><dt>Decisão</dt><dd>{{ $case->decision_reference }} · {{ $case->reviewed_at->setTimezone($region->timezone)->format('d/m/Y H:i') }}</dd></div>
            @endif
        </dl>
        @if($case->status === 'pending' && !$openDisputes->has('review'))
            <div><x-ui.button :href="route('representation.review.action.form', $parameters + ['operation' => 'contestar'])"
                variant="secondary" icon="alert">Registrar contestação</x-ui.button></div>
        @endif
    </article>

    @if($case->status === 'pending')
        @if($openDisputes->has('review'))
            <x-ui.alert tone="warning" title="Conferência em revisão">Conclua a contestação para registrar a decisão sobre o vínculo.</x-ui.alert>
        @else
            <article class="panel">
                <x-ui.form-header title="Decisão da secretaria" icon="check-circle" />
                <form method="POST" action="{{ route('representation.review.decide', $parameters) }}" class="structure-form">
                    @csrf
                    <fieldset>
                        <x-ui.select name="decision" label="Decisão" :error="$errors->first('decision')" required>
                            <option value="">Selecione a decisão</option>
                            <option value="approve" @selected(old('decision') === 'approve') @disabled(!$dependent)>Conferir vínculo</option>
                            <option value="decline" @selected(old('decision') === 'decline')>Não aprovar pedido</option>
                        </x-ui.select>
                        <x-ui.input name="decision_reference" label="Referência fictícia da conferência" icon="hash"
                            maxlength="40" autocomplete="off" :value="old('decision_reference')" :error="$errors->first('decision_reference')"
                            hint="Use DEMO- seguido de letras, números ou hífens." required />

                        @if($dependent)
                            <fieldset class="representation-power-fields">
                                <legend>Poderes para um vínculo conferido</legend>
                                @if($errors->has('powers') || $errors->has('powers.*'))
                                    <p class="field__message field__message--error" role="alert">{{ $errors->first('powers') ?: $errors->first('powers.*') }}</p>
                                @endif
                                @foreach($powers as $power)
                                    <label class="representation-choice">
                                        <input type="checkbox" name="powers[]" value="{{ $power->value }}"
                                            @checked(in_array($power->value, (array) old('powers', []), true))>
                                        <span>{{ $power->label() }}</span>
                                    </label>
                                @endforeach
                            </fieldset>
                            @include('representation.partials.period', ['endHint' => 'A partir desta data o vínculo perde a vigência.'])
                        @endif
                        <x-ui.button type="submit" icon="check">Registrar decisão</x-ui.button>
                    </fieldset>
                </form>
            </article>
        @endif
    @elseif($case->status === 'approved')
        @include('representation.partials.verified', ['link' => $case->guardianLink])
    @endif

    @if($case->disputes->isNotEmpty())
        <article class="panel structure-record">
            <h2>Revisões de guarda</h2>
            <ul class="account-messages">
                @foreach($case->disputes as $dispute)
                    <li class="account-message">
                        <strong>{{ \App\Representation\FamilyPower::tryFrom($dispute->power)?->label() ?? 'Conferência do pedido' }}</strong>
                        <p>{{ $dispute->opening_reference }} · {{ $dispute->resolved_at ? 'Concluída' : 'Em revisão' }}</p>
                        @if($dispute->resolved_at)
                            <p>{{ $dispute->resolution_reference }} · {{ match($dispute->outcome) {
                                'restored' => 'Poder restabelecido', 'withdrawn' => 'Poder encerrado', default => 'Conferência liberada para decisão',
                            } }}</p>
                        @else
                            <x-ui.button :href="route('representation.review.action.form', $parameters + ['operation' => 'resolver', 'dispute' => $dispute->id])"
                                size="sm" variant="secondary">Concluir revisão</x-ui.button>
                        @endif
                    </li>
                @endforeach
            </ul>
        </article>
    @endif
@endsection
