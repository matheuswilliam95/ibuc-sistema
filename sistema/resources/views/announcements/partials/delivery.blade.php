@php($version = $delivery->version)
<article class="panel structure-record">
    <div class="structure-record-actions">
        <x-ui.badge :tone="$version->priority->tone()" dot>{{ $version->priority->label() }}</x-ui.badge>
        @if(!$delivery->opened_at)<x-ui.badge tone="success">Novo</x-ui.badge>@endif
    </div>
    <h2>{{ $version->title }}</h2>
    <p>{{ \Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish($version->body), 140) }}</p>
    <div><x-ui.button :href="route('announcements.show', ['announcement' => $version->announcement->public_id, 'version' => $version->number] + $detailsFilters)"
        variant="secondary" icon="arrow-right">Abrir aviso</x-ui.button></div>
</article>
