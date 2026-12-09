<?php

namespace App\Http\Controllers;

use App\Access\AccessControl;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Models\RepresentationRequest;
use App\Representation\FamilyPower;
use App\Representation\RepresentationReviews;
use App\Representation\SupportContacts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class RepresentationReviewController extends Controller
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly RepresentationReviews $reviews,
    ) {}

    public function index(Request $request): View
    {
        $data = $this->pageData($request, 'Representação');
        $cases = $this->reviews->casesInUnit($data['unit']->id)
            ->with(['registrationRequest.user:id,name', 'guardianLink', 'disputes'])
            ->latest('id')->simplePaginate(20)->withQueryString();

        return view('representation.index', $data + ['cases' => $cases]);
    }

    public function show(Request $request, int $case): View
    {
        $data = $this->caseData($request, $case, 'Conferir representação');
        $record = $data['case']->load(['registrationRequest.user:id,name', 'guardianLink.supportContacts.guardian:id,name', 'disputes']);
        $dependent = $this->reviews->dependentInUnit($record, $data['unit']->id);
        $openDisputes = $record->disputes->whereNull('resolved_at')->keyBy('power');
        AuditTrail::record(AuditAction::RepresentationViewed, $request->user()->id, $case, $data['unit'], $data['currentContext']);

        return view('representation.review', $data + ['dependent' => $dependent, 'openDisputes' => $openDisputes,
            'powers' => FamilyPower::cases(), 'today' => now($data['region']->timezone)->toDateString()]);
    }

    public function decide(Request $request, int $case): RedirectResponse
    {
        $data = $this->caseData($request, $case, 'Conferir representação');
        $decision = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'decline'])],
            'decision_reference' => ['required', 'string', RepresentationReviews::REFERENCE_RULE],
            'powers' => ['exclude_unless:decision,approve', 'required', 'array', 'min:1', 'max:6'],
            'powers.*' => ['exclude_unless:decision,approve', 'required', 'string', 'distinct', Rule::enum(FamilyPower::class)],
            'starts_on' => ['exclude_unless:decision,approve', 'required', 'date_format:Y-m-d'],
            'ends_on' => ['exclude_unless:decision,approve', 'nullable', 'date_format:Y-m-d', 'after:starts_on'],
        ]);
        $this->reviews->decide($request->user(), $data['currentContext'], $case, $decision);

        return $this->backToCase($data, 'Decisão registrada.');
    }

    public function contactForm(Request $request, int $case): View
    {
        $data = $this->caseData($request, $case, 'Adicionar contato de apoio');
        abort_unless($data['case']->guardianLink()->inEffect()->exists(), 404);
        AuditTrail::record(AuditAction::RepresentationViewed, $request->user()->id, $case, $data['unit'], $data['currentContext']);

        return view('representation.contact-create', $data + ['today' => now($data['region']->timezone)->toDateString()]);
    }

    public function addContact(Request $request, int $case, SupportContacts $contacts): RedirectResponse
    {
        $data = $this->caseData($request, $case, 'Adicionar contato de apoio');
        $fields = $request->validate([
            'kind' => ['required', Rule::in(['emergency', 'pickup'])],
            'sponsor_confirmed' => ['accepted_if:kind,pickup'],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'decision_reference' => ['required', 'string', RepresentationReviews::REFERENCE_RULE],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required_if:kind,pickup', 'nullable', 'date_format:Y-m-d', 'after:starts_on'],
        ]);
        $fields['sponsor_confirmed'] = $request->boolean('sponsor_confirmed');
        $contacts->add($request->user(), $data['currentContext'], $case, $fields);

        return $this->backToCase($data, 'Contato de apoio registrado.');
    }

    public function actionForm(Request $request, int $case, string $operation): View
    {
        $title = match ($operation) {
            'contestar' => 'Registrar contestação',
            'resolver' => 'Concluir revisão',
            'encerrar' => 'Encerrar vínculo',
        };
        $data = $this->caseData($request, $case, $title);
        $target = $this->actionTarget($request, $data['case'], $operation);
        $link = $data['case']->guardianLink;
        $powers = $link ? array_filter(FamilyPower::cases(), fn (FamilyPower $power) => $link->getAttribute($power->column())) : [];
        AuditTrail::record(AuditAction::RepresentationViewed, $request->user()->id, $case, $data['unit'], $data['currentContext']);

        return view('representation.action', $data + [
            'operation' => $operation, 'target' => $target, 'powers' => $powers,
        ]);
    }

    public function action(Request $request, int $case, string $operation): RedirectResponse
    {
        $data = $this->caseData($request, $case, 'Representação');
        $target = $this->actionTarget($request, $data['case'], $operation);
        $fields = $request->validate([
            'decision_reference' => ['required', 'string', RepresentationReviews::REFERENCE_RULE],
            'power' => [Rule::requiredIf($operation === 'contestar'), 'nullable', 'string',
                Rule::in(['review', ...array_column(FamilyPower::cases(), 'value')])],
            'outcome' => [Rule::requiredIf($operation === 'resolver' && ($target['power'] ?? 'review') !== 'review'),
                'nullable', Rule::in(['restored', 'withdrawn'])],
        ]);
        $actor = $request->user();
        $context = $data['currentContext'];
        $reference = $fields['decision_reference'];
        match ($operation) {
            'contestar' => $this->reviews->contest($actor, $context, $case, $fields['power'] ?? 'review', $reference),
            'resolver' => $this->reviews->resolveDispute($actor, $context, $case, $target['dispute'], $reference,
                $target['power'] === 'review' ? 'reviewed' : $fields['outcome']),
            'encerrar' => $this->reviews->revoke($actor, $context, $case, $reference, $target['contact'] ?? null),
        };

        return $this->backToCase($data, 'Alteração registrada.');
    }

    private function actionTarget(Request $request, RepresentationRequest $case, string $operation): array
    {
        if ($operation === 'resolver') {
            $fields = $request->validate(['dispute' => ['required', 'integer', 'min:1']]);

            $dispute = $case->disputes()->findOrFail($fields['dispute']);

            return ['dispute' => $dispute->id, 'power' => $dispute->power];
        }
        if ($operation === 'encerrar') {
            $link = $case->guardianLink()->firstOrFail();
            $fields = $request->validate(['contact' => ['nullable', 'integer', 'min:1']]);
            if (isset($fields['contact'])) {
                $contact = $link->supportContacts()->findOrFail($fields['contact']);

                return ['contact' => $contact->id, 'name' => $contact->guardian->name];
            }

            return ['name' => $link->guardian->name];
        }
        abort_unless(in_array($case->status, ['pending', 'approved'], true), 404);

        return [];
    }

    private function caseData(Request $request, int $case, string $title): array
    {
        $data = $this->pageData($request, $title);

        return $data + ['case' => $this->reviews->casesInUnit($data['unit']->id)->findOrFail($case)];
    }

    private function pageData(Request $request, string $title): array
    {
        $actor = $request->user();
        $context = $this->access->current($actor);
        $assignment = $this->reviews->reviewer($actor, $context);
        $filter = $request->validate(['region' => ['nullable', 'integer', 'min:1']]);
        abort_if(isset($filter['region']) && (int) $filter['region'] !== $assignment->region_id, 404);

        return [
            'structurePageTitle' => $title, 'pageKey' => 'representation', 'regions' => collect(),
            'unit' => $assignment->localUnit, 'region' => $assignment->region, 'currentContext' => $context,
            'contextLabel' => $this->access->label($actor, $context), 'canCreateStructure' => false,
        ];
    }

    private function backToCase(array $data, string $message): RedirectResponse
    {
        return redirect()->route('representation.review.show', ['case' => $data['case']->id, 'region' => $data['region']->id])
            ->with('status', $message);
    }
}
