@extends('layouts.structure')
@section('structure-description', 'Acompanhe o público e as entregas dos avisos que você publicou neste contexto.')

@section('structure-content')
    <div class="structure-records">
        @forelse($announcements as $announcement)
            @php($version = $announcement->currentVersion)
            <article class="panel structure-record">
                <div class="structure-record-actions">
                    @if($version->kind === \App\Announcements\AnnouncementKind::Guidance)<x-ui.badge>Orientação</x-ui.badge>@endif
                    <x-ui.badge :tone="$version->priority->tone()" dot>{{ $version->priority->label() }}</x-ui.badge>
                </div>
                <h2>{{ $version->title }}</h2>
                <div><x-ui.button :href="route('announcements.published.show', ['announcement' => $announcement->public_id])"
                    variant="secondary" icon="arrow-right">Ver publicação</x-ui.button></div>
            </article>
        @empty
            <div class="panel structure-empty"><p>Nenhum aviso publicado neste contexto.</p></div>
        @endforelse
    </div>
    @include('enrollment.partials.pagination', ['pages' => $announcements])
    <div><x-ui.button :href="route('announcements.index', ['region' => $region?->id])" variant="secondary" icon="arrow-left">Voltar ao mural</x-ui.button></div>
@endsection
