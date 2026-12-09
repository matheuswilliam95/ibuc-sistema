<?php

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Access\AssignmentManager;
use App\Accounts\AccountLinks;
use App\Accounts\AccountSession;
use App\Accounts\LinkPurpose;
use App\Accounts\LocalAccountMailbox;
use App\Audit\AuditAction;
use App\Audit\AuditResult;
use App\Models\AccessAssignment;
use App\Models\AccountLink;
use App\Models\Classroom;
use App\Models\RepresentationRequest;
use App\Models\StudentProfile;
use App\Models\User;
use App\Representation\FamilyPower;
use App\Representation\RepresentationReviews;
use Database\Seeders\AccountEntryDemoSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class RehearsalCheckFailed extends RuntimeException {}

final class RecoveryScenario
{
    private const REVOCATION_REFERENCE = 'DEMO-T13-ENCERRAMENTO';

    public static function require(bool $passed, string $message): void
    {
        if (! $passed) {
            throw new RehearsalCheckFailed($message);
        }
    }

    public function snapshot(): array
    {
        $email = AccountEntryDemoSeeder::FAMILY_EMAIL;
        $links = app(AccountLinks::class);
        $mail = app(LocalAccountMailbox::class);
        $invite = AccountLink::where('purpose', LinkPurpose::Invitation)->where('recipient', $email)->firstOrFail();
        $links->accept($mail->token($invite), 'JARDIM', 'Família fictícia do ensaio', Str::random(36));
        $verification = AccountLink::where('purpose', LinkPurpose::Verification)->where('recipient', $email)->firstOrFail();
        $links->verify($mail->token($verification));

        $family = User::where('email', $email)->firstOrFail();
        $reviews = app(RepresentationReviews::class);
        $reviews->submit($family, 'LIA');
        $case = $family->registrationRequest->representationRequests()->sole();
        $reviewer = $this->reviewer();
        $reviews->decide($reviewer->user, $this->professionalContext($reviewer), $case->id, [
            'decision' => 'approve', 'decision_reference' => 'DEMO-T13-CONFERENCIA', 'powers' => ['view'],
            'starts_on' => now($reviewer->localUnit->region->timezone)->toDateString(),
        ]);
        $links->requestReset($email);

        $request = $this->familyRequest($family);
        app(AccountSession::class)->start($request, $family);
        $request->session()->save();
        $this->verifyAccess(isRevoked: false);

        return $this->inventory() + ['snapshot_epoch' => now()->timestamp];
    }

    public function revoke(int $watermark): array
    {
        self::require($this->inventory()['watermark'] === $watermark, 'O banco de origem mudou entre a conferência e a cópia.');
        DB::transaction(function () {
            $this->endAssignment();
            $this->endRepresentation();
            $this->verifyAccess(isRevoked: true);
        });

        return $this->eventsAfter($watermark);
    }

    public function reconcile(array $inventory, array $journal): array
    {
        $restored = $this->inventory();
        self::require(array_intersect_key($inventory, $restored) === $restored, 'O inventário restaurado diverge da cópia.');
        $this->verifyJournal($restored['watermark'], $journal);
        $this->verifyAccess(isRevoked: false);
        $this->verifyEncryption();
        self::require($restored['rows']['jobs'] === 0, 'A fila do ensaio precisa permanecer sem envios.');
        $case = $this->familyCase();
        $family = $case->registrationRequest->user;
        $request = $this->familyRequest($family, DB::table('sessions')->sole()->id);
        self::require(app(AccountSession::class)->user($request)?->id === $family->id, 'A sessão da cópia deveria estar válida antes da reconciliação.');
        $reset = AccountLink::available()->where('purpose', LinkPurpose::PasswordReset)->where('user_id', $family->id)->sole();
        $links = app(AccountLinks::class);
        $token = app(LocalAccountMailbox::class)->token($reset);

        DB::transaction(function () use ($restored, $journal, $request, $links, $token) {
            try {
                Carbon::setTestNow(Carbon::parse($journal[0]['occurred_at']));
                $this->endAssignment();
                $this->endAssignment();
                Carbon::setTestNow(Carbon::parse($journal[1]['occurred_at']));
                $this->endRepresentation();
                $this->endRepresentation();
            } finally {
                Carbon::setTestNow();
            }
            self::require($this->eventsAfter($restored['watermark']) === $journal, 'As revogações restauradas divergem do registro de origem.');
            DB::table('sessions')->delete();
            DB::table('password_reset_tokens')->delete();
            User::query()->increment('auth_version', 1, ['remember_token' => null]);
            AccountLink::whereNull('consumed_at')->whereNull('revoked_at')->update(['revoked_at' => now()]);
            app(LocalAccountMailbox::class)->discardUnavailable();

            $this->verifyAccess(isRevoked: true);
            self::require(DB::table('sessions')->doesntExist() && app(AccountSession::class)->user($request) === null, 'Uma sessão anterior permaneceu utilizável.');
            self::require($links->find(LinkPurpose::PasswordReset, $token)->doesntExist() && AccountLink::available()->doesntExist(),
                'Um link anterior permaneceu utilizável.');
        });

        return ['compared_rows' => $restored['rows'], 'extensions' => $restored['extensions'],
            'restored_audit_events' => $restored['rows']['audit_events'], 'reconciled_revocations' => count($journal),
            'scope_checks' => 'passed', 'session_and_link_invalidation' => 'passed', 'profile_encryption' => 'passed'];
    }

    private function inventory(): array
    {
        $rows = [];
        foreach (DB::table('pg_tables')->where('schemaname', 'public')->orderBy('tablename')->pluck('tablename') as $table) {
            $rows[$table] = DB::table($table)->count();
        }

        return ['rows' => $rows, 'extensions' => DB::table('pg_extension')->orderBy('extname')->pluck('extversion', 'extname')->all(),
            'watermark' => (int) DB::table('audit_events')->max('id'), 'server' => DB::selectOne('SHOW server_version')->server_version,
            'framework' => app()->version()];
    }

    private function eventsAfter(int $watermark): array
    {
        return DB::table('audit_events')->where('id', '>', $watermark)->orderBy('id')->get()->map(fn (object $row) => (array) $row)->all();
    }

    private function verifyJournal(int $watermark, array $events): void
    {
        $expected = [
            [AuditAction::AssignmentRevoked, $this->teacher()->id, $this->director()->id],
            [AuditAction::GuardianLinkRevoked, $this->familyCase()->guardian_link_id, $this->reviewer()->id],
        ];
        self::require(count($events) === count($expected), 'Registro posterior à cópia incompleto. Recuperação bloqueada.');
        foreach ($expected as $index => [$action, $resource, $assignment]) {
            $event = $events[$index] ?? [];
            self::require(($event['action'] ?? null) === $action->value && ($event['resource_id'] ?? null) === $resource
                && ($event['result'] ?? null) === AuditResult::Succeeded->value && ($event['context_kind'] ?? null) === 'assignment'
                && ($event['context_id'] ?? null) === $assignment && ($event['id'] ?? 0) > $watermark && is_string($event['occurred_at'] ?? null),
                'Registro posterior à cópia incompatível com o ensaio.');
        }
    }

    private function verifyAccess(bool $isRevoked): void
    {
        $teacher = $this->teacher();
        $case = $this->familyCase();
        $family = $case->registrationRequest->user;
        $access = app(AccessControl::class);
        $director = $this->director();
        self::require($access->query($director->user, $this->professionalContext($director), Classroom::class)->whereKey($teacher->classroom_id)->exists(),
            'Uma atribuição vigente fora das revogações perdeu acesso.');
        $teaching = fn () => $access->query($teacher->user, $this->professionalContext($teacher), Classroom::class)
            ->whereKey($teacher->classroom_id)->exists();
        $representation = fn () => $access->permitsForDependent($family, new AccessContext($family->id, 'family', $case->guardian_link_id),
            FamilyPower::View, $case->guardianLink->dependent_person_id);
        if ($isRevoked) {
            foreach ([$teaching, $representation] as $check) {
                try {
                    $check();
                    throw new RehearsalCheckFailed('Um vínculo revogado ainda permite acesso.');
                } catch (HttpException $exception) {
                    self::require($exception->getStatusCode() === 403, 'A revogação não produziu o bloqueio esperado.');
                }
            }

            return;
        }

        self::require($teaching() && $representation(), 'Os vínculos vigentes da cópia não foram recuperados.');
        $otherClassroom = Classroom::where('region_id', '<>', $teacher->region_id)->where('name', $teacher->classroom->name)->sole();
        self::require($access->query($teacher->user, $this->professionalContext($teacher), Classroom::class)->whereKey($otherClassroom->id)->doesntExist(),
            'O vínculo recuperado alcança uma turma homônima de outra regional.');
    }

    private function verifyEncryption(): void
    {
        $profile = StudentProfile::sole();
        $ciphertext = $profile->getRawOriginal('birth_date');
        try {
            (new Encrypter(random_bytes(32), 'AES-256-CBC'))->decryptString($ciphertext);
            throw new RehearsalCheckFailed('Uma chave de aplicação incorreta conseguiu ler o perfil.');
        } catch (DecryptException) {
            self::require($profile->birth_date === '2021-08-19', 'O perfil cifrado não foi recuperado com a chave da cópia.');
        }
    }

    private function endAssignment(): void
    {
        $director = $this->director();
        app(AssignmentManager::class)->revoke($director->user, $this->professionalContext($director), $this->teacher()->id);
    }

    private function endRepresentation(): void
    {
        $reviewer = $this->reviewer();
        app(RepresentationReviews::class)->revoke($reviewer->user, $this->professionalContext($reviewer), $this->familyCase()->id, self::REVOCATION_REFERENCE);
    }

    private function teacher(): AccessAssignment
    {
        return AccessAssignment::where('role', 'teacher')->whereRelation('user', 'demo_code', 'ana')->sole();
    }

    private function director(): AccessAssignment
    {
        return AccessAssignment::where('role', 'local_director')->whereRelation('user', 'demo_code', 'dora')->sole();
    }

    private function reviewer(): AccessAssignment
    {
        return AccessAssignment::where('role', 'secretary')->whereRelation('user', 'email', AccountEntryDemoSeeder::OPERATOR_EMAIL)->sole();
    }

    private function familyCase(): RepresentationRequest
    {
        return RepresentationRequest::whereRelation('registrationRequest.user', 'email', AccountEntryDemoSeeder::FAMILY_EMAIL)->sole();
    }

    private function professionalContext(AccessAssignment $assignment): AccessContext
    {
        return new AccessContext($assignment->user_id, 'assignment', $assignment->id);
    }

    private function familyRequest(User $user, ?string $sessionId = null): Request
    {
        $request = Request::create('/familia/dependente');
        $request->setUserResolver(fn () => $user);
        $session = app('session')->driver();
        $session->setId($sessionId);
        $session->start();
        $request->setLaravelSession($session);

        return $request;
    }
}

try {
    $phase = $argv[1] ?? '';
    $run = getenv('IBUC_RECOVERY_RUN') ?: '';
    RecoveryScenario::require(in_array($phase, ['snapshot', 'revoke', 'reconcile'], true) && preg_match('/\A[a-f0-9]{32}\z/', $run) === 1,
        'Execute o cenário pelo roteiro de recuperação isolado.');
    $dataDirectory = realpath(getenv('LOCALAPPDATA').'/IBUC/recovery-rehearsals/'.$run.'/data');
    RecoveryScenario::require($dataDirectory !== false, 'Diretório descartável do ensaio indisponível.');
    require __DIR__.'/../vendor/autoload.php';
    $app = require __DIR__.'/../bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
    $database = $phase === 'reconcile' ? 'ibuc_structure_test' : 'ibuc_structure_demo';
    RecoveryScenario::require($app->environment('local') && DB::getDefaultConnection() === 'pgsql'
        && config('database.connections.pgsql.host') === '127.0.0.1' && in_array(config('database.connections.pgsql.url'), [null, ''], true)
        && config('database.connections.pgsql.database') === $database && config('session.driver') === 'database',
        'A configuração não corresponde ao ensaio isolado.');
    RecoveryScenario::require(realpath(DB::selectOne('SHOW data_directory')->data_directory) === $dataDirectory
        && DB::selectOne('SELECT current_database() AS name')->name === $database, 'Conexão com cluster diferente do ensaio.');

    $scenario = new RecoveryScenario;
    $input = $phase === 'snapshot' ? [] : json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
    $output = match ($phase) {
        'snapshot' => $scenario->snapshot(),
        'revoke' => $scenario->revoke($input['watermark']),
        'reconcile' => $scenario->reconcile($input['inventory'], $input['journal']),
    };
    fwrite(STDOUT, json_encode($output, JSON_THROW_ON_ERROR).PHP_EOL);
} catch (RehearsalCheckFailed $exception) {
    fwrite(STDERR, $exception->getMessage().PHP_EOL);
    exit(1);
} catch (Throwable $exception) {
    // Native exceptions can include SQL bindings. Keep those details out of the exercise output.
    fwrite(STDERR, 'Falha no cenário isolado ('.get_class($exception).').'.PHP_EOL);
    exit(1);
}
