<?php

namespace Tests\Feature;

use App\Access\AccessContext;
use App\Materials\MaterialOrderWorkflow;
use App\Materials\OrderAction;
use App\Materials\OrderStatus;
use App\Models\AccessAssignment;
use App\Models\GuardianLink;
use App\Models\MaterialOrder;
use App\Models\MaterialVariant;
use App\Models\User;
use Database\Seeders\AccessDemoSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\PostgresTestCase;

class MaterialDeliveryConcurrencyTest extends PostgresTestCase
{
    public function test_two_requests_with_the_same_confirmation_record_one_delivery(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10T09:00:00-03:00'));
        $schema = 't24_race_'.Str::lower(Str::random(12));
        $original = DB::getDefaultConnection();
        config(['database.connections.material_race' => array_replace(config("database.connections.$original"), ['search_path' => $schema])]);
        $database = DB::connection('material_race');
        $database->statement('CREATE SCHEMA "'.$schema.'"');
        $workers = [];

        try {
            DB::setDefaultConnection('material_race');
            $this->artisan('migrate', ['--database' => 'material_race', '--force' => true])->assertExitCode(0);
            $this->seed(AccessDemoSeeder::class);
            $operator = AccessAssignment::whereRelation('user', 'demo_code', 'eva')->sole();
            $actor = User::where('demo_code', 'bruno')->sole();
            $link = GuardianLink::where('guardian_person_id', $actor->person_id)->whereRelation('dependent', 'reference', 'DEMO-T07-lia')->sole();
            $link->update(['can_enroll' => true]);
            $variant = MaterialVariant::create(['local_unit_id' => $operator->local_unit_id, 'code' => 'RACE-01', 'product' => 'Apostila fictícia',
                'variant' => 'Nível 1', 'pickup_location' => 'Secretaria fictícia', 'on_hand' => 2]);
            $workflow = app(MaterialOrderWorkflow::class);
            $order = $workflow->request($actor, new AccessContext($actor->id, 'family', $link->id), $variant->id, (string) Str::uuid(), 2)->refresh();
            $context = new AccessContext($operator->user_id, 'assignment', $operator->id);
            foreach ([OrderAction::Confirm, OrderAction::Prepare, OrderAction::Release] as $action) {
                $workflow->transition($operator->user, $context, $order->public_id, true, $action, [
                    'request_key' => (string) Str::uuid(), 'version' => $order->version,
                ]);
                $order->refresh();
            }

            $key = (string) Str::uuid();
            $database->beginTransaction();
            MaterialOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            for ($i = 0; $i < 2; $i++) {
                $workers[] = $worker = new Process([PHP_BINARY, base_path('tests/Support/record-material-delivery.php'),
                    $schema, $order->public_id, (string) $operator->user_id, (string) $operator->id, $key, $schema.'_'.$i,
                ], base_path(), timeout: 55);
                $worker->start();
            }

            $until = microtime(true) + 35;
            do {
                $database->selectOne('SELECT pg_stat_clear_snapshot()');
                $waiting = $database->selectOne("SELECT count(*) AS total FROM pg_stat_activity
                    WHERE application_name IN (?, ?) AND wait_event_type = 'Lock'
                    AND query LIKE '%material_orders%for update%'", [$schema.'_0', $schema.'_1'])->total;
                if ($waiting === 2 || ! $workers[0]->isRunning() || ! $workers[1]->isRunning()) {
                    break;
                }
                usleep(100_000);
            } while (microtime(true) < $until);
            $this->assertSame(2, $waiting, 'As duas requisições devem disputar o bloqueio do mesmo pedido.');
            $database->commit();

            foreach ($workers as $worker) {
                $this->assertSame(0, $worker->wait(), $worker->getErrorOutput().$worker->getOutput());
            }
            $this->assertSame(OrderStatus::Partial, $order->refresh()->status);
            $this->assertSame(1, $order->delivered_quantity);
            $this->assertSame(1, $order->changes()->whereNotNull('quantity')->count());
            $this->assertSame(1, $variant->refresh()->on_hand);
            $this->assertSame(1, $variant->reserved);
        } finally {
            if ($database->transactionLevel() > 0) {
                $database->rollBack();
            }
            foreach ($workers as $worker) {
                $worker->stop(1);
            }
            DB::setDefaultConnection($original);
            $database->statement('DROP SCHEMA "'.$schema.'" CASCADE');
            DB::purge('material_race');
        }
    }
}
