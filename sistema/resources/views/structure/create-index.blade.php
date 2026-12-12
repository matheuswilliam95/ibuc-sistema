@extends('layouts.structure', ['focusRegionalSelection' => true])
@section('structure-description', 'Escolha um cadastro ou toque no ícone de informação para entender quando usar cada opção.')
@section('structure-content')
@php
    $registrationHelp = [
        'region' => [
            'summary' => 'Organize os núcleos de uma área.',
            'title' => 'O que é uma regional?',
            'description' => 'A regional coordena os núcleos de uma área e tem administração, agenda e fuso horário próprios.',
            'example' => 'A Regional Vale Verde reúne os núcleos Jardim, Lagoa e Central. Cada núcleo tem suas próprias turmas.',
            'alt' => 'Mapa com três igrejas ligadas por caminhos dentro do mesmo limite regional.',
        ],
        'unit' => [
            'summary' => 'Cadastre uma igreja ou unidade local.',
            'title' => 'O que é um núcleo?',
            'description' => 'É a igreja ou unidade em que as atividades acontecem. O núcleo pertence à regional selecionada e pode reunir várias turmas.',
            'example' => 'No Núcleo Jardim, as turmas Sementes e Caminhos estudam na mesma igreja.',
            'alt' => 'Uma igreja conectada a três espaços de aula.',
        ],
        'edition' => [
            'summary' => 'Prepare uma versão do currículo.',
            'title' => 'O que é uma edição?',
            'description' => 'A edição reúne os níveis, os módulos e os regulamentos de uma versão do currículo. Uma nova edição começa em rascunho.',
            'example' => 'Estudos Bíblicos 2027, versão 1, agrupa o conteúdo planejado para esse currículo.',
            'alt' => 'Fichário com divisórias para organizar o currículo, ao lado de uma edição anterior.',
        ],
        'level' => [
            'summary' => 'Defina uma faixa etária do currículo.',
            'title' => 'O que é um nível?',
            'description' => 'O nível indica a faixa de idade a que um grupo de turmas se destina. Ao cadastrar, informe a ordem na edição e as idades mínima e máxima.',
            'example' => 'Na edição de demonstração, o Nível 2 atende crianças de 6 a 8 anos.',
            'alt' => 'Livros em quatro degraus representam as etapas do currículo.',
        ],
        'module' => [
            'summary' => 'Agrupe lições em uma etapa de estudo.',
            'title' => 'O que é um módulo?',
            'description' => 'É um bloco de lições de uma edição. O cadastro indica sua posição na sequência de estudos e quantas lições ele reúne.',
            'example' => 'O módulo Histórias de Jesus reúne 12 lições. Para planejar onde e quando ensiná-lo, crie uma oferta.',
            'alt' => 'Caderno aberto acompanhado por três cartões de lições em sequência.',
        ],
        'rule' => [
            'summary' => 'Prepare uma versão das regras pedagógicas.',
            'title' => 'O que é um regulamento?',
            'description' => 'É a versão das regras de uma edição, como a data de referência da idade e a passagem entre níveis. O cadastro abre um rascunho para revisão.',
            'example' => 'A coordenação pode revisar qual data do ano será usada para calcular a idade na matrícula.',
            'alt' => 'Documento de regras com itens para conferência e um marcador de data.',
        ],
        'offering' => [
            'summary' => 'Planeje um módulo em um núcleo.',
            'title' => 'O que é uma oferta?',
            'description' => 'A oferta define onde e quando um módulo será ministrado. Escolha o núcleo, o módulo, o regulamento da mesma edição, o período previsto e a capacidade total.',
            'example' => 'O Núcleo Jardim planeja Histórias de Jesus de março a maio, com 40 vagas para distribuir entre turmas.',
            'alt' => 'Livro de estudo, calendário com um período destacado e igreja onde ocorrerão as aulas.',
        ],
        'classroom' => [
            'summary' => 'Crie um grupo de alunos de um nível.',
            'title' => 'O que é uma turma?',
            'description' => 'A turma reúne alunos de um nível dentro de uma oferta. Ela tem capacidade própria e usa o núcleo e a edição da oferta escolhida.',
            'example' => 'Sementes é uma turma de Nível 2 com 20 vagas na oferta de Histórias de Jesus do Núcleo Jardim.',
            'alt' => 'Um professor e quatro alunos estudam juntos ao redor de uma Bíblia aberta.',
        ],
    ];
    $createQuery = ['region' => $region?->id, 'back' => $backPage] + array_intersect_key($filters, array_flip(['unit', 'q']));
@endphp

<section class="structure-destinations" aria-label="Tipos de cadastro">
    @foreach($formLabels as $type => $label)
        @continue(!$region && $type !== 'region')
        @php
            $help = $registrationHelp[$type];
            $helpId = 'cadastro-ajuda-'.$type;
            $illustrationUrl = asset('brand/cadastros/'.$type.'.webp');
        @endphp
        <article class="panel structure-registration-choice">
            <div class="structure-registration-content">
                <div class="structure-registration-title">
                    <h2>{{ $label }}</h2>
                    <button type="button" class="icon-button structure-registration-help-trigger" data-open-dialog="{{ $helpId }}"
                        aria-label="Entender cadastro de {{ mb_strtolower($label) }}" aria-haspopup="dialog" aria-controls="{{ $helpId }}">
                        <x-ui.icon name="info" :size="22" />
                    </button>
                </div>
                <p>{{ $help['summary'] }}</p>
                <x-ui.button :href="route('structure.create', ['type' => $type] + $createQuery)" size="sm" icon="plus"
                    class="structure-registration-create" aria-label="Criar novo cadastro de {{ mb_strtolower($label) }}">Criar novo</x-ui.button>
            </div>
            <div class="structure-registration-visual">
                <img class="structure-registration-art" src="{{ $illustrationUrl }}" width="720" height="480"
                    alt="" loading="lazy" decoding="async">
            </div>
            <dialog id="{{ $helpId }}" class="structure-registration-help" aria-labelledby="{{ $helpId }}-titulo" aria-describedby="{{ $helpId }}-descricao">
                <div class="dialog-heading">
                    <h2 id="{{ $helpId }}-titulo">{{ $help['title'] }}</h2>
                    <button type="button" class="icon-button" data-close-dialog aria-label="Fechar ajuda" autofocus>
                        <x-ui.icon name="close" />
                    </button>
                </div>
                <img src="{{ $illustrationUrl }}" width="720" height="480"
                    alt="{{ $help['alt'] }}" loading="lazy" decoding="async">
                <p id="{{ $helpId }}-descricao">{{ $help['description'] }}</p>
                <p class="structure-registration-example"><strong>Exemplo</strong> {{ $help['example'] }}</p>
            </dialog>
        </article>
    @endforeach
</section>
@endsection
