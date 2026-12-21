<?php

namespace App\Http\Controllers;

use App\Access\AccessControl;
use App\Access\AssignmentManager;
use App\Access\LeadershipAppointments;
use App\Accounts\AccountInput;
use App\Models\AccessAssignment;
use App\Models\Region;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

final class AssignmentsController extends Controller
{
    private const REVOKED = 'Atribuição revogada. As próximas operações que dependiam dela serão recusadas.';

    public function __construct(
        private readonly AccessControl $access,
        private readonly AssignmentManager $manager,
        private readonly LeadershipAppointments $leadership,
    ) {}

    public function index(Request $request): View
    {
        $data = $this->page($request, 'Atribuições');
        $binding = $this->access->resolve($request->user(), $data['currentContext']);
        abort_unless($binding instanceof AccessAssignment, 403);

        return $this->listing($request, $data, $binding->region_id, regionalPage: false);
    }

    public function regional(Request $request, int $region): View
    {
        $data = $this->page($request, 'Atribuições da regional', $region);
        $data['pageKey'] = 'regions';

        return $this->listing($request, $data, $region, regionalPage: true);
    }

    private function listing(Request $request, array $data, ?int $regionId, bool $regionalPage): View
    {
        $actor = $request->user();
        $context = $data['currentContext'];
        $canManageLeadership = $this->leadership->canManage($actor, $context);

        return view('access.assignments', $data + [
            'regionalPage' => $regionalPage,
            'globalAssignments' => $regionId === null,
            'canManageLeadership' => $canManageLeadership,
            'canRegisterApprover' => $regionId === null && $canManageLeadership && $this->leadership->canRegisterInitialApprover($actor),
            'assignments' => $this->manager->manageable($actor, $context)
                ->where('region_id', $regionId)
                ->with(['user:id,name', 'region', 'localUnit', 'classroom'])->orderBy('id')->get(),
        ]);
    }

    public function create(Request $request, string $kind): View|RedirectResponse
    {
        $initial = $kind === 'segunda-conta';
        $data = $this->page($request, $initial ? 'Cadastrar segunda conta aprovadora' : 'Nomear Direção regional');
        abort_unless($this->leadership->canManage($request->user(), $data['currentContext']), 403);
        abort_if($initial && ! $this->leadership->canRegisterInitialApprover($request->user()), 409);
        if (! $initial) {
            if (! $request->filled('region')) {
                return redirect()->route('structure.regions');
            }
            $data['pageKey'] = 'regions';
        }

        return view('access.leadership-create', $data + ['kind' => $kind, 'initial' => $initial, 'requestKey' => (string) Str::uuid()]);
    }

    public function store(Request $request, string $kind): RedirectResponse
    {
        abort_if($kind === 'direcao-regional' && ! $request->filled('region'), 404);
        $data = $this->page($request, 'Atribuições');
        $region = $kind === 'segunda-conta' ? null : $data['region'];
        $request->merge(['email' => AccountInput::email($request->input('email'))]);
        $fields = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => AccountInput::loginEmailRules(),
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'ends_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'reason' => ['required', 'string', 'min:10', 'max:500'],
            'request_key' => ['required', 'uuid'],
        ]);
        $appointment = $this->leadership->request($request->user(), $data['currentContext'], $region, $fields);

        return redirect()->route('access.leadership.review', ['assignment' => $appointment->id, 'region' => $data['region']?->id])
            ->with('status', 'Solicitação registrada para conferência.');
    }

    public function review(Request $request, int $assignment): View
    {
        $data = $this->page($request, 'Conferir nomeação');
        $actor = $request->user();
        abort_unless($this->leadership->canManage($actor, $data['currentContext']), 403);
        $appointment = $this->manager->manageable($actor, $data['currentContext'])
            ->where('pilot_grant', false)
            ->where(fn ($query) => $query->where('initial_approver', true)->orWhere('role', 'regional_director'))
            ->with(['user', 'region', 'leadershipLink'])->findOrFail($assignment);
        if ($appointment->region_id !== null) {
            $data['pageKey'] = 'regions';
        }
        $region = $appointment->region ?? $data['region'];
        $recordRoute = ['assignment' => $appointment->id, 'region' => $region?->id];

        return view('access.leadership-review', compact('appointment', 'recordRoute', 'region') + $data);
    }

    public function approve(Request $request, int $assignment): RedirectResponse
    {
        $data = $this->page($request, 'Atribuições');
        $reference = $request->validate(['reference' => ['required', 'string', 'min:5', 'max:250']])['reference'];
        $appointment = $this->leadership->approveRegional($request->user(), $data['currentContext'], $assignment, $reference);

        return redirect()->route('access.leadership.review', ['assignment' => $assignment, 'region' => $appointment->region_id])
            ->with('status', 'Direção regional aprovada. O contexto estará disponível durante a vigência.');
    }

    public function renew(Request $request, int $assignment): RedirectResponse
    {
        $data = $this->page($request, 'Atribuições');
        $this->leadership->renew($request->user(), $data['currentContext'], $assignment);

        return redirect()->route('access.leadership.review', ['assignment' => $assignment, 'region' => $data['region']?->id])
            ->with('status', 'Novo convite preparado para entrega.');
    }

    public function revoke(Request $request, int $assignment): RedirectResponse
    {
        $request->validate(['region' => ['nullable', 'integer']]);
        $this->manager->revoke($request->user(), $this->access->current($request->user()), $assignment);

        return redirect()->route('access.assignments', ['region' => $request->integer('region') ?: null])->with('status', self::REVOKED);
    }

    public function revokeRegional(Request $request, int $region, int $assignment): RedirectResponse
    {
        $data = $this->page($request, 'Atribuições da regional', $region);
        $this->manager->revoke($request->user(), $data['currentContext'], $assignment, $region);

        return redirect()->route('access.assignments.regional', ['region' => $region])->with('status', self::REVOKED);
    }

    private function page(Request $request, string $title, ?int $fixedRegion = null): array
    {
        $actor = $request->user();
        $context = $this->access->current($actor);
        $filter = $request->validate(['region' => ['nullable', 'integer', 'min:1']]);
        $regionId = isset($filter['region']) ? (int) $filter['region'] : $fixedRegion;
        abort_if($fixedRegion !== null && $regionId !== $fixedRegion, 404);
        $regions = $this->access->query($actor, $context, Region::class)->orderBy('name')->get();
        $region = $regionId === null ? $regions->first() : $regions->firstWhere('id', $regionId);
        abort_if($regionId !== null && ! $region, 404);

        return ['structurePageTitle' => $title, 'pageKey' => 'assignments', 'regions' => $regions, 'region' => $region,
            'contextRoute' => 'access.assignments', 'contextParameters' => [],
            'currentContext' => $context, 'contextLabel' => $this->access->label($actor, $context), 'canCreateStructure' => false];
    }
}
