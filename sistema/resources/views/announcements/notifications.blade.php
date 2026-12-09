@extends('layouts.structure')
@section('structure-description', 'Veja primeiro os avisos que você ainda não abriu.')

@section('structure-actions')
    <x-ui.button :href="route('announcements.index', ['region' => $region?->id])" variant="secondary" icon="arrow-left">Voltar ao mural</x-ui.button>
@endsection

@section('structure-content')
    <div class="structure-records">
        @forelse($deliveries as $delivery)
            @include('announcements.partials.delivery', ['detailsFilters' => ['from' => 'notifications', 'page' => $deliveries->currentPage(), 'region' => $region?->id]])
        @empty
            <div class="panel structure-empty"><p>Nenhuma notificação disponível neste contexto.</p></div>
        @endforelse
    </div>
    @include('enrollment.partials.pagination', ['pages' => $deliveries])
@endsection
