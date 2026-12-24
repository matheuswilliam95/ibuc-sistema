<?php

namespace App\Waitlist;

use App\Models\GuardianLink;
use App\Models\LocalUnit;
use App\Models\Person;
use App\Models\StudentProfile;
use App\Models\UnitWaitlistEntry;
use App\Models\User;
use App\Representation\FamilyPower;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

final class WaitlistStudents
{
    public function matches(LocalUnit $unit, UnitWaitlistEntry $entry): Collection
    {
        $details = $entry->details;

        return StudentProfile::query()->where('local_unit_id', $unit->id)
            ->whereHas('person', fn (Builder $person) => $person->whereRaw('lower(name) = lower(?)', [$details['child_name']]))
            ->with('person:id,name,reference')->get()
            ->filter(fn (StudentProfile $profile) => $profile->birth_date === $details['birth_date'])
            ->pluck('person')->values();
    }

    public function selection(LocalUnit $unit, UnitWaitlistEntry $entry, ?int $personId): ?Person
    {
        if ($personId === 0) {
            return null;
        }
        $matches = $this->matches($unit, $entry);
        if ($personId === null && $matches->isNotEmpty()) {
            throw ValidationException::withMessages(['person_id' => 'Confira o cadastro encontrado e escolha como prosseguir.']);
        }
        $selected = $matches->firstWhere('id', $personId);
        if ($personId !== null && ! $selected) {
            throw ValidationException::withMessages(['person_id' => 'Escolha um cadastro correspondente deste núcleo.']);
        }

        return $selected;
    }

    public function prepare(User $actor, LocalUnit $unit, UnitWaitlistEntry $entry, ?int $personId): array
    {
        $details = $entry->details;
        $reference = 'FILA-'.$entry->id;
        $selected = $this->selection($unit, $entry, $personId);

        if ($selected) {
            $student = Person::whereKey($selected->id)->lockForUpdate()->firstOrFail();
            $profile = StudentProfile::where('local_unit_id', $unit->id)->where('person_id', $student->id)->sole();
            if ($profile->birth_date !== $details['birth_date'] || mb_strtolower($student->name) !== mb_strtolower($details['child_name'])) {
                throw ValidationException::withMessages(['person_id' => 'Os dados do aluno mudaram. Confira o cadastro novamente.']);
            }
            if (GuardianLink::where('dependent_person_id', $student->id)
                ->whereHas('representationRequest.disputes', fn (Builder $disputes) => $disputes
                    ->where('power', FamilyPower::Enroll->value)->whereNull('resolved_at'))->exists()) {
                throw ValidationException::withMessages(['person_id' => 'Resolva a contestação de representação antes de confirmar a matrícula.']);
            }
        } else {
            $student = Person::create(['name' => $details['child_name'], 'reference' => $reference.'-ALUNO']);
            $profile = StudentProfile::create([
                'person_id' => $student->id, 'local_unit_id' => $unit->id,
                'birth_date' => $details['birth_date'], 'updated_by' => $actor->id,
            ]);
        }

        $contact = $profile->contacts()->whereHas('guardianLink', fn (Builder $link) => $link->inEffect()
            ->where('kind', 'representative')->whereRelation('guardian', 'name', $details['guardian_name']))
            ->with('guardianLink')->get()->firstWhere('phone', $details['guardian_phone']);
        if ($contact) {
            return [$student, $contact->guardianLink];
        }

        $guardian = Person::create(['name' => $details['guardian_name'], 'reference' => $reference.'-RESP']);
        $link = GuardianLink::create([
            'guardian_person_id' => $guardian->id, 'dependent_person_id' => $student->id,
            'status' => 'verified', 'kind' => 'representative', 'starts_at' => now(),
            'verified_by' => $actor->id, 'verified_at' => now(), 'verification_reference' => $reference,
        ]);
        $profile->contacts()->create([
            'person_id' => $student->id, 'guardian_link_id' => $link->id, 'phone' => $details['guardian_phone'],
        ]);

        return [$student, $link];
    }
}
