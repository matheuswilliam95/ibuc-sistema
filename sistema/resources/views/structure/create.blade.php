@extends('layouts.structure', ['focusRegionalSelection' => true, 'isStructureForm' => true])
@section('structure-description', match($formType) {
    'region' => 'Informe o nome, o código e o fuso horário.',
    'unit' => 'Cadastre uma igreja ou unidade na regional escolhida.',
    'classroom' => 'Escolha o núcleo e a oferta para cadastrar a turma.',
    'offering' => 'Planeje a realização de um módulo do IBUC em um núcleo.',
    default => 'Escolha os vínculos e preencha os dados do cadastro.',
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

@if($formType !== 'region' && $region)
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
        @include('structure.parent-context')
    @endif

    <section class="panel structure-create" id="cadastro" aria-label="Formulário de cadastro">
        <x-ui.form-header :title="match($formType) { 'unit' => 'Dados do núcleo', 'classroom' => 'Dados da turma', 'offering' => 'Dados da oferta', default => $structurePageTitle }"
            eyebrow="CADASTRO" class="structure-create-heading">
            <img src="{{ asset('brand/cadastros/'.$formType.'.webp') }}" width="720" height="480" alt="" decoding="async">
        </x-ui.form-header>
        @if(!$region && $formType !== 'region')
            <p>Cadastre uma regional primeiro.</p>
            <x-ui.button :href="route('structure.create', ['type' => 'region'])" icon="building">Nova regional</x-ui.button>
        @else
            @include('structure.form')
            @unless(in_array($formType, ['unit', 'classroom', 'offering'], true))
                <a href="{{ $backUrl }}" class="text-link structure-cancel">Cancelar e voltar</a>
            @endunless
        @endif
    </section>
</form>
@endsection
