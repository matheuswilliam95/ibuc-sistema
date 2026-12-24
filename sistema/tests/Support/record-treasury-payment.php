<?php

use App\Access\AccessContext;
use App\Models\User;
use App\Treasury\TreasuryExpenses;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__, 2).'/vendor/autoload.php';

$application = require dirname(__DIR__, 2).'/bootstrap/app.php';
$application->make(Kernel::class)->bootstrap();

[, $schema, $expenseId, $accountId, $actorId, $assignmentId, $key, $worker] = $argv;
if (! $application->environment('testing') || getenv('IBUC_POSTGRES_TESTS') !== '1' || config('database.default') !== 'pgsql'
    || ! preg_match('/\At45_race_[a-z0-9]{12}\z/', $schema)
    || ! in_array(config('database.connections.pgsql.host'), ['127.0.0.1', 'localhost', '::1'], true)
    || config('database.connections.pgsql.database') !== 'ibuc_structure_test' || config('database.connections.pgsql.url')) {
    throw new RuntimeException('A concorrência de baixas exige o esquema isolado de testes.');
}

config(['database.connections.pgsql.search_path' => $schema]);
$target = DB::selectOne('SELECT current_database() AS database, current_schema() AS schema');
if ($target->database !== 'ibuc_structure_test' || $target->schema !== $schema) {
    throw new RuntimeException('Esquema de testes da Tesouraria incorreto.');
}

Carbon::setTestNow(Carbon::parse('2026-03-16T12:00:00-03:00'));
DB::selectOne("SELECT set_config('application_name', ?, false)", [$worker]);
$actor = User::findOrFail((int) $actorId);
$context = new AccessContext($actor->id, 'assignment', (int) $assignmentId);
app(TreasuryExpenses::class)->pay($actor, $context, (int) $expenseId, [
    'paid_on' => '2026-02-03', 'method' => 'pix', 'account_id' => (int) $accountId, 'payment_key' => $key,
]);
