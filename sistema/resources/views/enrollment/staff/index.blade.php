@extends('layouts.structure')
@section('structure-description', 'Analise os pedidos recebidos pelo '.$unit->name.'.')

@section('structure-content')
    @include('enrollment.partials.staff-nav')
    <section class="panel" aria-label="Filtrar solicitações">
        <form method="GET" action="{{ route('enrollment.staff.index') }}" class="structure-context-form">
            <input type="hidden" name="region" value="{{ $region->id }}">
            <x-ui.select name="status" label="Situação da solicitação" icon="list" :error="$errors->first('status')">
                <option value="">Todas as situações</option>
                @foreach(\App\Models\EnrollmentRequest::LABELS as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['status'] ?? null) === $value)>{{ $label }}</option>
                @endforeach
            </x-ui.select>
            <x-ui.button type="submit" icon="search" variant="secondary">Filtrar solicitações</x-ui.button>
        </form>
    </section>
    <div class="structure-records">
        @forelse($requests as $entry)
            <article class="panel structure-record">
                <h2>{{ $entry->dependent->name }}</h2>
                <div>@include('enrollment.partials.status')</div>
                @include('enrollment.partials.classroom', ['classroom' => $entry->classroom])
                <div><x-ui.button :href="route('enrollment.staff.review', ['application' => $entry->id, 'page' => $requests->currentPage()] + $filters)"
                    variant="secondary" icon="arrow-right">{{ $entry->isOpen() ? 'Analisar solicitação' : 'Consultar decisão' }}</x-ui.button></div>
            </article>
        @empty
            <div class="panel structure-empty"><p>Nenhuma solicitação nesta seleção.</p></div>
        @endforelse
    </div>
    @include('enrollment.partials.pagination', ['pages' => $requests])
@endsection
