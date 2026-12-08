<?php

namespace Database\Seeders;

use App\Access\DemoAccounts;
use App\Models\AccessAssignment;
use App\Models\Classroom;
use App\Models\ClassroomPersonLink;
use App\Models\GuardianLink;
use App\Models\LocalUnit;
use App\Models\Person;
use App\Models\Region;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AccessDemoSeeder extends Seeder
{
    public function run(): void
    {
        // The existing seeder checks local environment, host and the actual dedicated database.
        $this->call(StructureDemoSeeder::class);
        DB::transaction(function () {
            $people = [];
            foreach (['ana' => 'Ana Exemplo', 'bruno' => 'Bruno Exemplo', 'lucas' => 'Lucas Exemplo', 'lia' => 'Lia Exemplo', 'mateus' => 'Mateus Exemplo', 'sofia' => 'Sofia Exemplo', 'nina' => 'Nina Exemplo'] as $code => $name) {
                $people[$code] = Person::firstOrCreate(['reference' => 'DEMO-T07-'.$code], ['name' => $name]);
            }
            $users = [];
            foreach (DemoAccounts::NAMES as $code => $name) {
                $users[$code] = User::where('demo_code', $code)->first();
                if (! $users[$code]) {
                    $users[$code] = new User;
                    $users[$code]->forceFill(['demo_code' => $code, 'name' => $name, 'email' => $code.'@example.invalid',
                        'password' => Str::random(64), 'is_active' => true, 'person_id' => $people[$code]->id ?? null])->save();
                }
            }
            $region = Region::where('code', 'DEMO-AURORA')->firstOrFail();
            $unit = LocalUnit::where('region_id', $region->id)->where('code', 'JARDIM')->firstOrFail();
            $jardim = Classroom::where('local_unit_id', $unit->id)->where('code', 'TURMA-N1')->firstOrFail();
            $ponte = Classroom::where('region_id', $region->id)->where('name', 'Caminhos')->firstOrFail();
            $horizonte = Region::where('code', 'DEMO-HORIZONTE')->firstOrFail();
            $farol = Classroom::where('region_id', $horizonte->id)->where('name', 'Sementes')->firstOrFail();
            foreach (['fabio' => ['global_admin', 'global'], 'helena' => ['global_admin', 'global'], 'renata' => ['regional_director', 'region'], 'dora' => ['local_director', 'unit'], 'eva' => ['secretary', 'unit'], 'ana' => ['teacher', 'classroom'], 'gabi' => ['assistant', 'classroom'], 'caio' => ['teacher', 'classroom']] as $code => [$role, $scope]) {
                AccessAssignment::firstOrCreate(['user_id' => $users[$code]->id, 'role' => $role, 'scope' => $scope], [
                    'region_id' => $scope === 'global' ? null : $region->id,
                    'local_unit_id' => in_array($scope, ['unit', 'classroom'], true) ? $unit->id : null,
                    'classroom_id' => $scope === 'classroom' ? $jardim->id : null,
                    'starts_at' => $code === 'caio' ? '2026-11-17T00:00:00-03:00' : '2026-01-01T00:00:00-03:00',
                    'ends_at' => $code === 'caio' ? '2026-11-25T00:00:00-03:00' : null,
                    'is_substitute' => $code === 'caio', 'status' => 'active',
                    'requested_by' => $users[$code === 'renata' ? 'fabio' : 'renata']->id,
                    'approved_by' => $users[$code === 'helena' ? 'fabio' : 'helena']->id,
                    'approved_at' => '2026-01-01T00:00:00-03:00', 'decision_reference' => 'DEMO-T07-SEM-ACEITE-INSTITUCIONAL',
                    'reason' => 'Cenário fictício de autorização; não constitui nomeação institucional.',
                ]);
            }
            foreach (['lia' => $jardim, 'mateus' => $jardim, 'sofia' => $jardim, 'lucas' => $ponte, 'nina' => $farol] as $code => $classroom) {
                ClassroomPersonLink::firstOrCreate(['person_id' => $people[$code]->id, 'classroom_id' => $classroom->id, 'starts_at' => '2026-01-01T00:00:00-03:00']);
            }
            foreach (['ana' => ['lucas'], 'bruno' => ['lucas', 'lia']] as $guardian => $children) {
                foreach ($children as $child) {
                    GuardianLink::firstOrCreate(['guardian_person_id' => $people[$guardian]->id, 'dependent_person_id' => $people[$child]->id, 'starts_at' => '2026-01-01T00:00:00-03:00'], [
                        'status' => 'verified', 'can_view' => true, 'verified_by' => $users['eva']->id, 'verified_at' => '2026-01-01T00:00:00-03:00',
                    ]);
                }
            }
        });
    }
}
