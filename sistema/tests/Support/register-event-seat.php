<?php

use App\Access\AccessContext;
use App\Calendar\EventRegistrationWorkflow;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$application = require dirname(__DIR__, 2).'/bootstrap/app.php';
$application->make(Kernel::class)->bootstrap();

[, $schema, $event, $occurrence, $actorId, $linkId, $worker] = $argv;
$connection = config('database.default');
if (! $application->environment('testing') || getenv('IBUC_POSTGRES_TESTS') !== '1' || $connection !== 'pgsql'
    || ! preg_match('/\At20_race_[a-z0-9]{12}\z/', $schema)
    || ! in_array(config('database.connections.pgsql.host'), ['127.0.0.1', 'localhost', '::1'], true)
    || config('database.connections.pgsql.database') !== 'ibuc_structure_test' || config('database.connections.pgsql.url')) {
    throw new RuntimeException('A disputa de vagas exige o esquema isolado de testes.');
}
config(['database.connections.pgsql.search_path' => $schema]);
$target = DB::selectOne('SELECT current_database() AS database, current_schema() AS schema');
if ($target->database !== 'ibuc_structure_test' || $target->schema !== $schema) {
    throw new RuntimeException('Esquema de disputa de vagas incorreto.');
}

Carbon::setTestNow(Carbon::parse('2026-12-09T09:00:00-03:00'));
DB::selectOne("SELECT set_config('application_name', ?, false)", [$worker]);
$actor = User::findOrFail((int) $actorId);
$context = new AccessContext($actor->id, 'family', (int) $linkId);
$registration = app(EventRegistrationWorkflow::class)->register($actor, $context, $event, $occurrence, ['occurrence_version' => 0]);

echo $registration->status->value.PHP_EOL;
