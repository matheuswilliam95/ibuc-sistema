<?php

namespace Database\Seeders;

use App\Access\AccessContext;
use App\Calendar\CalendarWorkflow;
use App\Models\AccessAssignment;
use App\Models\CalendarEvent;
use App\Models\Classroom;
use App\Models\EnrollmentRequest;
use App\Models\GuardianLink;
use App\Models\ModuleOffering;
use App\Models\Person;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AttendanceDemoSeeder extends Seeder
{
    public const EVENT_KEY = 'd43dc9da-eee7-40d4-9b7e-32726b80b93f';

    public function run(): void
    {
        $this->call(EventRegistrationDemoSeeder::class);

        DB::transaction(function () {
            $base = ModuleOffering::enrollmentDemo()->where('code', 'DEMO-T10-ENTRADA')->sole();
            $start = now($base->timezone)->subDays(2)->startOfDay();
            $office = User::where('demo_code', 'eva')->sole();
            $offering = ModuleOffering::firstOrCreate(['local_unit_id' => $base->local_unit_id, 'code' => 'DEMO-T10-CHAMADA'], [
                'region_id' => $base->region_id, 'curriculum_edition_id' => $base->curriculum_edition_id,
                'curriculum_module_id' => $base->curriculum_module_id, 'pedagogical_rule_id' => $base->pedagogical_rule_id,
                'enrollment_demo' => true, 'name' => 'Oferta fictícia de chamada',
                'starts_on' => $start->toDateString(), 'ends_on' => $start->copy()->addDays(90)->toDateString(),
                'timezone' => $base->timezone, 'capacity' => 25,
            ]);
            $baseClassroom = $base->classrooms()->where('code', 'TURMA-N1')->sole();
            $classroom = Classroom::firstOrCreate(['module_offering_id' => $offering->id, 'code' => 'CHAMADA'], [
                'region_id' => $base->region_id, 'local_unit_id' => $base->local_unit_id, 'curriculum_edition_id' => $base->curriculum_edition_id,
                'level_id' => $baseClassroom->level_id, 'name' => 'Sementes · chamada fictícia', 'capacity' => 25,
            ]);
            foreach (['ana', 'gabi'] as $code) {
                $original = AccessAssignment::whereRelation('user', 'demo_code', $code)
                    ->whereRelation('classroom.offering', 'code', 'OFERTA-DEMO')->sole();
                AccessAssignment::firstOrCreate(['user_id' => $original->user_id, 'classroom_id' => $classroom->id, 'role' => $original->role], [
                    'scope' => 'classroom', 'region_id' => $classroom->region_id, 'local_unit_id' => $classroom->local_unit_id,
                    'status' => 'active', 'starts_at' => $start, 'requested_by' => $original->requested_by,
                    'approved_by' => $original->approved_by, 'approved_at' => $start, 'decision_reference' => 'DEMO-T21',
                    'reason' => 'Atribuição fictícia exclusiva da demonstração de chamada.',
                ]);
            }

            $guardianPerson = Person::firstOrCreate(['reference' => 'DEMO-T21-RESPONSAVEL'], ['name' => 'Responsável fictício T21']);
            $guardian = User::firstOrCreate(['email' => 'familia.t21@example.invalid'], [
                'name' => $guardianPerson->name, 'person_id' => $guardianPerson->id, 'password' => Str::random(64), 'is_active' => false,
            ]);
            foreach (['bia' => 'Bia Exemplo', 'davi' => 'Davi Exemplo'] as $code => $name) {
                $student = Person::firstOrCreate(['reference' => 'DEMO-T21-'.$code], ['name' => $name]);
                $link = GuardianLink::firstOrCreate(['guardian_person_id' => $guardianPerson->id, 'dependent_person_id' => $student->id], [
                    'status' => 'verified', 'can_view' => true, 'can_enroll' => true, 'verified_by' => $office->id,
                    'verified_at' => $start, 'starts_at' => $start, 'verification_reference' => 'DEMO-T21',
                ]);
                $request = EnrollmentRequest::firstOrCreate(['dependent_person_id' => $student->id, 'classroom_id' => $classroom->id], [
                    'guardian_link_id' => $link->id, 'requested_by' => $guardian->id, 'module_offering_id' => $offering->id,
                    'status' => 'approved', 'reviewed_by' => $office->id, 'reviewed_at' => $start, 'decision_reference' => 'DEMO-T21',
                ]);
                $request->enrollment()->firstOrCreate([], [
                    'dependent_person_id' => $student->id, 'classroom_id' => $classroom->id, 'module_offering_id' => $offering->id,
                    'curriculum_module_id' => $offering->curriculum_module_id, 'pedagogical_rule_id' => $offering->pedagogical_rule_id,
                    'rule_version' => $offering->rule->version, 'approved_by' => $office->id, 'approved_at' => $start,
                    'decision_reference' => 'DEMO-T21', 'starts_at' => $start, 'ends_at' => $offering->enrollmentEndsAt(),
                ]);
            }

            if (! CalendarEvent::where('public_id', self::EVENT_KEY)->exists()) {
                $director = AccessAssignment::whereRelation('user', 'demo_code', 'renata')->sole();
                app(CalendarWorkflow::class)->submitEvent($director->user, new AccessContext($director->user_id, 'assignment', $director->id), [
                    'request_key' => self::EVENT_KEY, 'origin_scope' => 'region:'.$base->region_id,
                    'title' => 'Encontro realizado · demonstração T21', 'audience' => 'community', 'mandatory' => false,
                    'timezone' => $base->timezone, 'starts_at' => now($base->timezone)->subHours(2)->format('Y-m-d\TH:i'),
                    'ends_at' => now($base->timezone)->subHour()->format('Y-m-d\TH:i'),
                ]);
            }
        }, 3);
    }
}
