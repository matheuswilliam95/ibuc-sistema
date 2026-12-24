@extends('layouts.structure', ['focusRegionalSelection' => true, 'isStructureForm' => true])
@section('structure-description', match($formType) {
    'region' => 'Informe o nome, o código e o fuso horário.',
    'unit' => 'Cadastre uma igreja ou unidade na regional escolhida.',
    'classroom' => 'Escolha o núcleo e a oferta para cadastrar a turma.',
    'offering' => 'Planeje a realização de um módulo do IBUC em um núcleo.',
    'edition' => 'Crie uma versão do currículo para reunir níveis, módulos e regulamentos.',
    'level' => $parentLevel ? 'Defina uma faixa etária do nível principal para o núcleo escolhido.' : 'Defina uma faixa etária para uma edição do currículo.',
    'module' => 'Agrupe as lições de uma etapa do currículo.',
    'rule' => 'Prepare uma versão do regulamento pedagógico da edição.',
})
@section('structure-actions')
<x-ui.button :href="$backUrl" variant="secondary" icon="arrow-left">Voltar</x-ui.button>
@endsection

@section('structure-content')
@if($formType === 'offering')
    @php
        $offeringEditionIds = $modules->pluck('curriculum_edition_id')->intersect($rules->pluck('curriculum_edition_id'));
        $offeringEditions = $editions->whereIn('id', $offeringEditionIds);
    @endphp
    @include('structure.offering-help')
@endif

@if($formType !== 'region' && $region && !$parentLevel)
    <form id="structure-region-switch" method="GET" action="{{ route($contextRoute, $contextParameters) }}" hidden>
        <input type="hidden" name="back" value="{{ $backPage }}">
        @isset($filters['q'])
            <input type="hidden" name="q" value="{{ $filters['q'] }}">
        @endisset
    </form>
@endif

<form method="POST" action="{{ route('structure.store', ['type' => $formType]) }}" class="structure-form structure-create-record" data-structure-form>
    @csrf
    @if($formType !== 'region' && $region)
        <input type="hidden" name="region_id" value="{{ $region->id }}">
        @if($parentLevel)
            @include('structure.level-placement', ['level' => null])
        @else
            @include('structure.parent-context')
        @endif
    @endif

    <section class="panel structure-create" id="cadastro" aria-label="Formulário de cadastro">
        <x-ui.form-header :title="match($formType) {
                'unit' => 'Dados do núcleo', 'classroom' => 'Dados da turma', 'offering' => 'Dados da oferta',
                'edition' => 'Dados da edição', 'level' => $parentLevel ? 'Dados do subnível' : 'Dados do nível', 'module' => 'Dados do módulo', 'rule' => 'Dados do regulamento',
                default => $structurePageTitle,
            }"
            eyebrow="CADASTRO" class="structure-create-heading">
            <img src="{{ asset('brand/cadastros/'.$formType.'.webp') }}" width="720" height="480" alt="" decoding="async">
        </x-ui.form-header>
        @if(!$region && $formType !== 'region')
            <p>Cadastre uma regional primeiro.</p>
            <x-ui.button :href="route('structure.create', ['type' => 'region'])" icon="building">Nova regional</x-ui.button>
        @else
            @include('structure.form')
            @if($formType === 'region')
                <a href="{{ $backUrl }}" class="text-link structure-cancel">Cancelar e voltar</a>
            @endif
        @endif
    </section>
</form>
@endsection
