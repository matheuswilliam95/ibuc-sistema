@extends('layouts.structure', ['focusRegionalSelection' => true])
@section('structure-description', $curriculumUnit ? 'Níveis disponíveis para '.$curriculumUnit->name : 'Consulte e organize as edições do currículo da regional.')

@php
    $newEditionUrl = route('structure.create', ['type' => 'edition', 'region' => $region?->id, 'back' => 'curriculum']);
@endphp

@section('structure-actions')
    @if($editions->isNotEmpty())
        @can('create', [\App\Models\Region::class, $currentContext, 'edition', $region])
            <x-ui.button :href="$newEditionUrl" icon="plus">Nova edição</x-ui.button>
        @endcan
    @endif
@endsection

@section('structure-content')
    <x-ui.alert tone="info" title="Como o currículo é organizado?">
        <p>A edição é uma versão do currículo da regional. Seus níveis indicam as faixas etárias, os módulos agrupam as lições e os regulamentos reúnem as regras pedagógicas.</p>
        <p>Para planejar uma oferta, escolha um módulo e um regulamento da mesma edição.</p>
    </x-ui.alert>

    <section id="curriculo" class="structure-curriculum" aria-label="Edições do currículo">
        @forelse($editions as $edition)
            @php
                $editionQuery = ['region' => $region->id, 'back' => 'curriculum', 'edition' => $edition->id, 'unit' => $curriculumUnit?->id];
                $mainLevels = $edition->levels->whereNull('parent_level_id');
                $sublevels = $edition->levels->whereNotNull('parent_level_id')->groupBy('parent_level_id');
            @endphp
            <article id="edicao-{{ $edition->id }}" class="panel structure-record" aria-labelledby="edicao-{{ $edition->id }}-nome">
                <div class="structure-record-heading">
                    <span class="structure-record-icon"><x-ui.icon name="book" :size="24" /></span>
                    <div>
                        <h2 id="edicao-{{ $edition->id }}-nome">{{ $edition->name }}</h2>
                        <p class="structure-record-code">{{ $edition->code }} · Versão {{ $edition->version }}</p>
                    </div>
                    <x-ui.badge tone="warning" class="structure-record-status">Rascunho</x-ui.badge>
                </div>
                @if(filled($edition->source_reference))
                    <p class="structure-curriculum-note">Referência da edição · {{ $edition->source_reference }}</p>
                @endif

                <div class="structure-curriculum-group">
                    <div class="structure-curriculum-group-heading">
                        <h3><x-ui.icon name="users" :size="18" /> Níveis</h3>
                        @can('create', [\App\Models\Region::class, $currentContext, 'level', $region])
                            <x-ui.button :href="route('structure.create', ['type' => 'level'] + $editionQuery)" variant="secondary" size="sm" icon="plus">Novo nível</x-ui.button>
                        @endcan
                    </div>
                    @if($mainLevels->isEmpty())
                        <p class="structure-curriculum-note">Nenhum nível cadastrado nesta edição.</p>
                    @else
                        <ul class="structure-levels" role="list">
                            @foreach($mainLevels as $level)
                                <li>
                                    @php($levelTone = 'level-'.min(4, max(1, $level->position)))
                                    @include('structure.level-summary')
                                    @if($sublevels->has($level->id))
                                        <ul class="structure-sublevels" role="list" aria-label="Subníveis de {{ $level->name }}">
                                            @foreach($sublevels->get($level->id) as $child)
                                                <li>@include('structure.level-summary', ['level' => $child])</li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>

                <div class="structure-curriculum-group">
                    <div class="structure-curriculum-group-heading">
                        <h3><x-ui.icon name="book" :size="18" /> Módulos</h3>
                        @can('create', [\App\Models\Region::class, $currentContext, 'module', $region])
                            <x-ui.button :href="route('structure.create', ['type' => 'module'] + $editionQuery)" variant="secondary" size="sm" icon="plus">Novo módulo</x-ui.button>
                        @endcan
                    </div>
                    @if($edition->modules->isEmpty())
                        <p class="structure-curriculum-note">Nenhum módulo cadastrado nesta edição.</p>
                    @else
                        <ul class="structure-curriculum-items" role="list">
                            @foreach($edition->modules as $module)
                                <li><strong>{{ $module->name }}</strong><span>{{ $module->code }} · {{ trans_choice('{1} :count lição|[2,*] :count lições', $module->lesson_count) }}</span></li>
                            @endforeach
                        </ul>
                    @endif
                </div>

                <div class="structure-curriculum-group">
                    <div class="structure-curriculum-group-heading">
                        <h3><x-ui.icon name="list" :size="18" /> Regulamentos</h3>
                        @can('create', [\App\Models\Region::class, $currentContext, 'rule', $region])
                            <x-ui.button :href="route('structure.create', ['type' => 'rule'] + $editionQuery)" variant="secondary" size="sm" icon="plus">Novo regulamento</x-ui.button>
                        @endcan
                    </div>
                    @if($edition->rules->isEmpty())
                        <p class="structure-curriculum-note">Nenhum regulamento cadastrado nesta edição.</p>
                    @else
                        <ul class="structure-curriculum-items" role="list">
                            @foreach($edition->rules as $rule)
                                <li><strong>Versão {{ $rule->version }}</strong><x-ui.badge>Rascunho</x-ui.badge></li>
                            @endforeach
                        </ul>
                        <p class="structure-curriculum-note">As regras de idade, transição e vigência seguem em preparação.</p>
                    @endif
                </div>
            </article>
        @empty
            <div class="panel structure-record structure-record-empty">
                <img class="structure-registration-art" src="{{ asset('brand/cadastros/edition.webp') }}" width="720" height="480" alt="" decoding="async">
                <div class="structure-record-empty-content">
                    @if($region)
                        <h2>O currículo começa com uma edição</h2>
                        <p>Cadastre a edição e depois adicione os níveis, os módulos e o regulamento.</p>
                        @can('create', [\App\Models\Region::class, $currentContext, 'edition', $region])
                            <x-ui.button :href="$newEditionUrl" icon="plus">Nova edição</x-ui.button>
                        @endcan
                    @else
                        <h2>Nenhuma regional disponível</h2>
                        <p>Cadastre uma regional para começar a organizar seu currículo.</p>
                        @can('create', [\App\Models\Region::class, $currentContext, 'region', $region])
                            <x-ui.button :href="route('structure.create', ['type' => 'region', 'back' => 'curriculum'])" icon="plus">Nova regional</x-ui.button>
                        @endcan
                    @endif
                </div>
            </div>
        @endforelse
    </section>
@endsection
