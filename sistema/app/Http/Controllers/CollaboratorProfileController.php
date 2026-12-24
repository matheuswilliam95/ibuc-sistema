<?php

namespace App\Http\Controllers;

use App\Access\AccessControl;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Models\CollaboratorProfile;
use App\Organization\ResponsibilityAccess;
use App\Organization\TeamNavigation;
use App\Profiles\CollaboratorAccess;
use App\Profiles\ProfilePages;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class CollaboratorProfileController extends Controller
{
    public function __construct(
        private readonly ProfilePages $pages,
        private readonly AccessControl $access,
        private readonly CollaboratorAccess $collaborators,
    ) {}

    public function index(Request $request): View
    {
        $data = $this->pages->data($request, 'Colaboradores', 'collaborators');
        $query = $this->collaborators->assignments($data['binding']);
        if (isset($data['filters']['q'])) {
            $query->whereHas('user', fn (Builder $user) => $user->where('name', 'ilike', ProfilePages::namePattern($data['filters']['q'])));
        }
        $members = $query->orderBy('id')->simplePaginate(20)->appends($data['filters']);

        return view('profiles.collaborators.index', $data + compact('members'));
    }

    public function show(Request $request, int $assignment): View
    {
        return view('profiles.collaborators.show', $this->record($request, $assignment, 'Perfil do colaborador', false));
    }

    public function edit(Request $request, int $assignment): View
    {
        return view('profiles.collaborators.edit', $this->record($request, $assignment, 'Editar perfil do colaborador', true));
    }

    public function update(Request $request, int $assignment): RedirectResponse
    {
        $filters = DB::transaction(function () use ($request, $assignment) {
            $data = $this->record($request, $assignment, 'Editar perfil do colaborador', true);
            $fields = $request->validate([
                'preferred_name' => ['nullable', 'string', 'min:2', 'max:120'],
                'phone' => ['nullable', 'string', ProfilePages::PHONE],
            ]);
            CollaboratorProfile::updateOrCreate(['access_assignment_id' => $assignment], $fields + ['updated_by' => $request->user()->id]);
            AuditTrail::record(AuditAction::CollaboratorProfileUpdated, $request->user()->id, $assignment, $data['member'], $data['currentContext']);

            return $data['filters'];
        }, 3);

        return redirect()->route('profiles.collaborators.show', compact('assignment') + $filters)->with('status', 'Perfil do colaborador atualizado.');
    }

    private function record(Request $request, int $id, string $title, bool $edit): array
    {
        $data = $this->pages->data($request, $title, 'collaborators');
        $teamOrigin = TeamNavigation::origin($request);
        $query = $this->collaborators->assignments($data['binding']);
        if ($request->isMethod('PATCH')) {
            $query->sharedLock();
        }
        $member = $query->findOrFail($id);
        $data['filters'] += $teamOrigin;
        $teamBack = $teamOrigin ? TeamNavigation::destination($teamOrigin, $teamOrigin['team_region'] ?? null, $teamOrigin['team_unit'] ?? null, $member->user_id) : null;
        $ownsContext = $member->id === $data['binding']->id;
        $canEdit = $ownsContext || $this->access->permits($request->user(), $data['currentContext'], 'profiles.admin.update');
        abort_if($edit && ! $canEdit, 403);
        $profile = $canEdit ? CollaboratorProfile::where('access_assignment_id', $id)->first() : null;
        if ($request->isMethodSafe()) {
            AuditTrail::record(AuditAction::CollaboratorProfileViewed, $request->user()->id, $member->id, $member, $data['currentContext']);
        }
        $responsibilities = app(ResponsibilityAccess::class);
        $unit = $member->localUnit;
        $designations = $unit && $responsibilities->canView($data['binding'], $unit)
            ? $responsibilities->visible($data['binding'], $unit)->whereHas('members', fn (Builder $members) => $members->where('user_id', $member->user_id))
                ->with(['members.user', 'members.invitation', 'level', 'classrooms'])->latest('starts_at')->get()
            : collect();

        return $data + compact('member', 'profile', 'canEdit', 'designations', 'teamBack');
    }
}
