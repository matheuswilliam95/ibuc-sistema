<?php

namespace App\Http\Controllers;

use App\Access\AccessControl;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Models\AccessAssignment;
use App\Models\CollaboratorProfile;
use App\Models\GuardianLink;
use App\Organization\ResponsibilityAccess;
use App\Profiles\ProfilePages;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

final class CollaboratorProfileController extends Controller
{
    public function __construct(private readonly ProfilePages $pages, private readonly AccessControl $access) {}

    public function index(Request $request): View
    {
        $data = $this->pages->data($request, 'Colaboradores', 'collaborators');
        $query = $this->assignments($data['binding']);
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

    private function assignments(AccessAssignment|GuardianLink $context): Builder
    {
        abort_unless($context instanceof AccessAssignment, 403);
        $query = AccessAssignment::inEffect()->whereHas('user', fn (Builder $user) => $user->where('is_active', true))
            ->with(['user:id,name', 'region:id,name,timezone', 'localUnit:id,name,region_id', 'classroom:id,name']);

        return match ($context->role) {
            'regional_director' => $query->where('region_id', $context->region_id),
            'secretary', 'local_director' => $query->where('local_unit_id', $context->local_unit_id),
            'coordinator' => $query->where('classroom_id', $context->classroom_id),
            default => $query->whereKey($context->id),
        };
    }

    private function record(Request $request, int $id, string $title, bool $edit): array
    {
        $data = $this->pages->data($request, $title, 'collaborators');
        $query = $this->assignments($data['binding']);
        if ($request->isMethod('PATCH')) {
            $query->sharedLock();
        }
        $member = $query->findOrFail($id);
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

        return $data + compact('member', 'profile', 'canEdit', 'designations');
    }
}
