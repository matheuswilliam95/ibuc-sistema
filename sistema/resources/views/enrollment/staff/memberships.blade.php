@extends('layouts.structure')
@section('structure-description', 'Consulte as turmas vigentes e os vínculos anteriores do '.$unit->name.'.')

@section('structure-actions')
    <x-ui.button :href="route('enrollment.staff.direct.create', ['region' => $region->id])" icon="plus">Nova matrícula</x-ui.button>
@endsection

@section('structure-content')
    @include('enrollment.partials.staff-nav')
    <div class="structure-records">
        @forelse($memberships as $membership)
            @php($label = $membership->statusLabel())
            <article class="panel structure-record">
                <h2>{{ $membership->dependent->name }}</h2>
                <div><x-ui.badge :tone="$label === 'Vigente' ? 'success' : 'neutral'" dot>{{ $label }}</x-ui.badge></div>
                @include('enrollment.partials.classroom', ['classroom' => $membership->classroom, 'member' => $membership])
                <dl class="structure-details">
                    <div><dt>Referência da decisão</dt><dd>{{ $membership->decision_reference }} · Regra v{{ $membership->rule_version }}</dd></div>
                    @if($membership->successor)
                        <div><dt>Destino da transferência</dt><dd>{{ $membership->successor->classroom->name }} · {{ $membership->successor->classroom->offering->name }}</dd></div>
                    @endif
                    @if($membership->transfer_reason)
                        <div><dt>Motivo da transferência</dt><dd>{{ \App\Models\Enrollment::TRANSFER_REASONS[$membership->transfer_reason] }}</dd></div>
                    @endif
                </dl>
                @if($membership->signed_document_id)
                    <div><x-ui.button :href="app(\App\Library\LibraryDownloads::class)->url('enrollment.staff.signed-document', ['enrollment' => $membership->id], request()->user(), $currentContext)"
                        variant="secondary" icon="book">Baixar documento assinado</x-ui.button></div>
                @endif
                @if($label === 'Vigente' && $membership->enrollment_demo)
                    <div><x-ui.button :href="route('enrollment.staff.transfer.form', ['enrollment' => $membership->id, 'page' => $memberships->currentPage()] + $filters)"
                        variant="secondary" icon="arrow-right">Transferir matrícula</x-ui.button></div>
                @endif
            </article>
        @empty
            <div class="panel structure-empty"><p>As matrículas aprovadas aparecerão aqui.</p></div>
        @endforelse
    </div>
    @include('enrollment.partials.pagination', ['pages' => $memberships])
@endsection
