<?php

namespace App\Representation;

use App\Access\AccessContext;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Models\Person;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class SupportContacts
{
    public function __construct(private readonly RepresentationReviews $reviews) {}

    public function add(User $actor, AccessContext $context, int $caseId, array $data): void
    {
        DB::transaction(function () use ($actor, $context, $caseId, $data) {
            $case = $this->reviews->lockedCase($actor, $context, $caseId);
            $sponsor = $case->guardianLink()->inEffect()->lockForUpdate()->firstOrFail();
            $unit = $case->registrationRequest->invitation->localUnit;
            $dependent = $this->reviews->dependentInUnit($case, $unit->id);
            abort_unless($dependent && $dependent->id === $sponsor->dependent_person_id, 404);

            $pickup = $data['kind'] === 'pickup';
            if ($pickup && ! ($data['sponsor_confirmed'] ?? false)) {
                throw ValidationException::withMessages(['sponsor_confirmed' => 'Confirme a indicação do responsável para registrar a retirada.']);
            }
            if ($pickup && ! $sponsor->allows(FamilyPower::AuthorizePickup)) {
                throw ValidationException::withMessages(['kind' => 'O vínculo precisa ter o poder vigente de autorizar outra pessoa a buscar.']);
            }
            $timezone = $unit->region->timezone;
            $starts = Carbon::parse($data['starts_on'], $timezone)->startOfDay();
            $ends = isset($data['ends_on']) ? Carbon::parse($data['ends_on'], $timezone)->startOfDay() : null;
            if ($starts < $sponsor->starts_at || ($sponsor->ends_at && (! $ends || $ends > $sponsor->ends_at))) {
                throw ValidationException::withMessages(['ends_on' => 'Informe uma vigência contida no período do vínculo conferido.']);
            }

            $contact = Person::create(['reference' => 'DEMO-T09-CONTATO-'.Str::uuid(), 'name' => $data['name']]);
            $link = $sponsor->supportContacts()->create([
                'guardian_person_id' => $contact->id, 'dependent_person_id' => $sponsor->dependent_person_id,
                'kind' => $data['kind'], 'status' => 'verified', 'can_pick_up' => $pickup,
                'starts_at' => $starts, 'ends_at' => $ends, 'verified_at' => now(), 'verified_by' => $actor->id,
                'verification_reference' => $data['decision_reference'],
            ]);
            AuditTrail::record(AuditAction::SupportContactAdded, $actor->id, $link->id, $unit, $context);
        }, 3);
    }
}
