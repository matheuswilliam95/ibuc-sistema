<?php

namespace Database\Seeders;

use App\Models\LocalUnit;
use App\Models\MaterialVariant;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class MaterialDemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(StaffMeetingDemoSeeder::class);

        DB::transaction(function () {
            $examples = [
                ['DEMO-AURORA', 'JARDIM', 'AP-01', 'Apostila de demonstração', 'Módulo 1 · Nível 1', 8],
                ['DEMO-AURORA', 'JARDIM', 'CA-M', 'Camiseta de demonstração', 'Tamanho M', 1],
                ['DEMO-AURORA', 'JARDIM', 'CA-G', 'Camiseta de demonstração', 'Tamanho G', 4],
                ['DEMO-AURORA', 'PONTE', 'AP-01', 'Apostila do Núcleo Ponte', 'Módulo 1 · Nível 3', 6],
                ['DEMO-HORIZONTE', 'FAROL', 'AP-01', 'Apostila do Núcleo Farol', 'Módulo 1 · Nível 1', 5],
            ];
            foreach ($examples as [$region, $unit, $code, $name, $variant, $count]) {
                $localUnit = LocalUnit::whereRelation('region', 'code', $region)->where('code', $unit)->sole();
                MaterialVariant::firstOrCreate(['local_unit_id' => $localUnit->id, 'code' => $code], [
                    'product' => $name, 'variant' => $variant, 'on_hand' => $count, 'pickup_location' => 'Secretaria do núcleo',
                ]);
            }
        }, 3);
    }
}
