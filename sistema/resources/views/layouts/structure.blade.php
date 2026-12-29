@extends('layouts.preview', ['isStructurePreview' => true, 'hidePreviewProfile' => $focusRegionalSelection ?? false])

@section('content')
<div @class(['structure-page', 'structure-create-page' => $isStructureForm ?? false])>
    <header class="structure-heading">
        <div><span class="structure-eyebrow">NOSSA COMUNIDADE</span><h1>{{ $structurePageTitle }}</h1><p>@yield('structure-description')</p></div>
        <div class="structure-heading-actions">@yield('structure-actions')</div>
    </header>

    @unless($focusRegionalSelection ?? false)
    @if(\App\Support\EvaluationEnvironment::examplesEnabled())
        <x-ui.alert tone="warning" title="Ambiente local de demonstração">Use apenas dados fictícios. Os cadastros e as regras do piloto estão em avaliação.</x-ui.alert>
    @endif

    @if($contextLabel ?? null)
    <section class="panel access-context-bar" aria-label="Contexto ativo"><div><span class="structure-eyebrow">VOCÊ ESTÁ ATUANDO COMO</span><p>{{ $contextLabel }}</p></div><x-ui.button :href="route('access.contexts')" variant="secondary" icon="users">Trocar contexto</x-ui.button></section>
    @endif
    @endunless

    @if(session('status'))
    <div role="status"><x-ui.alert tone="success" title="Resultado da operação">{{ session('status') }}</x-ui.alert></div>
    @endif
    @if($errors->any() && !($customErrorSummary ?? false))
    <div class="structure-errors" role="alert" tabindex="-1" data-error-summary>
        <h2>Confira os campos antes de salvar</h2>
        <ul>@foreach($errors->messages() as $field => $messages)<li><a href="#{{ $field === 'structure' ? 'cadastro' : str_replace('.', '-', $field) }}">{{ $messages[0] }}</a></li>@endforeach</ul>
    </div>
    @endif

    @if(($showRegionalSelection ?? true) && !($isStructureForm ?? false) && $regions->isNotEmpty())
    <section @class(['panel structure-context', 'structure-context--featured' => $focusRegionalSelection ?? false]) aria-label="Escolha a regional">
        <form method="GET" action="{{ route($contextRoute, $contextParameters) }}" class="structure-context-form">
            @include('structure.region-picker')
        </form>
    </section>
    @endif

    @yield('structure-content')
</div>
@endsection
