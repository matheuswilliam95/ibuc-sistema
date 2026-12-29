<?php

namespace App\Http\Controllers;

use App\Access\AccessControl;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Enrollment\EnrollmentAccess;
use App\Enrollment\EnrollmentOperations;
use App\Enrollment\EnrollmentStudents;
use App\Library\LibraryFormat;
use App\Models\DirectEnrollmentIntake;
use App\Models\Enrollment;
use App\Models\UnitWaitlist;
use App\Models\UnitWaitlistEntry;
use App\Profiles\ProfilePages;
use App\Support\FamilyIntakeFields;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\MessageBag;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class DirectEnrollmentController extends Controller
{
    private const DETAILS = ['child_name', 'birth_date', 'guardian_name', 'guardian_relationship',
        'guardian_phone', 'guardian_additional_phone', 'guardian_email'];

    public function __construct(
        private readonly AccessControl $access,
        private readonly EnrollmentAccess $enrollments,
        private readonly EnrollmentOperations $operations,
        private readonly EnrollmentStudents $students,
    ) {}

    public function index(Request $request): View
    {
        $data = $this->data($request, 'Aguardando assinatura');
        $unit = $data['unit'];
        $drafts = DirectEnrollmentIntake::where('local_unit_id', $unit->id)->pending()->with('classroom.offering')
            ->latest('updated_at')->latest('id')->simplePaginate(20)->appends($data['filters']);
        AuditTrail::record(AuditAction::DirectIntakesViewed, $request->user()->id, null, $unit, $data['currentContext']);

        return view('enrollment.direct.index', $data + ['drafts' => $drafts]);
    }

    public function form(Request $request, ?int $intake = null): Response|RedirectResponse
    {
        $data = $this->data($request, $intake === null ? 'Nova matrícula' : 'Revisar matrícula');
        $draft = $intake === null ? null : $this->draft($data, $intake);
        if ($draft && $draft->enrollment) {
            return $this->history($data);
        }
        if ($draft) {
            AuditTrail::record(AuditAction::DirectIntakeViewed, $request->user()->id, $draft->id, $data['unit'], $data['currentContext']);
        }

        $values = ($draft?->details ?? []) + [
            'classroom_id' => $draft?->classroom_id, 'person_id' => $draft?->student_id ?? ($draft?->create_student ? 0 : null),
            'submission_key' => (string) Str::uuid(), 'version' => $draft?->version,
        ];

        return $this->formView($data, $draft, $values, new MessageBag, $draft?->details ?? [], 200);
    }

    public function store(Request $request, ?int $intake = null): Response|RedirectResponse
    {
        $data = $this->data($request, $intake === null ? 'Nova matrícula' : 'Revisar matrícula');
        $draft = $intake === null ? null : $this->draft($data, $intake);
        if ($draft && $draft->enrollment) {
            return $this->history($data);
        }

        $input = $request->only([...self::DETAILS, 'classroom_id', 'person_id', 'submission_key', 'version']);
        if (is_string($input['birth_date'] ?? null)) {
            $input['birth_date'] = FamilyIntakeFields::birthDate($input['birth_date']);
        }
        $today = now($data['region']->timezone)->toDateString();
        $phone = static function (string $attribute, string $value, Closure $fail): void {
            if (FamilyIntakeFields::phone($value) === null) {
                $fail('Informe um telefone válido com DDD.');
            }
        };
        $validator = Validator::make($input, [
            'child_name' => ['required', 'string', 'min:2', 'max:120'],
            'birth_date' => ['required', 'date_format:Y-m-d', 'after:1900-01-01', 'before_or_equal:'.$today],
            'guardian_name' => ['required', 'string', 'min:2', 'max:120'],
            'guardian_relationship' => ['required', Rule::in(array_keys(UnitWaitlistEntry::RELATIONSHIPS))],
            'guardian_phone' => ['bail', 'required', 'string', ProfilePages::PHONE, $phone],
            'guardian_additional_phone' => ['bail', 'nullable', 'string', ProfilePages::PHONE, $phone],
            'guardian_email' => ['nullable', 'string', 'max:254', 'email:rfc'],
            'classroom_id' => ['required', 'integer', 'min:1'],
            'person_id' => ['nullable', 'integer', 'min:0'],
        ] + ($draft ? ['version' => ['required', 'integer', 'min:1']] : ['submission_key' => ['required', 'uuid:4']]), [
            'birth_date.*' => 'Informe uma data de nascimento válida no formato DD/MM/AAAA.',
            'guardian_phone.regex' => 'Informe um telefone válido com DDD.',
            'guardian_additional_phone.regex' => 'Informe um telefone válido com DDD.',
            'guardian_email.email' => 'Informe um e-mail válido.',
            'submission_key.*' => 'Abra uma nova matrícula para continuar.',
        ], ['child_name' => 'nome do aluno', 'guardian_name' => 'nome do responsável', 'guardian_relationship' => 'vínculo do responsável',
            'guardian_phone' => 'telefone principal', 'guardian_additional_phone' => 'segundo telefone', 'classroom_id' => 'turma']);

        try {
            $fields = $validator->validate();
            $details = Arr::only($fields, self::DETAILS);
            foreach (['guardian_phone', 'guardian_additional_phone'] as $name) {
                if (isset($details[$name])) {
                    $details[$name] = FamilyIntakeFields::phone($details[$name]);
                }
            }
            $saved = $this->operations->prepareDirectEnrollment($request->user(), $data['currentContext'], $details, $fields, $intake);
        } catch (ValidationException $exception) {
            $values = array_map(fn ($value) => mb_substr((string) $value, 0, 254), array_filter($input, 'is_scalar'));
            if (! Str::isUuid($values['submission_key'] ?? '') || isset($exception->errors()['submission_key'])) {
                $values['submission_key'] = (string) Str::uuid();
            }

            return $this->formView($data, $draft, $values, new MessageBag($exception->errors()), $details ?? [], 422);
        }

        return redirect()->route('enrollment.staff.direct.sheet', ['intake' => $saved->id] + $data['filters'], 303);
    }

    public function sheet(Request $request, int $intake): View|RedirectResponse
    {
        $data = $this->data($request, 'Ficha de matrícula');
        $draft = $this->draft($data, $intake);
        if ($draft->enrollment) {
            return $this->history($data);
        }
        $classroom = $draft->classroom->load(['level', 'offering.module']);
        $settings = UnitWaitlist::where('local_unit_id', $data['unit']->id)->first();
        AuditTrail::record(AuditAction::DirectEnrollmentSheetViewed, $request->user()->id, $draft->id, $classroom, $data['currentContext']);

        return view('enrollment.staff.sheet', $data + [
            'classroom' => $classroom, 'details' => $draft->details, 'reference' => $draft->documentReference(),
            'institution' => $settings?->controller_name ?: $data['unit']->name, 'privacyEmail' => $settings?->privacy_email,
            'returnUrl' => route('enrollment.staff.direct.signature', ['intake' => $intake] + $data['filters']),
            'returnLabel' => 'Registrar assinatura',
            'editUrl' => route('enrollment.staff.direct.edit', ['intake' => $intake] + $data['filters']),
        ]);
    }

    public function signature(Request $request, int $intake): View|RedirectResponse
    {
        $data = $this->data($request, 'Registrar assinatura');
        $draft = $this->draft($data, $intake);
        if ($draft->enrollment) {
            return $this->history($data);
        }
        AuditTrail::record(AuditAction::DirectIntakeViewed, $request->user()->id, $draft->id, $data['unit'], $data['currentContext']);

        return view('enrollment.direct.signature', $data + [
            'draft' => $draft, 'details' => $draft->details, 'classroom' => $draft->classroom->load('offering'),
            'draftRoute' => ['intake' => $intake] + $data['filters'],
        ]);
    }

    public function confirm(Request $request, int $intake): RedirectResponse
    {
        $data = $this->data($request, 'Registrar assinatura');
        $draft = $this->draft($data, $intake);
        if ($draft->enrollment) {
            return $this->history($data);
        }
        $fields = $request->validate([
            'preparation_version' => ['required', 'integer', 'min:1'],
            'file' => ['required', 'file', 'max:'.LibraryFormat::MAX_KIB],
            'confirmed' => ['accepted'],
        ], ['file.required' => 'Anexe a digitalização do documento assinado.',
            'confirmed.accepted' => 'Confirme que você conferiu o vínculo do responsável e a assinatura.']);
        try {
            $this->operations->confirmDirectEnrollment($request->user(), $data['currentContext'], $intake,
                (int) $fields['preparation_version'], $fields['file']);
        } catch (ValidationException $exception) {
            return redirect()->route('enrollment.staff.direct.signature', ['intake' => $intake] + $data['filters'])
                ->withErrors($exception->errors());
        }

        return $this->history($data)->with('status', 'Matrícula efetivada. O aluno já aparece na turma e o documento assinado está no histórico.');
    }

    private function formView(array $data, ?DirectEnrollmentIntake $draft, array $values, MessageBag $errors, array $identity, int $status): Response
    {
        if (isset($values['birth_date'])) {
            $values['birth_date'] = preg_replace('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', '$3/$2/$1', $values['birth_date']);
        }
        $instant = now();
        $classrooms = $this->enrollments->intakeClassrooms($data['unit']->id)->with(['level', 'offering'])->orderBy('name')->orderBy('id')->get()
            ->filter(fn ($classroom) => $classroom->offering->enrollmentWaitingReason($instant) === null);
        $occupied = Enrollment::whereIn('module_offering_id', $classrooms->pluck('module_offering_id')->unique())
            ->where('ends_at', '>', $instant->format('Y-m-d H:i:s.uP'))->groupBy(['module_offering_id', 'classroom_id'])
            ->selectRaw('module_offering_id, classroom_id, count(*) as occupied')->toBase()->get();
        $byClass = $occupied->pluck('occupied', 'classroom_id');
        $byOffering = $occupied->groupBy('module_offering_id')->map(fn ($rows) => $rows->sum('occupied'));
        $available = $classrooms->mapWithKeys(fn ($classroom) => [$classroom->id => max(0, min(
            $classroom->capacity - ($byClass[$classroom->id] ?? 0), $classroom->offering->capacity - ($byOffering[$classroom->module_offering_id] ?? 0),
        ))]);

        return response()->view('enrollment.direct.form', $data + compact('draft', 'values', 'errors', 'classrooms', 'available') + [
            'matches' => isset($identity['child_name'], $identity['birth_date']) ? $this->students->matches($data['unit'], $identity) : collect(),
            'today' => now($data['region']->timezone)->toDateString(),
        ], $status);
    }

    private function data(Request $request, string $title): array
    {
        $actor = $request->user();
        $context = $this->access->current($actor);
        $assignment = $this->enrollments->secretary($actor, $context);
        $region = $request->query('region');
        abort_if($region !== null && (string) $assignment->region_id !== $region, 404);

        return ['structurePageTitle' => $title, 'pageKey' => 'enrollments', 'section' => 'direct', 'regions' => collect(),
            'unit' => $assignment->localUnit, 'region' => $assignment->region, 'currentContext' => $context,
            'contextLabel' => $this->access->label($actor, $context), 'filters' => ['region' => $assignment->region_id]];
    }

    private function draft(array $data, int $id): DirectEnrollmentIntake
    {
        return $this->enrollments->directIntakes($data['unit']->id)->with('enrollment')->findOrFail($id);
    }

    private function history(array $data): RedirectResponse
    {
        return redirect()->route('enrollment.staff.memberships', $data['filters'], 303);
    }
}
