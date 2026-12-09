@extends('layouts.structure')
@section('structure-description', $item->scope_label)

@section('structure-content')
    @php
        $parameters = ['event' => $item->public_id, 'occurrence' => $date->public_id];
        $storeUrl = $delegation ? route('calendar.registrations.delegated.store', $parameters + ['delegation' => $delegation])
            : route('calendar.registrations.store', $parameters + $filters);
    @endphp
    @if($registration || !$window->isOpenFor($date))
        <article class="panel structure-record structure-create-page">
            @include('calendar.registrations.date')
            @if($registration)
                <p>{{ $guardian->dependent->name }}</p>
                <div><x-ui.badge :tone="$registration->status->tone()" dot>{{ $registration->status->label() }}</x-ui.badge></div>
            @else
                <x-ui.alert tone="info" title="Inscrições fora do período">
                    <p>Período previsto de {{ $window->opens_at->setTimezone($timezone)->format('d/m/Y H:i') }} a {{ $window->deadline($date)->setTimezone($timezone)->format('d/m/Y H:i') }}.</p>
                </x-ui.alert>
            @endif
        </article>
    @else
        <form class="panel structure-create-page structure-form" method="POST" action="{{ $storeUrl }}">
            @csrf
            @unless($delegation)
                <input type="hidden" name="registration_context" value="{{ hash('sha256', $currentContext->key()) }}">
            @endunless
            <input type="hidden" name="occurrence_version" value="{{ $date->revision_id ?? 0 }}">
            <x-ui.form-header title="Confirme o participante e a data" icon="calendar" />
            <fieldset>
                @include('calendar.registrations.date')
                <dl class="structure-details">
                    <div><dt>Participante</dt><dd>{{ $guardian->dependent->name }}</dd></div>
                    @if($classrooms->count() === 1)
                        <div><dt>Turma</dt><dd>{{ $classrooms->first()->name }} · {{ $classrooms->first()->localUnit->name }}</dd></div>
                    @endif
                </dl>
                @if($classrooms->count() > 1)
                    <x-ui.select name="classroom_id" label="Turma do participante" icon="users" :error="$errors->first('classroom_id')" required>
                        <option value="">Selecione a turma</option>
                        @foreach($classrooms as $class)
                            <option value="{{ $class->id }}" @selected((string) $class->id === old('classroom_id'))>{{ $class->name }} · {{ $class->localUnit->name }} · {{ $class->offering->name }}</option>
                        @endforeach
                    </x-ui.select>
                @endif
                <p>Se as vagas estiverem preenchidas, a inscrição entra na lista de espera.</p>
                <div class="account-actions"><x-ui.button type="submit" icon="check">Confirmar inscrição</x-ui.button></div>
            </fieldset>
        </form>
    @endif
    @unless($delegation)
        <div class="structure-create-page account-actions">
            <x-ui.button :href="route('calendar.occurrences.show', $parameters + $filters)" variant="secondary" icon="arrow-left">Voltar ao evento</x-ui.button>
            <x-ui.button :href="route('calendar.registrations.index', $filters)" variant="secondary" icon="list">Minhas inscrições</x-ui.button>
        </div>
    @endunless
@endsection
