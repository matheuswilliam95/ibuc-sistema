@extends('layouts.structure')
@section('structure-description', $date->title())

@section('structure-actions')
    <x-ui.button :href="route('calendar.staff.index', $routeKeys + \Illuminate\Support\Arr::except($filters, ['page']))"
        variant="secondary" icon="arrow-left">Voltar à equipe</x-ui.button>
    <x-ui.button :href="route('calendar.minutes.create', $routeKeys + $filters)" icon="plus">Nova decisão</x-ui.button>
@endsection

@section('structure-content')
    <section class="panel structure-record">@include('calendar.attendance.date')</section>
    <div class="structure-records">
        @forelse($decisions as $decision)
            <article class="panel structure-record">
                <h2>{{ $decision->currentVersion->title }}</h2>
                <div><x-ui.badge tone="info">Versão {{ $decision->currentVersion->number }}</x-ui.badge></div>
                <div><x-ui.button :href="route('calendar.minutes.show', $routeKeys + ['subject' => $decision->public_id] + $filters)"
                    variant="secondary" icon="book">Abrir decisão</x-ui.button></div>
            </article>
        @empty
            <div class="panel structure-empty"><h2>Nenhuma decisão publicada</h2><p>Registre cada assunto e selecione quem precisa confirmar ciência.</p></div>
        @endforelse
    </div>
    @include('enrollment.partials.pagination', ['pages' => $decisions])
@endsection
