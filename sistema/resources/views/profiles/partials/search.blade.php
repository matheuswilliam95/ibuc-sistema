<section class="panel" aria-label="Buscar na lista">
    <form method="GET" action="{{ $action }}" class="structure-context-form">
        @if($region)<input type="hidden" name="region" value="{{ $region->id }}">@endif
        <x-ui.input name="q" type="search" label="Buscar por nome" maxlength="120" :value="$filters['q'] ?? ''" :error="$errors->first('q')" />
        <x-ui.button type="submit" variant="secondary" icon="search">Buscar</x-ui.button>
    </form>
</section>
