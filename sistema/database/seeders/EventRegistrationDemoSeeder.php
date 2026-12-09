<?php

namespace Database\Seeders;

use App\Models\GuardianLink;
use Illuminate\Database\Seeder;

class EventRegistrationDemoSeeder extends Seeder
{
    public function run(): void
    {
        // The preceding seeders verify the local environment and dedicated PostgreSQL database.
        $this->call(AcknowledgementDemoSeeder::class);

        GuardianLink::inEffect()->where('kind', 'representative')->where('can_view', true)
            ->where('verification_reference', 'DEMO-T16-SEM-ACEITE-INSTITUCIONAL')
            ->whereRelation('guardian', 'reference', 'DEMO-T07-bruno')
            ->whereHas('dependent', fn ($child) => $child->whereIn('reference', ['DEMO-T07-lia', 'DEMO-T07-lucas']))
            ->update(['can_enroll' => true]);
    }
}
