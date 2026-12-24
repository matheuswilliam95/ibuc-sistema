<?php

namespace App\Http\Controllers;

use App\Access\AccessControl;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Enrollment\EnrollmentAccess;
use App\Enrollment\EnrollmentOperations;
use App\Enrollment\SignedEnrollmentDocuments;
use App\Library\LibraryDownloads;
use App\Models\Enrollment;
use App\Models\EnrollmentRequest;
use App\Models\ModuleOffering;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class EnrollmentController extends Controller
{
    public function __construct(private readonly AccessControl $access, private readonly EnrollmentAccess $enrollments) {}

    public function index(Request $request): View
    {
        $data = $this->data($request, 'Solicitações de matrícula', 'requests');
        $status = $data['filters']['status'] ?? null;
        $requests = $this->enrollments->requests($data['unit']->id)
            ->when($status, fn ($query) => $query->where('status', $status))
            ->with(['classroom.offering.module', 'dependent:id,name', 'requester:id,name'])
            ->orderBy('id')->simplePaginate(20)->withQueryString();

        return view('enrollment.staff.index', $data + ['requests' => $requests]);
    }

    public function review(Request $request, int $application): View
    {
        $data = $this->data($request, 'Analisar solicitação de matrícula', 'requests');
        $pending = $this->enrollments->requests($data['unit']->id)
            ->with(['classroom.offering.module', 'dependent:id,name', 'requester:id,name'])->findOrFail($application);

        return view('enrollment.staff.review', $data + ['pending' => $pending]);
    }

    public function decide(Request $request, int $application, EnrollmentOperations $operations): RedirectResponse
    {
        $data = $this->data($request, 'Analisar solicitação de matrícula', 'requests');
        $this->enrollments->requests($data['unit']->id)->findOrFail($application);
        $fields = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'decline'])],
            'decision_reference' => ['required', 'string', EnrollmentOperations::REFERENCE_RULE],
        ]);
        $decision = $operations->decide($request->user(), $data['currentContext'], $application, $fields['decision'], $fields['decision_reference']);

        return redirect()->route('enrollment.staff.index', $data['filters'])->with('status',
            EnrollmentRequest::LABELS[$decision->status].($decision->waiting_reason ? ' · '.EnrollmentRequest::WAITING_LABELS[$decision->waiting_reason] : '.'));
    }

    public function memberships(Request $request): View
    {
        $data = $this->data($request, 'Matrículas e histórico', 'memberships');
        $memberships = $this->enrollments->enrollments($data['unit']->id)
            ->with(['classroom.offering.module', 'dependent:id,name', 'successor.classroom.offering'])
            ->latest('id')->simplePaginate(20)->withQueryString();

        return view('enrollment.staff.memberships', $data + ['memberships' => $memberships]);
    }

    public function signedDocument(Request $request, int $enrollment, LibraryDownloads $links, SignedEnrollmentDocuments $documents): StreamedResponse
    {
        $actor = $request->user();
        $context = $links->context($request);
        $unitId = $this->enrollments->secretary($actor, $context)->local_unit_id;
        $record = $this->enrollments->enrollments($unitId)->whereNotNull('signed_document_id')
            ->with(['signedDocument', 'classroom'])->findOrFail($enrollment);
        $response = $documents->download($record->signedDocument);
        AuditTrail::record(AuditAction::EnrollmentSignedDocumentOpened, $actor->id, $record->id, $record->classroom, $context);

        return $response;
    }

    public function transferForm(Request $request, int $enrollment): View
    {
        $data = $this->data($request, 'Transferir matrícula', 'memberships');
        $record = $this->enrollments->transferableEnrollments($data['unit']->id)->effectiveAt(now())
            ->with(['classroom.offering.module', 'dependent:id,name'])->findOrFail($enrollment);
        $destinations = $this->enrollments->transferDestinations($record, $data['unit']->id)->with(['offering.rule', 'level'])->orderBy('name')->get()
            ->filter(fn ($classroom) => $classroom->offering->enrollmentWaitingReason(now()) === null
                && $classroom->offering->rule->version === $record->rule_version);

        return view('enrollment.staff.transfer', $data + ['record' => $record, 'destinations' => $destinations]);
    }

    public function transfer(Request $request, int $enrollment, EnrollmentOperations $operations): RedirectResponse
    {
        $data = $this->data($request, 'Transferir matrícula', 'memberships');
        $this->enrollments->transferableEnrollments($data['unit']->id)->findOrFail($enrollment);
        $fields = $request->validate([
            'classroom_id' => ['required', 'integer', 'min:1'], 'transfer_reason' => ['required', Rule::in(array_keys(Enrollment::TRANSFER_REASONS))],
            'decision_reference' => ['required', 'string', EnrollmentOperations::REFERENCE_RULE],
        ]);
        $operations->transfer($request->user(), $data['currentContext'], $enrollment, (int) $fields['classroom_id'],
            $fields['transfer_reason'], $fields['decision_reference']);

        return redirect()->route('enrollment.staff.memberships', $data['filters'])->with('status', 'Transferência registrada com o histórico da turma de origem.');
    }

    public function offerings(Request $request): View
    {
        $data = $this->data($request, 'Ofertas para matrícula', 'offerings');
        $offerings = ModuleOffering::enrollmentDemo()->where('local_unit_id', $data['unit']->id)->with('module')
            ->orderBy('starts_on')->simplePaginate(20)->withQueryString();

        return view('enrollment.staff.offerings', $data + ['offerings' => $offerings]);
    }

    public function startForm(Request $request, int $offering): View
    {
        $data = $this->data($request, 'Registrar início do módulo', 'offerings');
        $record = ModuleOffering::enrollmentDemo()->where('local_unit_id', $data['unit']->id)->with('module')->findOrFail($offering);

        return view('enrollment.staff.start', $data + ['offering' => $record]);
    }

    public function start(Request $request, int $offering, EnrollmentOperations $operations): RedirectResponse
    {
        $data = $this->data($request, 'Registrar início do módulo', 'offerings');
        $request->validate(['confirmed' => ['accepted']]);
        $operations->startOffering($request->user(), $data['currentContext'], $offering);

        return redirect()->route('enrollment.staff.offerings', $data['filters'])->with('status', 'Início do módulo registrado.');
    }

    private function data(Request $request, string $title, string $section): array
    {
        $actor = $request->user();
        $context = $this->access->current($actor);
        $assignment = $this->enrollments->secretary($actor, $context);
        $filters = $request->validate(['region' => ['nullable', 'integer', 'min:1'], 'page' => ['nullable', 'integer', 'min:1'],
            'status' => ['nullable', Rule::in(array_keys(EnrollmentRequest::LABELS))]]);
        abort_if(isset($filters['region']) && (int) $filters['region'] !== $assignment->region_id, 404);

        return ['structurePageTitle' => $title, 'pageKey' => 'enrollments', 'section' => $section, 'regions' => collect(),
            'unit' => $assignment->localUnit, 'region' => $assignment->region, 'currentContext' => $context,
            'contextLabel' => $this->access->label($actor, $context), 'filters' => ['region' => $assignment->region_id] + array_filter($filters)];
    }
}
