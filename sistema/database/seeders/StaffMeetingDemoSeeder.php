<?php

namespace Database\Seeders;

use App\Access\AccessContext;
use App\Calendar\CalendarWorkflow;
use App\Models\AccessAssignment;
use App\Models\CalendarEvent;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class StaffMeetingDemoSeeder extends Seeder
{
    public const HELD = '7665b40e-aa60-4ef5-9c44-96b711b3edc6';

    public const UPCOMING = '87cfe574-2fbc-4f9a-afe8-2fe80a1350cf';

    public function run(): void
    {
        $this->call(FollowupDemoSeeder::class);

        DB::transaction(function () {
            $host = AccessAssignment::whereRelation('user', 'demo_code', 'renata')->sole();
            $timezone = $host->region->timezone;
            $examples = [
                self::HELD => ['Reunião realizada · demonstração T23', now($timezone)->subHours(3)],
                self::UPCOMING => ['Encontro da equipe · demonstração T23', now($timezone)->addDays(2)->setTime(19, 0)],
            ];
            foreach ($examples as $key => [$title, $start]) {
                if (! CalendarEvent::where('public_id', $key)->exists()) {
                    app(CalendarWorkflow::class)->submitEvent($host->user, new AccessContext($host->user_id, 'assignment', $host->id), [
                        'request_key' => $key, 'origin_scope' => 'region:'.$host->region_id, 'title' => $title,
                        'audience' => 'staff', 'mandatory' => true, 'timezone' => $timezone,
                        'starts_at' => $start->format('Y-m-d\TH:i'), 'ends_at' => $start->copy()->addHour()->format('Y-m-d\TH:i'),
                    ]);
                }
            }
            $held = CalendarEvent::where('public_id', self::HELD)->sole()->occurrences()->sole();
            foreach (['ana' => 'invitation', 'gabi' => 'registration'] as $code => $source) {
                $binding = AccessAssignment::whereRelation('user', 'demo_code', $code)
                    ->whereRelation('classroom.offering', 'code', 'OFERTA-DEMO')->sole();
                $held->staffParticipations()->firstOrCreate(['user_id' => $binding->user_id], [
                    'assignment_id' => $binding->id, 'source' => $source, 'joined_at' => $held->starts_at->subHour(),
                    'joined_by' => $source === 'registration' ? $binding->user_id : $host->user_id,
                ]);
            }
        }, 3);
    }
}
