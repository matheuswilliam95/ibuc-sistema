@extends('layouts.structure')
@section('structure-description', $item->scope_label)

@section('structure-content')
    <article class="panel structure-record structure-create-page">
        <x-ui.form-header title="Situação do evento" icon="calendar" />
        <div class="structure-record-actions">
            <x-ui.badge :tone="$item->status->tone()" dot>{{ $item->status->label() }}</x-ui.badge>
            <x-ui.badge :tone="$item->mandatory ? 'warning' : 'neutral'">{{ $item->mandatory ? 'Obrigatório' : 'Facultativo' }}</x-ui.badge>
        </div>
        <h2>{{ $item->title }}</h2>
        <p>{{ $item->audience->label() }}@if($item->series) · {{ $item->series->frequency->label() }} · {{ $item->series->occurrence_count }} datas @endif</p>
        @if($item->local_unit_id && !$item->classroom_id)
            <dl class="structure-details">
                <div><dt>Grupos de destino</dt><dd>{{ $item->recipientClassrooms->sortBy('name')->pluck('name')->join(', ') ?: 'Todo o núcleo' }}</dd></div>
            </dl>
        @endif
        @if($lastEdit && $lastEdit->status !== \App\Calendar\CalendarStatus::Published)
            <x-ui.alert :tone="$lastEdit->status->tone()" :title="$lastEdit->status === \App\Calendar\CalendarStatus::Pending ? 'Alteração em análise' : 'Alteração recusada'">
                {{ $lastEdit->scope->label() }} · {{ count($lastEdit->data['dates']) }} {{ count($lastEdit->data['dates']) === 1 ? 'data' : 'datas' }}
            </x-ui.alert>
        @endif
    </article>
    <section class="panel structure-record structure-create-page" aria-labelledby="publication-dates">
        <h2 id="publication-dates">Datas do evento</h2>
        <div class="structure-records">
            @foreach($dates as $date)
                @php($identifiers = ['event' => $item->public_id, 'occurrence' => $date->public_id])
                <article class="panel structure-record">
                    <h3>{{ $date->title() }}</h3>
                    <p>
                        <time datetime="{{ $date->starts_at->toIso8601String() }}">{{ $date->starts_at->setTimezone($timezone)->format('d/m/Y \à\s H:i') }}</time>
                        até <time datetime="{{ $date->ends_at->toIso8601String() }}">{{ $date->ends_at->setTimezone($timezone)->format('d/m/Y \à\s H:i') }}</time>
                        · {{ $timezone }}
                    </p>
                    @if($date->location())<p>{{ $date->location() }}</p>@endif
                    @if($date->body())<div class="announcement-message">{{ $date->body() }}</div>@endif
                    @if($date->isCancelled())
                        <div><x-ui.badge tone="danger" dot>Cancelado</x-ui.badge></div>
                        <p>{{ $date->cancellation->data['reason'] }}</p>
                    @elseif($date->canChange())
                        <div class="account-actions">
                            @if($lastEdit?->status !== \App\Calendar\CalendarStatus::Pending)
                                <x-ui.button :href="route('calendar.occurrences.edit', $identifiers + $filters)" variant="secondary" icon="text">Editar data</x-ui.button>
                            @endif
                            <x-ui.button :href="route('calendar.occurrences.cancel', $identifiers + $filters)" variant="danger" icon="close">Cancelar data</x-ui.button>
                            @if($item->audience !== \App\Announcements\Audience::Staff)
                                <x-ui.button :href="route('calendar.registrations.settings', $identifiers + $filters)" variant="secondary" icon="sliders">Configurar inscrições</x-ui.button>
                            @endif
                        </div>
                    @endif
                    @if($date->registrationWindow)
                        <div><x-ui.button :href="route('calendar.registrations.roster', $identifiers + ['from' => 'publication'] + $filters)"
                            variant="secondary" icon="list">Ver inscrições</x-ui.button></div>
                    @endif
                </article>
            @endforeach
        </div>
        @include('enrollment.partials.pagination', ['pages' => $dates])
    </section>
    <div class="structure-create-page">
        <x-ui.button :href="route('calendar.publications.index', \Illuminate\Support\Arr::except($filters, ['dates']))" variant="secondary" icon="arrow-left">Voltar aos meus eventos</x-ui.button>
    </div>
@endsection
