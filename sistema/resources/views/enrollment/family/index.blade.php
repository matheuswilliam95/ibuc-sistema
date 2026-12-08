@extends('layouts.structure')
@section('structure-description', 'Consulte suas solicitações e as turmas vigentes do dependente selecionado.')
@section('structure-actions')
    <x-ui.button :href="route('enrollment.family.create')" icon="plus">Solicitar matrícula</x-ui.button>
@endsection

@section('structure-content')
    @if($memberships->isNotEmpty())
        <section aria-label="Matrículas vigentes" class="structure-records">
            @foreach($memberships as $membership)
                <article class="panel structure-record">
                    <h2>{{ $membership->classroom->name }}</h2>
                    <div><x-ui.badge tone="success" dot>Matrícula vigente</x-ui.badge></div>
                    @include('enrollment.partials.classroom', ['classroom' => $membership->classroom, 'member' => $membership])
                </article>
            @endforeach
        </section>
    @endif
    <section aria-label="Minhas solicitações" class="structure-records">
        @forelse($requests as $entry)
            <article class="panel structure-record">
                <h2>Solicitação {{ $entry->id }}</h2>
                <div>@include('enrollment.partials.status')</div>
                @include('enrollment.partials.classroom', ['classroom' => $entry->classroom])
            </article>
        @empty
            <div class="panel structure-empty"><p>Você ainda não enviou solicitações para este dependente.</p></div>
        @endforelse
    </section>
    @include('enrollment.partials.pagination', ['pages' => $requests])
@endsection
