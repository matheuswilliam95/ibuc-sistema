<?php

namespace App\Http\Controllers;

use App\Access\AccessControl;
use App\Enrollment\EnrollmentAccess;
use App\Enrollment\EnrollmentOperations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class FamilyEnrollmentController extends Controller
{
    public function __construct(private readonly AccessControl $access, private readonly EnrollmentAccess $enrollments) {}

    public function index(Request $request): View
    {
        $data = $this->data($request, 'Minhas solicitações de matrícula');
        $requests = $this->enrollments->requests($data['unitId'])->where('requested_by', $request->user()->id)
            ->where('dependent_person_id', $data['guardian']->dependent_person_id)->with('classroom.offering.module')
            ->latest('id')->simplePaginate(15);
        $memberships = $this->enrollments->enrollments($data['unitId'])->where('dependent_person_id', $data['guardian']->dependent_person_id)
            ->effectiveAt(now())->with('classroom.offering.module')->orderBy('id')->get();

        return view('enrollment.family.index', $data + ['requests' => $requests, 'memberships' => $memberships]);
    }

    public function create(Request $request): View
    {
        $data = $this->data($request, 'Solicitar matrícula');
        $classrooms = $this->enrollments->classrooms($data['unitId'])->with(['offering.module', 'level'])->orderBy('name')->orderBy('id')->get()
            ->reject(fn ($classroom) => $classroom->offering->enrollmentWaitingReason(now()) === 'closed');

        return view('enrollment.family.create', $data + ['classrooms' => $classrooms]);
    }

    public function store(Request $request, EnrollmentOperations $operations): RedirectResponse
    {
        $context = $this->access->current($request->user());
        $this->enrollments->family($request->user(), $context);
        $fields = $request->validate(['classroom_id' => ['required', 'integer', 'min:1']]);
        $submitted = $operations->submit($request->user(), $context, (int) $fields['classroom_id']);

        return redirect()->route('enrollment.family.index')->with('status', $submitted->status === 'waiting'
            ? 'Solicitação registrada na fila de espera.' : 'Solicitação enviada à secretaria.');
    }

    private function data(Request $request, string $title): array
    {
        $actor = $request->user();
        $context = $this->access->current($actor);
        $guardian = $this->enrollments->family($actor, $context);

        return ['structurePageTitle' => $title, 'pageKey' => 'family-enrollment', 'region' => null, 'regions' => collect(),
            'guardian' => $guardian, 'unitId' => $this->enrollments->familyUnit($guardian), 'currentContext' => $context,
            'contextLabel' => $this->access->label($actor, $context)];
    }
}
