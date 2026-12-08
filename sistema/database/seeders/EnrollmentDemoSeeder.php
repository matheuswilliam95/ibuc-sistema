<?php

namespace Database\Seeders;

use App\Models\Classroom;
use App\Models\ModuleOffering;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class EnrollmentDemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(AccountEntryDemoSeeder::class);

        DB::transaction(function () {
            $base = ModuleOffering::where('code', 'OFERTA-DEMO')->whereRelation('localUnit', 'code', 'JARDIM')
                ->whereRelation('region', 'code', 'DEMO-AURORA')->firstOrFail();
            $operatorId = User::where('email', AccountEntryDemoSeeder::OPERATOR_EMAIL)->firstOrFail()->id;
            $today = now($base->timezone)->startOfDay();

            foreach ([
                'ENTRADA' => ['Oferta de entrada', -2, 90],
                'INICIADA' => ['Oferta em andamento', -7, 83],
                'NOVA' => ['Próxima oferta', 14, 104],
            ] as $suffix => [$name, $start, $end]) {
                $offering = ModuleOffering::where('local_unit_id', $base->local_unit_id)->where('code', 'DEMO-T10-'.$suffix)->first();
                if (! $offering) {
                    $offering = $base->replicate()->forceFill([
                        'code' => 'DEMO-T10-'.$suffix, 'name' => $name, 'enrollment_demo' => true,
                        'starts_on' => $today->copy()->addDays($start)->toDateString(), 'ends_on' => $today->copy()->addDays($end)->toDateString(),
                        'actual_started_at' => $suffix === 'INICIADA' ? now()->subDay() : null,
                        'started_by' => $suffix === 'INICIADA' ? $operatorId : null,
                    ]);
                    $offering->save();
                }
                if ($offering->enrollment_demo) {
                    foreach ($base->classrooms()->whereIn('code', ['TURMA-N1', 'TURMA-N2'])->get() as $classroom) {
                        Classroom::firstOrCreate(['module_offering_id' => $offering->id, 'code' => $classroom->code], [
                            'region_id' => $classroom->region_id, 'local_unit_id' => $classroom->local_unit_id,
                            'curriculum_edition_id' => $classroom->curriculum_edition_id, 'level_id' => $classroom->level_id,
                            'name' => $classroom->name, 'capacity' => $classroom->capacity,
                        ]);
                    }
                }
            }
        });
    }
}
