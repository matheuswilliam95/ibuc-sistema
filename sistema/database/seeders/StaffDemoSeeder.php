<?php

namespace Database\Seeders;

use App\Models\AccessAssignment;
use App\Models\LocalUnit;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class StaffDemoSeeder extends Seeder
{
    public const DIRECTOR_EMAIL = 'direcao.t12@example.invalid';

    public function run(): void
    {
        $this->call(ProfilesDemoSeeder::class);

        DB::transaction(function () {
            $director = User::firstOrCreate(['email' => self::DIRECTOR_EMAIL], fn () => [
                'name' => 'Direção Local Exemplo', 'password' => Str::random(64),
            ]);
            if ($director->wasRecentlyCreated) {
                $director->forceFill(['is_active' => true, 'email_verified_at' => now()])->save();
            }
            $unit = LocalUnit::where('code', 'JARDIM')->whereRelation('region', 'code', 'DEMO-AURORA')->firstOrFail();
            AccessAssignment::firstOrCreate(['user_id' => $director->id, 'role' => 'local_director', 'local_unit_id' => $unit->id], [
                'scope' => 'unit', 'region_id' => $unit->region_id, 'starts_at' => now(), 'status' => 'active',
                'requested_by' => User::where('demo_code', 'fabio')->firstOrFail()->id,
                'approved_by' => User::where('demo_code', 'renata')->firstOrFail()->id, 'approved_at' => now(),
                'decision_reference' => 'DEMO-T12-DIRECAO-LOCAL', 'reason' => 'Direção local fictícia para avaliar convites, com MFA da T08.',
            ]);
        });
    }
}
