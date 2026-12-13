@extends('layouts.structure', ['focusRegionalSelection' => true])
@section('structure-description', 'Escolha a área que deseja consultar ou organizar nesta regional.')
@section('structure-actions')
<x-ui.button :href="route('structure.regions', ['region' => $region?->id])" icon="arrow-right">Ver regionais</x-ui.button>
@can('create', [\App\Models\Region::class, $currentContext, 'region', $region])
<x-ui.button :href="route('structure.create', ['type' => 'region', 'region' => $region?->id])" variant="secondary" icon="building">Nova regional</x-ui.button>
@endcan
@endsection

@section('structure-content')
@php
    $destinations = [
        'units' => [
            'route' => 'structure.units',
            'title' => 'Núcleos',
            'illustration' => 'unit',
            'summary' => 'Consulte as igrejas e unidades da regional.',
            'action' => 'Abrir núcleos',
            'count' => '{0} Nenhum núcleo|{1} :count núcleo|[2,*] :count núcleos',
            'help' => [
                'title' => 'O que encontro em Núcleos?',
                'description' => 'A lista reúne as igrejas e unidades da regional. Cada núcleo pode ter várias turmas.',
                'example' => 'Use Núcleos para encontrar a unidade em que funcionam as turmas da Igreja Jardim.',
                'alt' => 'Uma igreja conectada a três espaços de aula.',
            ],
        ],
        'classrooms' => [
            'route' => 'structure.classrooms',
            'title' => 'Turmas',
            'illustration' => 'classroom',
            'summary' => 'Encontre as turmas por núcleo e nível.',
            'action' => 'Abrir turmas',
            'count' => '{0} Nenhuma turma|{1} :count turma|[2,*] :count turmas',
            'help' => [
                'title' => 'O que encontro em Turmas?',
                'description' => 'A lista mostra o núcleo, o nível e a capacidade de cada turma. Você pode buscar pelo nome ou filtrar por núcleo.',
                'example' => 'Selecione o Núcleo Jardim para localizar a turma Sementes.',
                'alt' => 'Um professor e quatro alunos estudam juntos ao redor de uma Bíblia aberta.',
            ],
        ],
        'offerings' => [
            'route' => 'structure.offerings',
            'title' => 'Ofertas',
            'illustration' => 'offering',
            'summary' => 'Consulte módulos, períodos e vagas planejadas.',
            'action' => 'Abrir ofertas',
            'count' => '{0} Nenhuma oferta|{1} :count oferta|[2,*] :count ofertas',
            'help' => [
                'title' => 'O que encontro em Ofertas?',
                'description' => 'Cada oferta indica o módulo planejado, em qual núcleo ele será ministrado, o período e a capacidade total.',
                'example' => 'Consulte as datas do módulo Histórias de Jesus no Núcleo Jardim.',
                'alt' => 'Livro de estudo, calendário e igreja onde ocorrerão as aulas.',
            ],
        ],
        'curriculum' => [
            'route' => 'structure.curriculum',
            'title' => 'Currículo',
            'illustration' => 'edition',
            'summary' => 'Acompanhe as edições, os níveis e os módulos.',
            'action' => 'Abrir currículo',
            'count' => '{0} Nenhuma edição|{1} :count edição|[2,*] :count edições',
            'help' => [
                'title' => 'O que encontro em Currículo?',
                'description' => 'Cada edição reúne os níveis, os módulos e os regulamentos de uma versão do currículo.',
                'example' => 'Abra uma edição para conferir as faixas de idade e a sequência dos módulos.',
                'alt' => 'Fichário com divisórias para organizar os níveis e os módulos do currículo.',
            ],
        ],
        'create' => [
            'route' => 'structure.create.index',
            'title' => 'Novo cadastro',
            'illustration' => 'rule',
            'summary' => 'Escolha o que deseja adicionar à estrutura.',
            'action' => 'Escolher tipo',
            'help' => [
                'title' => 'Como começo um cadastro?',
                'description' => 'Escolha entre os tipos permitidos para o seu contexto. Cada opção abre um formulário próprio.',
                'example' => 'Para adicionar uma turma, escolha Turma e preencha os vínculos e os dados solicitados.',
                'alt' => 'Prancheta com uma lista de itens e um marcador de data.',
            ],
        ],
    ];
    $regionQuery = ['region' => $region?->id];
@endphp

<section class="structure-destinations" aria-label="Áreas da organização">
    @foreach($destinations as $key => $destination)
        @continue($key === 'create' && !$canCreateStructure)
        <x-structure.destination-card
            :title="$destination['title']" :illustration="$destination['illustration']" :summary="$destination['summary']"
            :href="route($destination['route'], $regionQuery)" :action="$destination['action']"
            :help-id="'organizacao-ajuda-'.$key" :help="$destination['help']"
            :count-label="isset($counts[$key]) ? trans_choice($destination['count'], $counts[$key]) : null"
        />
    @endforeach
</section>
@endsection
