@extends('layouts.structure')
@section('structure-description', $date->title())

@section('structure-actions')
    <x-ui.button :href="route('calendar.occurrences.show', $routeKeys + \Illuminate\Support\Arr::except($filters, ['page']))"
        variant="secondary" icon="arrow-left">Voltar à ocorrência</x-ui.button>
@endsection

@section('structure-content')
    <section class="panel structure-record structure-create-page">
        <x-ui.form-header title="Participação nesta data" icon="users" />
        @include('calendar.attendance.date')
        @if($date->isCancelled())
            <div><x-ui.badge tone="danger" dot>Ocorrência cancelada</x-ui.badge></div>
        @elseif($member)
            <div class="structure-record-actions">
                <x-ui.badge tone="info" dot>{{ $member->source === 'invitation' ? 'Convocação registrada' : 'Inscrição registrada' }}</x-ui.badge>
                <x-ui.badge :tone="$member->status->tone()" dot>{{ $member->status->label() }}</x-ui.badge>
            </div>
        @elseif($canRegister)
            <form method="POST" action="{{ route('calendar.staff.register', $routeKeys + $filters) }}">
                @csrf
                <x-ui.button type="submit" icon="check">Inscrever minha participação</x-ui.button>
            </form>
        @endif
    </section>
    <div class="structure-records">
        @forelse($decisions as $delivery)
            @php($confirmed = $delivery->participants->first()?->obligation->confirmation !== null)
            <article class="panel structure-record">
                <h2>{{ $delivery->version->title }}</h2>
                <p>Decisão da ata · Versão {{ $delivery->version->number }}</p>
                <div><x-ui.badge :tone="$confirmed ? 'success' : 'warning'" dot>{{ $confirmed ? 'Ciência confirmada' : 'Ciência pendente' }}</x-ui.badge></div>
                <div><x-ui.button :href="route('announcements.show', ['announcement' => $delivery->version->announcement->public_id,
                    'version' => $delivery->version->number, 'region' => $region->id])" variant="secondary" icon="book">Ler decisão</x-ui.button></div>
            </article>
        @empty
            @if($member && !$date->isCancelled())
                <div class="panel structure-empty"><h2>Nenhuma decisão disponível</h2><p>As decisões que pedem sua ciência também aparecem no sininho.</p></div>
            @endif
        @endforelse
    </div>
    @include('enrollment.partials.pagination', ['pages' => $decisions])
@endsection
