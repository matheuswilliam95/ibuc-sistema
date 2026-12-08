<?php

namespace Database\Seeders;

use App\Models\AccessAssignment;
use App\Models\CollaboratorProfile;
use App\Models\GuardianLink;
use App\Models\LocalUnit;
use App\Models\Person;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ProfilesDemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(EnrollmentDemoSeeder::class);

        DB::transaction(function () {
            $secretary = User::where('demo_code', 'eva')->firstOrFail();
            $unit = LocalUnit::where('code', 'JARDIM')->whereRelation('region', 'code', 'DEMO-AURORA')->firstOrFail();
            $lia = Person::where('reference', 'DEMO-T07-lia')->firstOrFail();
            $celia = Person::firstOrCreate(['reference' => 'DEMO-T11-celia'], ['name' => 'Célia Exemplo']);
            $second = GuardianLink::firstOrCreate([
                'guardian_person_id' => $celia->id, 'dependent_person_id' => $lia->id, 'starts_at' => '2026-01-01T00:00:00-03:00',
            ], ['status' => 'verified', 'verified_by' => $secretary->id, 'verified_at' => '2026-01-01T00:00:00-03:00']);
            $profile = StudentProfile::firstOrCreate(['person_id' => $lia->id, 'local_unit_id' => $unit->id],
                ['birth_date' => '2021-08-19', 'city' => 'Vila Exemplo', 'state' => 'MG', 'updated_by' => $secretary->id]);
            $first = GuardianLink::where('dependent_person_id', $lia->id)->whereRelation('guardian', 'reference', 'DEMO-T07-bruno')->firstOrFail();
            foreach ([$first->id => '(00) 00000-0001', $second->id => '(00) 00000-0002'] as $linkId => $phone) {
                $profile->contacts()->firstOrCreate(['guardian_link_id' => $linkId], ['person_id' => $lia->id, 'phone' => $phone]);
            }
            $ana = AccessAssignment::where('role', 'teacher')->whereRelation('user', 'demo_code', 'ana')->where('local_unit_id', $unit->id)->oldest('id')->firstOrFail();
            CollaboratorProfile::firstOrCreate(['access_assignment_id' => $ana->id],
                ['preferred_name' => 'Ana', 'phone' => '(00) 00000-0003', 'updated_by' => $secretary->id]);
        });
    }
}
