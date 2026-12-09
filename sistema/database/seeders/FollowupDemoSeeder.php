<?php

namespace Database\Seeders;

use App\Access\AccessContext;
use App\Calendar\CalendarWorkflow;
use App\Models\AccessAssignment;
use App\Models\CalendarEvent;
use App\Models\Classroom;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class FollowupDemoSeeder extends Seeder
{
    public const EVENT_KEY = 'c168c55c-0398-43cd-a856-c5cf0cd53252';

    public function run(): void
    {
        $this->call(AttendanceDemoSeeder::class);

        DB::transaction(function () {
            $class = Classroom::whereRelation('offering', 'code', 'DEMO-T10-CHAMADA')->sole();
            $director = AccessAssignment::whereRelation('user', 'demo_code', 'renata')->sole();
            $coordinator = User::where('demo_code', 'dora')->sole();
            $start = now($class->offering->timezone)->subHours(4);
            AccessAssignment::firstOrCreate(['user_id' => $coordinator->id, 'classroom_id' => $class->id, 'role' => 'coordinator'], [
                'scope' => 'classroom', 'region_id' => $class->region_id, 'local_unit_id' => $class->local_unit_id,
                'status' => 'active', 'starts_at' => $start, 'requested_by' => $director->requested_by,
                'approved_by' => $director->user_id, 'approved_at' => $start, 'decision_reference' => 'DEMO-T22',
                'reason' => 'Atribuição fictícia para a simulação de frequência.',
            ]);

            if (! CalendarEvent::where('public_id', self::EVENT_KEY)->exists()) {
                app(CalendarWorkflow::class)->submitEvent($director->user, new AccessContext($director->user_id, 'assignment', $director->id), [
                    'request_key' => self::EVENT_KEY, 'origin_scope' => 'region:'.$class->region_id,
                    'title' => 'Aula realizada · demonstração T22', 'audience' => 'community', 'mandatory' => true,
                    'timezone' => $class->offering->timezone, 'starts_at' => $start->format('Y-m-d\TH:i'),
                    'ends_at' => $start->copy()->addHour()->format('Y-m-d\TH:i'),
                ]);
            }
        }, 3);
    }
}
