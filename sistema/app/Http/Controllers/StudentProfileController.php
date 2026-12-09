<?php

namespace App\Http\Controllers;

use App\Access\AccessControl;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Models\AccessAssignment;
use App\Models\Person;
use App\Models\StudentProfile;
use App\Profiles\ProfilePages;
use App\Profiles\StudentProfiles;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class StudentProfileController extends Controller
{
    public function __construct(private readonly AccessControl $access, private readonly ProfilePages $pages, private readonly StudentProfiles $profiles) {}

    public function index(Request $request): View
    {
        $data = $this->pages->data($request, 'Alunos', 'students');
        abort_unless($data['binding'] instanceof AccessAssignment, 403);
        $query = $this->access->query($request->user(), $data['currentContext'], Person::class);
        if (isset($data['filters']['q'])) {
            $query->where('name', 'ilike', ProfilePages::namePattern($data['filters']['q']));
        }
        $students = $query->select('id', 'name')->orderBy('name')->orderBy('id')->simplePaginate(20)->appends($data['filters']);

        return view('profiles.students.index', $data + compact('students'));
    }

    public function show(Request $request, int $person): View
    {
        return view('profiles.students.show', $this->record($request, $person, 'Perfil do aluno', false));
    }

    public function edit(Request $request, int $person): View
    {
        return view('profiles.students.edit', $this->record($request, $person, 'Editar perfil do aluno', true));
    }

    public function update(Request $request, int $person): RedirectResponse
    {
        $filters = DB::transaction(function () use ($request, $person) {
            $data = $this->record($request, $person, 'Editar perfil do aluno', true);
            $unit = $data['unit'];
            $fields = $request->validate([
                'birth_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.now($unit->region->timezone)->toDateString()],
                'city' => ['required_with:state', 'nullable', 'string', 'min:2', 'max:120'],
                'state' => ['required_with:city', 'nullable', Rule::in(explode(' ', 'AC AL AP AM BA CE DF ES GO MA MT MS MG PA PB PR PE PI RJ RN RS RO RR SC SP SE TO'))],
                'phones' => ['sometimes', 'array'], 'phones.*' => ['nullable', 'string', ProfilePages::PHONE],
            ]);
            if (array_diff_key($fields['phones'] ?? [], $data['guardians']->keyBy('id')->all())) {
                throw ValidationException::withMessages(['phones' => 'Atualize a página e confira os responsáveis vigentes.']);
            }

            $profile = StudentProfile::updateOrCreate(['person_id' => $person, 'local_unit_id' => $unit->id],
                Arr::only($fields, ['birth_date', 'city', 'state']) + ['updated_by' => $request->user()->id]);
            foreach ($fields['phones'] ?? [] as $linkId => $phone) {
                $profile->contacts()->updateOrCreate(['guardian_link_id' => (int) $linkId], ['person_id' => $person, 'phone' => $phone]);
            }
            AuditTrail::record(AuditAction::StudentProfileUpdated, $request->user()->id, $person, $unit, $data['currentContext']);

            return $data['filters'];
        }, 3);

        return redirect()->route('profiles.students.show', ['person' => $person] + $filters)->with('status', 'Perfil do aluno atualizado.');
    }

    private function record(Request $request, int $id, string $title, bool $edit): array
    {
        $data = $this->pages->data($request, $title, 'students');
        $actor = $request->user();
        $context = $data['currentContext'];
        $binding = $data['binding'];
        $canEdit = $binding instanceof AccessAssignment && $this->access->permits($actor, $context, 'profiles.admin.update');
        abort_if($edit && ! $canEdit, 403);
        $query = $this->access->query($actor, $context, Person::class)->select('id', 'name');
        if (DB::transactionLevel() > 0 && $request->isMethod('PATCH')) {
            $query->lockForUpdate();
        }
        $student = $query->findOrFail($id);
        $classrooms = $this->profiles->classrooms($actor, $context, $student, $binding);
        $unit = $this->profiles->administrativeUnit($actor, $context, $binding, $classrooms);
        $profile = $unit ? StudentProfile::where('person_id', $id)->where('local_unit_id', $unit->id)->first() : null;
        $guardianQuery = $unit ? $this->profiles->guardians($student, $unit, $binding)->with('guardian:id,name')->orderBy('id') : null;
        if ($guardianQuery && $request->isMethod('PATCH')) {
            $guardianQuery->sharedLock();
        }
        $guardians = $guardianQuery?->get() ?? collect();
        $contacts = $profile?->contacts()->whereIn('guardian_link_id', $guardians->modelKeys())->get()->keyBy('guardian_link_id') ?? collect();
        if ($request->isMethodSafe()) {
            AuditTrail::record(AuditAction::StudentProfileViewed, $actor->id, $student->id, $unit ?? $binding, $context);
        }

        return $data + ['student' => $student, 'classrooms' => $classrooms->with('localUnit:id,name')->orderBy('name')->get(),
            'unit' => $unit, 'profile' => $profile, 'guardians' => $guardians, 'contacts' => $contacts, 'canEdit' => $canEdit];
    }
}
