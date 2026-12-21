<?php

namespace App\Http\Controllers;

use App\Access\AccessControl;
use App\Access\AssignmentManager;
use App\Access\RoleCatalog;
use App\Accounts\AccountInput;
use App\Accounts\StaffInvitations;
use App\Models\Classroom;
use App\Models\LocalUnit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class StaffInvitationsController extends Controller
{
    public function __construct(private readonly AccessControl $access, private readonly StaffInvitations $staff, private readonly AssignmentManager $assignments) {}

    public function index(Request $request): View
    {
        $data = $this->data($request, 'Convites de colaboradores');
        $invitations = $this->staff->inScope($request->user(), $data['currentContext'])
            ->with(['link.localUnit', 'assignment.user:id,name,email_verified_at,pilot_provisioned_by', 'classroom:id,name'])->latest('id')->simplePaginate(20)->withQueryString();

        return view('staff.index', $data + compact('invitations'));
    }

    public function create(Request $request): View
    {
        $data = $this->data($request, 'Convidar colaborador');
        $actor = $request->user();
        $context = $data['currentContext'];
        $units = $this->access->query($actor, $context, LocalUnit::class)->orderBy('name')->get();
        $classrooms = $this->access->query($actor, $context, Classroom::class)->with(['localUnit:id,name', 'offering:id,name'])->orderBy('name')->get();
        $holders = $this->assignments->manageable($actor, $context)->inEffect()->where('is_substitute', false)
            ->whereHas('user', fn ($user) => $user->where('is_active', true))->with(['user:id,name', 'localUnit:id,name', 'classroom:id,name'])->orderBy('id')->get();

        return view('staff.create', $data + compact('units', 'classrooms', 'holders') + ['requestKey' => (string) Str::uuid()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->data($request, 'Convidar colaborador');
        $request->merge(['email' => AccountInput::email($request->input('email'))]);
        $fields = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'], 'email' => AccountInput::emailRules(),
            'role' => ['required', Rule::in($data['roles'])], 'local_unit_id' => ['required', 'integer', 'min:1'],
            'classroom_id' => ['nullable', 'integer', 'min:1'], 'replaces_assignment_id' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['required', 'date_format:Y-m-d\TH:i'], 'ends_at' => ['nullable', 'date_format:Y-m-d\TH:i'],
            'request_key' => ['required', 'uuid'],
        ]);
        $this->staff->send($request->user(), $data['currentContext'], $fields);

        return redirect()->route('accounts.staff.index', $data['filters'])->with('status', 'Convite registrado na caixa de demonstração.');
    }

    public function cancel(Request $request, int $invitation): RedirectResponse
    {
        $data = $this->data($request, 'Convites de colaboradores');
        $this->staff->cancel($request->user(), $data['currentContext'], $invitation);

        return redirect()->route('accounts.staff.index', $data['filters'])->with('status', 'Convite cancelado.');
    }

    public function review(Request $request, int $invitation): View
    {
        $data = $this->data($request, 'Aprovar atribuição');
        $record = $this->staff->inScope($request->user(), $data['currentContext'])->whereNotNull('assignment_id')
            ->with(['link.localUnit', 'assignment.user:id,name,email_verified_at,pilot_provisioned_by', 'replaces.user:id,name', 'classroom:id,name'])->findOrFail($invitation);

        return view('staff.review', $data + compact('record'));
    }

    public function approve(Request $request, int $invitation): RedirectResponse
    {
        $data = $this->data($request, 'Aprovar atribuição');
        $record = $this->staff->inScope($request->user(), $data['currentContext'])->whereNotNull('assignment_id')->findOrFail($invitation);
        $fields = $request->validate(['reference' => ['required', 'string', 'regex:/\ADEMO-[A-Z0-9-]{3,35}\z/']]);
        $this->assignments->approve($request->user(), $data['currentContext'], $record->assignment_id, $fields['reference']);

        return redirect()->route('accounts.staff.index', $data['filters'])->with('status', 'Atribuição aprovada. O acesso começa na vigência após o segundo fator.');
    }

    private function data(Request $request, string $title): array
    {
        $actor = $request->user();
        $context = $this->access->current($actor);
        $source = $this->staff->source($actor, $context);
        $filters = $request->validate(['region' => ['nullable', 'integer', 'min:1'], 'page' => ['nullable', 'integer', 'min:1']]);
        abort_if(isset($filters['region']) && (int) $filters['region'] !== $source->region_id, 404);

        return ['structurePageTitle' => $title, 'pageKey' => 'staff-invitations', 'regions' => collect(), 'region' => $source->region,
            'currentContext' => $context, 'contextLabel' => $this->access->label($actor, $context),
            'roles' => RoleCatalog::delegates($source->role), 'filters' => ['region' => $source->region_id] + array_filter($filters)];
    }
}
