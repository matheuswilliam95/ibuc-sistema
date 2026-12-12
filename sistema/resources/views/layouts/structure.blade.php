@extends('layouts.preview', ['isStructurePreview' => true, 'hidePreviewProfile' => $focusRegionalSelection ?? false])

@section('content')
<div @class(['structure-page', 'structure-create-page' => $isStructureForm ?? false])>
    <header class="structure-heading">
        <div><span class="structure-eyebrow">NOSSA COMUNIDADE</span><h1>{{ $structurePageTitle }}</h1><p>@yield('structure-description')</p></div>
        <div class="structure-heading-actions">@yield('structure-actions')</div>
    </header>

    @unless($focusRegionalSelection ?? false)
    <x-ui.alert tone="warning" title="Ambiente local de demonstração">Use apenas dados fictícios. Os cadastros e as regras do piloto estão em avaliação.</x-ui.alert>

    @if($contextLabel ?? null)
    <section class="panel access-context-bar" aria-label="Contexto ativo"><div><span class="structure-eyebrow">VOCÊ ESTÁ ATUANDO COMO</span><p>{{ $contextLabel }}</p></div><x-ui.button :href="route('access.contexts')" variant="secondary" icon="users">Trocar contexto</x-ui.button></section>
    @endif
    @endunless

    @if(session('status'))
    <div role="status"><x-ui.alert tone="success" title="Resultado da operação">{{ session('status') }}</x-ui.alert></div>
    @endif
    @if($errors->any())
    <div class="structure-errors" role="alert" tabindex="-1" data-error-summary>
        <h2>Confira os campos antes de salvar</h2>
        <ul>@foreach($errors->messages() as $field => $messages)<li><a href="#{{ $field === 'structure' ? 'cadastro' : $field }}">{{ $messages[0] }}</a></li>@endforeach</ul>
    </div>
    @endif

    @if($regions->isNotEmpty())
    <section @class(['panel structure-context', 'structure-context--featured' => $focusRegionalSelection ?? false]) aria-label="Escolha a regional">
        <form method="GET" action="{{ route($contextRoute, $contextParameters) }}" class="structure-context-form">
            <x-ui.select name="region" id="context-region" label="Regional em que você está trabalhando" icon="building" required>
                @foreach($regions as $item)<option value="{{ $item->id }}" @selected($region?->id === $item->id)>{{ $item->name }} · {{ $item->code }}</option>@endforeach
            </x-ui.select>
            <x-ui.button type="submit" variant="secondary" icon="arrow-right">Abrir regional</x-ui.button>
        </form>
    </section>
    @endif

    @yield('structure-content')
</div>
@endsection
