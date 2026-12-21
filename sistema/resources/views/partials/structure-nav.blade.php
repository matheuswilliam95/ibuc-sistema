<nav class="side-nav" aria-label="Seções da organização">
    <span class="nav-heading">NOSSA COMUNIDADE</span>
    @if($canViewFamilyHome)
        <a href="{{ route('home.family') }}" @class(['nav-link', 'is-active' => $pageKey === 'family-home']) @if($pageKey === 'family-home') aria-current="page" @endif>
            <x-ui.icon name="users" /><span>Minha família</span>
        </a>
    @elseif($currentContext?->kind === 'assignment')
        <a href="{{ route('home.work', ['region' => $region?->id]) }}" @class(['nav-link', 'is-active' => $pageKey === 'work-home']) @if($pageKey === 'work-home') aria-current="page" @endif>
            <x-ui.icon name="grid" /><span>Meu trabalho</span>
        </a>
    @endif
    @if($canReadAnnouncements)
        <a href="{{ route('announcements.index', ['region' => $region?->id]) }}" @class(['nav-link', 'is-active' => $pageKey === 'announcements']) @if($pageKey === 'announcements') aria-current="page" @endif>
            <x-ui.icon name="bell" /><span>Mural de avisos</span>
        </a>
    @endif
    @if($canReadTopics)
        <a href="{{ route('topics.index', ['region' => $region?->id]) }}" @class(['nav-link', 'is-active' => $pageKey === 'topics']) @if($pageKey === 'topics') aria-current="page" @endif>
            <x-ui.icon name="message" /><span>Tópicos de turma</span>
        </a>
    @endif
    @if($canReadCalendar)
        <a href="{{ route('calendar.index') }}" @class(['nav-link', 'is-active' => $pageKey === 'calendar']) @if($pageKey === 'calendar') aria-current="page" @endif>
            <x-ui.icon name="calendar" /><span>Agenda</span>
        </a>
    @endif
    @if($canReadOrders)
        <a href="{{ route('orders.index', $currentContext->kind === 'assignment' ? ['region' => $region?->id] : []) }}" @class(['nav-link', 'is-active' => $pageKey === 'material-orders']) @if($pageKey === 'material-orders') aria-current="page" @endif>
            <x-ui.icon name="package" /><span>Pedidos de materiais</span>
        </a>
    @endif
    @if($canFulfillOrders)
        <a href="{{ route('orders.fulfillment.index', ['region' => $region?->id]) }}" @class(['nav-link', 'is-active' => $pageKey === 'material-fulfillment']) @if($pageKey === 'material-fulfillment') aria-current="page" @endif>
            <x-ui.icon name="list" /><span>Atender pedidos</span>
        </a>
    @endif
    @if($currentContext?->kind === 'assignment')
    @if($canViewOrganization)
    @foreach([
        'organization' => ['structure.index', 'Organização', 'grid'],
        'regions' => ['structure.regions', 'Regionais', 'building'],
        'units' => ['structure.units', 'Núcleos', 'building'],
        'classrooms' => ['structure.classrooms', 'Turmas', 'users'],
        'offerings' => ['structure.offerings', 'Ofertas', 'calendar'],
        'curriculum' => ['structure.curriculum', 'Currículo', 'book'],
    ] as $key => [$route, $label, $icon])
    <a href="{{ route($route, ['region' => $region?->id]) }}" @class(['nav-link', 'is-active' => $pageKey === $key]) @if($pageKey === $key) aria-current="page" @endif><x-ui.icon :name="$icon" /><span>{{ $label }}</span></a>
    @endforeach
    @endif
    @if($responsibilityUnit ?? null)
        <a href="{{ route('responsibilities.index', ['unit' => $responsibilityUnit->id, 'region' => $region?->id]) }}"
            @class(['nav-link', 'is-active' => $pageKey === 'responsibilities']) @if($pageKey === 'responsibilities') aria-current="page" @endif>
            <x-ui.icon name="users" /><span>{{ $canViewOrganization ? 'Responsáveis do núcleo' : 'Minhas designações' }}</span>
        </a>
    @endif
    @if(app(\App\Access\AccessControl::class)->permits(auth()->user(), $currentContext, 'students.view'))
        <a href="{{ route('profiles.students.index', ['region' => $region?->id]) }}" @class(['nav-link', 'is-active' => $pageKey === 'students']) @if($pageKey === 'students') aria-current="page" @endif>
            <x-ui.icon name="user" /><span>Alunos</span>
        </a>
    @endif
    @if($canViewOrganization)
        <a href="{{ route('profiles.collaborators.index', ['region' => $region?->id]) }}" @class(['nav-link', 'is-active' => $pageKey === 'collaborators']) @if($pageKey === 'collaborators') aria-current="page" @endif>
            <x-ui.icon name="users" /><span>Colaboradores</span>
        </a>
    @endif
    @if($canCreateStructure ?? false)
    <a href="{{ route('structure.create.index', ['region' => $region?->id]) }}" @class(['nav-link', 'is-active' => $pageKey === 'create']) @if($pageKey === 'create') aria-current="page" @endif><x-ui.icon name="text" /><span>Novo cadastro</span></a>
    @endif
    @if(app(\App\Access\AccessControl::class)->permits(auth()->user(), $currentContext, 'assignments.manage'))
    <a href="{{ route('access.assignments', ['region' => $region?->id]) }}" @class(['nav-link', 'is-active' => $pageKey === 'assignments']) @if($pageKey === 'assignments') aria-current="page" @endif><x-ui.icon name="lock" /><span>Atribuições</span></a>
    @endif
    @if(auth()->user() && app(\App\Accounts\PilotAccounts::class)->canManage(auth()->user(), $currentContext))
        <a href="{{ route('accounts.pilot.index', ['region' => $region?->id]) }}" @class(['nav-link', 'is-active' => $pageKey === 'pilot-accounts']) @if($pageKey === 'pilot-accounts') aria-current="page" @endif><x-ui.icon name="users" /><span>Contas do piloto</span></a>
    @endif
    @if(config('accounts.demo_enabled') && auth()->user()->demo_code === null && app(\App\Access\AccessControl::class)->permits(auth()->user(), $currentContext, 'invitations.manage'))
        <a href="{{ route('accounts.invitations', ['region' => $region?->id]) }}" @class(['nav-link', 'is-active' => $pageKey === 'invitations']) @if($pageKey === 'invitations') aria-current="page" @endif>
            <x-ui.icon name="mail" /><span>Convites</span>
        </a>
    @endif
    @if(config('accounts.demo_enabled') && auth()->user()->demo_code === null && app(\App\Access\AccessControl::class)->permits(auth()->user(), $currentContext, 'staff-invitations.manage'))
        <a href="{{ route('accounts.staff.index', ['region' => $region?->id]) }}" @class(['nav-link', 'is-active' => $pageKey === 'staff-invitations']) @if($pageKey === 'staff-invitations') aria-current="page" @endif>
            <x-ui.icon name="mail" /><span>Convites de colaboradores</span>
        </a>
    @endif
    @if(config('accounts.demo_enabled') && app(\App\Access\AccessControl::class)->permits(auth()->user(), $currentContext, 'representation.verify'))
        <a href="{{ route('representation.review.index', ['region' => $region?->id]) }}" @class(['nav-link', 'is-active' => $pageKey === 'representation']) @if($pageKey === 'representation') aria-current="page" @endif>
            <x-ui.icon name="users" /><span>Representação</span>
        </a>
    @endif
    @if(config('accounts.demo_enabled') && auth()->user()->demo_code === null && app(\App\Access\AccessControl::class)->permits(auth()->user(), $currentContext, 'enrollments.manage'))
        <a href="{{ route('enrollment.staff.index', ['region' => $region?->id]) }}" @class(['nav-link', 'is-active' => $pageKey === 'enrollments']) @if($pageKey === 'enrollments') aria-current="page" @endif>
            <x-ui.icon name="list" /><span>Matrículas</span>
        </a>
    @endif
    @elseif($currentContext?->kind === 'family')
    <a href="{{ route('access.family') }}" @class(['nav-link', 'is-active' => in_array($pageKey, ['people', 'students'], true)]) @if(in_array($pageKey, ['people', 'students'], true)) aria-current="page" @endif><x-ui.icon name="user" /><span>Meu dependente</span></a>
    @if(config('accounts.demo_enabled') && auth()->user()->demo_code === null && app(\App\Access\AccessControl::class)->permits(auth()->user(), $currentContext, 'enrollments.request'))
        <a href="{{ route('enrollment.family.index') }}" @class(['nav-link', 'is-active' => $pageKey === 'family-enrollment']) @if($pageKey === 'family-enrollment') aria-current="page" @endif>
            <x-ui.icon name="list" /><span>Minhas matrículas</span>
        </a>
    @endif
    @endif
    @if($currentContext && app(\App\Access\AccessControl::class)->permits(auth()->user(), $currentContext, 'library.view'))
        <a href="{{ route('library.index', ['region' => $region?->id]) }}" @class(['nav-link', 'is-active' => $pageKey === 'library']) @if($pageKey === 'library') aria-current="page" @endif>
            <x-ui.icon name="book" /><span>Acervo privado</span>
        </a>
    @endif
    @if(auth()->check())
    @if(auth()->user()->isPilotProvisioned())
        <a href="{{ route('accounts.credentials') }}" class="nav-link"><x-ui.icon name="user" /><span>Minha conta</span></a>
    @endif
    <a href="{{ route('access.contexts') }}" @class(['nav-link', 'is-active' => $pageKey === 'contexts']) @if($pageKey === 'contexts') aria-current="page" @endif><x-ui.icon name="users" /><span>Trocar contexto</span></a>
    @endif
    @if($showExamples)
        <a href="{{ route('access.demo') }}" class="nav-link"><x-ui.icon name="user" /><span>Contas de demonstração</span></a>
        <a href="{{ route('journeys') }}" class="nav-link"><x-ui.icon name="arrow-right" /><span>Experimentar jornadas</span></a>
        <a href="{{ route('design-system') }}" class="nav-link"><x-ui.icon name="palette" /><span>Identidade visual</span></a>
    @endif
</nav>
