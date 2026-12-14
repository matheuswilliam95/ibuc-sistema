@extends('layouts.structure', ['showRegionalSelection' => false, 'focusRegionalSelection' => true])
@section('structure-description', $unit->name.' · '.$region->name)

@section('structure-actions')
    <x-ui.button :href="route('waitlist.queue', $listRoute)" icon="list">Ver fila de espera</x-ui.button>
    <x-ui.button :href="route('structure.units.show', $unitRoute)" variant="secondary" icon="arrow-left">Voltar ao núcleo</x-ui.button>
@endsection

@section('structure-content')
    <section class="panel structure-record" aria-labelledby="waitlist-link-heading">
        <div class="structure-record-heading">
            <span class="structure-record-icon"><x-ui.icon name="link" :size="24" /></span>
            <h2 id="waitlist-link-heading">Link de divulgação</h2>
            <x-ui.badge :tone="$list->is_open ? 'success' : 'neutral'">{{ $list->is_open ? 'Inscrições abertas' : 'Inscrições fechadas' }}</x-ui.badge>
        </div>
        @if($list->exists)
            @php($publicUrl = route('waitlist.public.show', ['token' => $list->public_token]))
            <x-ui.input name="public_link" id="waitlist-public-link" :label="$list->is_open ? 'Link público' : 'Link reservado'"
                type="url" :value="$publicUrl" readonly />
        @endif
        <div class="structure-record-actions">
            @if($list->is_open)
                <x-ui.button type="button" icon="link" data-copy-field="waitlist-public-link" hidden>Copiar link</x-ui.button>
                <x-ui.button :href="$publicUrl" variant="secondary" icon="arrow-up-right">Abrir formulário</x-ui.button>
            @endif
            <x-ui.button :href="route('waitlist.settings.edit', $unitRoute)" :variant="$list->is_open ? 'secondary' : 'primary'" icon="sliders">Configurar divulgação</x-ui.button>
            @unless($list->is_open)
                <x-ui.button :href="route('waitlist.preview', $unitRoute)" variant="secondary" icon="arrow-right">Ver prévia do formulário</x-ui.button>
            @endunless
            @if($list->is_open)
                <form method="POST" action="{{ route('waitlist.pause', $unitRoute) }}">
                    @csrf
                    <x-ui.button type="submit" variant="secondary">Pausar inscrições</x-ui.button>
                </form>
            @endif
        </div>
    </section>
@endsection
