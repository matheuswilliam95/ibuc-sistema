<?php

namespace Database\Seeders;

use App\Access\AccessContext;
use App\Accounts\AccountLinks;
use App\Accounts\LinkPurpose;
use App\Models\AccessAssignment;
use App\Models\AccountLink;
use App\Models\LocalUnit;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AccountEntryDemoSeeder extends Seeder
{
    public const OPERATOR_EMAIL = 'equipe.t08@example.invalid';

    public const FAMILY_EMAIL = 'familia.t08@example.invalid';

    public function run(): void
    {
        $this->call(AccessDemoSeeder::class);
        DB::transaction(function () {
            $operator = User::firstOrCreate(['email' => self::OPERATOR_EMAIL], fn () => [
                'name' => 'Equipe Exemplo', 'password' => Str::random(64),
            ]);
            if ($operator->wasRecentlyCreated) {
                $operator->forceFill(['is_active' => true, 'email_verified_at' => now()])->save();
            }

            $unit = LocalUnit::where('code', 'JARDIM')->whereHas('region', fn ($region) => $region->where('code', 'DEMO-AURORA'))->firstOrFail();
            $assignment = AccessAssignment::firstOrCreate(['user_id' => $operator->id, 'role' => 'secretary', 'scope' => 'unit'], [
                'local_unit_id' => $unit->id, 'region_id' => $unit->region_id,
                'starts_at' => now(), 'status' => 'active',
                'requested_by' => User::where('demo_code', 'dora')->value('id'),
                'approved_by' => User::where('demo_code', 'renata')->value('id'),
                'approved_at' => now(), 'decision_reference' => 'DEMO-T08-SEM-ACEITE-INSTITUCIONAL',
                'reason' => 'Equipe fictícia para exercitar a entrada restrita.',
            ]);
            // Upgrade the same synthetic T08 assignment on databases already prepared for the demo.
            if ($assignment->decision_reference === 'DEMO-T08-SEM-ACEITE-INSTITUCIONAL'
                && $assignment->local_unit_id === $unit->id && $assignment->representation_designated_at === null
                && AccessAssignment::inEffect()->whereKey($assignment->id)->exists()) {
                $assignment->forceFill(['representation_designated_at' => now()])->save();
            }

            if ($operator->is_active && $operator->hasVerifiedEmail()
                && AccessAssignment::inEffect()->whereKey($assignment->id)->exists()
                && ! User::where('email', self::FAMILY_EMAIL)->exists()
                && ! AccountLink::available()->where('purpose', LinkPurpose::Invitation)
                    ->where('recipient', self::FAMILY_EMAIL)->where('local_unit_id', $unit->id)->exists()) {
                app(AccountLinks::class)->invite($operator, new AccessContext($operator->id, 'assignment', $assignment->id), $unit->id, self::FAMILY_EMAIL);
            }
        }, 3);
    }
}
