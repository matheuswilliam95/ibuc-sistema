@extends('layouts.structure')
@section('structure-description', 'Solicitação '.$pending->id.' · '.$unit->name)

@section('structure-content')
    <article class="panel structure-record">
        <h2>{{ $pending->dependent->name }}</h2>
        <div>@include('enrollment.partials.status', ['entry' => $pending])</div>
        @include('enrollment.partials.classroom', ['classroom' => $pending->classroom])
        <dl class="structure-details">
            <div><dt>Solicitante</dt><dd>{{ $pending->requester->name }}</dd></div>
            @if($pending->reviewed_at)
                <div><dt>Última decisão</dt><dd>{{ $pending->decision_reference }} · {{ $pending->reviewed_at->setTimezone($region->timezone)->format('d/m/Y H:i') }}</dd></div>
            @endif
        </dl>
    </article>
    @if($pending->isOpen())
        <article class="panel structure-create-page">
            <x-ui.form-header title="Decisão sobre a matrícula" icon="check-circle" />
            <form method="POST" action="{{ route('enrollment.staff.decide', ['application' => $pending->id] + $filters) }}" class="structure-form">
                @csrf
                <fieldset>
                    <x-ui.select name="decision" label="Decisão" :error="$errors->first('decision')"
                        hint="A aprovação confere a autorização familiar, o início efetivo e a disponibilidade de vaga." required>
                        <option value="">Selecione a decisão</option>
                        <option value="approve" @selected(old('decision') === 'approve')>Aprovar quando elegível</option>
                        <option value="decline" @selected(old('decision') === 'decline')>Recusar solicitação</option>
                    </x-ui.select>
                    @include('enrollment.partials.reference')
                    <div class="account-actions">
                        <x-ui.button type="submit" icon="check">Registrar decisão</x-ui.button>
                        <x-ui.button :href="route('enrollment.staff.index', $filters)" variant="secondary" icon="arrow-left">Cancelar e voltar</x-ui.button>
                    </div>
                </fieldset>
            </form>
        </article>
    @else
        <div><x-ui.button :href="route('enrollment.staff.index', $filters)" variant="secondary" icon="arrow-left">Voltar às solicitações</x-ui.button></div>
    @endif
@endsection
