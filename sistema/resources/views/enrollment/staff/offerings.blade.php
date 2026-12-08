@extends('layouts.structure')
@section('structure-description', 'Consulte o início previsto e registre quando o módulo realmente começar.')

@section('structure-content')
    @include('enrollment.partials.staff-nav')
    <div class="structure-records">
        @forelse($offerings as $offering)
            @php($reason = $offering->enrollmentWaitingReason(now()))
            <article class="panel structure-record">
                <h2>{{ $offering->name }}</h2>
                <div><x-ui.badge :tone="$reason === 'started' ? 'info' : 'neutral'" dot>{{ match($reason) {
                    'closed' => 'Encerrada', 'started' => 'Em andamento', default => 'Aguardando início efetivo',
                } }}</x-ui.badge></div>
                <dl class="structure-details">
                    <div><dt>Módulo</dt><dd>{{ $offering->module->name }}</dd></div>
                    <div><dt>Período previsto</dt><dd>{{ $offering->starts_on->format('d/m/Y') }} a {{ $offering->ends_on->format('d/m/Y') }}</dd></div>
                    @if($offering->actual_started_at)
                        <div><dt>Início efetivo</dt><dd>{{ $offering->actual_started_at->setTimezone($offering->timezone)->format('d/m/Y H:i') }}</dd></div>
                    @endif
                </dl>
                @if(!$reason && $offering->starts_on->toDateString() <= now($offering->timezone)->toDateString())
                    <div><x-ui.button :href="route('enrollment.staff.start.form', ['offering' => $offering->id, 'page' => $offerings->currentPage()] + $filters)"
                        variant="secondary" icon="calendar">Registrar início efetivo</x-ui.button></div>
                @endif
            </article>
        @empty
            <div class="panel structure-empty"><p>Nenhuma oferta de demonstração neste núcleo.</p></div>
        @endforelse
    </div>
    @include('enrollment.partials.pagination', ['pages' => $offerings])
@endsection
