@extends('layouts.structure', ['showRegionalSelection' => false, 'focusRegionalSelection' => true])
@section('structure-description', 'Matrículas presenciais do '.$unit->name.' que aguardam a ficha assinada. As preparações ficam disponíveis por '.\App\Models\DirectEnrollmentIntake::DRAFT_DAYS.' dias.')

@section('structure-actions')
    <x-ui.button :href="route('enrollment.staff.direct.create', $filters)" icon="plus">Nova matrícula</x-ui.button>
@endsection

@section('structure-content')
    @include('enrollment.partials.staff-nav')
    <div class="structure-records">
        @forelse($drafts as $draft)
            <article class="panel structure-record">
                <h2>{{ $draft->details['child_name'] }}</h2>
                <p>{{ $draft->classroom->name }} · {{ $draft->classroom->offering->name }}</p>
                <div class="account-actions">
                    <x-ui.button :href="route('enrollment.staff.direct.signature', ['intake' => $draft->id] + $filters)" icon="check">Registrar assinatura</x-ui.button>
                    <x-ui.button :href="route('enrollment.staff.direct.sheet', ['intake' => $draft->id] + $filters)" variant="secondary" icon="book">Abrir ficha</x-ui.button>
                </div>
            </article>
        @empty
            <div class="panel structure-empty"><p>Nenhuma matrícula presencial aguarda assinatura neste núcleo.</p></div>
        @endforelse
    </div>
    @include('enrollment.partials.pagination', ['pages' => $drafts])
@endsection
