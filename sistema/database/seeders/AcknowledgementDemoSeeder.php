<?php

namespace Database\Seeders;

use App\Models\GuardianLink;
use App\Models\User;
use Illuminate\Database\Seeder;

class AcknowledgementDemoSeeder extends Seeder
{
    public function run(): void
    {
        // StaffDemoSeeder reaches the guards for the local, dedicated PostgreSQL database.
        $this->call(StaffDemoSeeder::class);

        GuardianLink::inEffect()->where('kind', 'representative')->where('can_view', true)
            ->whereNull('verification_reference')->where('starts_at', '2026-01-01T00:00:00-03:00')
            ->where('verified_by', User::where('demo_code', 'eva')->select('id'))
            ->where(function ($links) {
                $links->where(fn ($bruno) => $bruno->whereRelation('guardian', 'reference', 'DEMO-T07-bruno')
                    ->whereHas('dependent', fn ($child) => $child->whereIn('reference', ['DEMO-T07-lia', 'DEMO-T07-lucas'])))
                    ->orWhere(fn ($ana) => $ana->whereRelation('guardian', 'reference', 'DEMO-T07-ana')
                        ->whereRelation('dependent', 'reference', 'DEMO-T07-lucas'));
            })->update(['can_confirm' => true, 'verification_reference' => 'DEMO-T16-SEM-ACEITE-INSTITUCIONAL']);
    }
}
