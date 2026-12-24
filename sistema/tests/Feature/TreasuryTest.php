<?php

namespace Tests\Feature;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Accounts\AccountSession;
use App\Audit\AuditAction;
use App\Library\LibraryDownloads;
use App\Models\AccessAssignment;
use App\Models\LocalUnit;
use App\Models\TreasuryDocument;
use App\Models\TreasuryExpense;
use App\Models\TreasuryFile;
use App\Models\TreasuryOption;
use App\Models\TreasuryPayment;
use App\Models\TreasurySupplier;
use App\Models\User;
use App\Organization\ResponsibilityArea;
use App\Organization\UnitResponsibilities;
use Database\Seeders\StructureDemoSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\PostgresTestCase;

final class TreasuryTest extends PostgresTestCase
{
    private LocalUnit $unit;

    private AccessAssignment $director;

    private AccessAssignment $treasurer;

    private AccessAssignment $partner;

    private TreasuryOption $category;

    private TreasuryOption $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-03-16T12:00:00-03:00'));
        config(['structure.demo_enabled' => true, 'accounts.demo_enabled' => true]);
        Storage::fake('library');
    }

    private function prepareFixture(): void
    {
        $this->seed(StructureDemoSeeder::class);
        $this->unit = LocalUnit::where('code', 'JARDIM')->sole();
        $this->director = $this->directorFor($this->unit);
        $owners = [User::factory()->create(['is_active' => true]), User::factory()->create(['is_active' => true])];
        [$this->treasurer, $this->partner] = $this->designate($this->director, ResponsibilityArea::Treasury, $owners);
        $this->enter($this->treasurer);
        $this->post(route('treasury.settings.store', 'category'), ['name' => 'Materiais de teste'])->assertSessionHasNoErrors();
        $this->post(route('treasury.settings.store', 'account'), ['name' => 'Caixa de teste'])->assertSessionHasNoErrors();
        $this->category = TreasuryOption::where('kind', 'category')->sole();
        $this->account = TreasuryOption::where('kind', 'account')->sole();
    }

    public function test_a_purchase_draft_with_a_camera_photo_and_supplier_can_be_resumed_reviewed_and_paid(): void
    {
        $this->prepareFixture();
        $this->get(route('home.work'))->assertOk()->assertSee('Abrir Tesouraria');
        $this->get(route('treasury.overview'))->assertOk()->assertSee('Gastos do núcleo');
        $this->get(route('treasury.expenses.create', ['mode' => 'purchase']))->assertOk()->assertSee('Tirar foto da notinha');
        $fields = $this->expenseFields(['kind' => 'purchase', 'intent' => 'draft', 'new_supplier' => 'Papelaria Fictícia']);
        $this->post(route('treasury.expenses.store'), $fields + ['photo' => $this->photo()])->assertSessionHasNoErrors();
        $expense = TreasuryExpense::sole();
        $this->assertSame('draft', $expense->status);
        $this->assertSame('Papelaria Fictícia', $expense->supplier_name);
        $this->assertSame('pending', $expense->documents()->sole()->status);
        Storage::disk('library')->assertExists(TreasuryFile::sole()->path);

        $this->postJson(route('treasury.expenses.store'), $fields)->assertRedirect(route('treasury.expenses.show', $expense));
        $this->assertDatabaseCount('treasury_expenses', 1);
        $this->assertDatabaseCount('treasury_suppliers', 1);
        $this->get(route('treasury.expenses.edit', $expense))->assertOk()->assertSee('Papelaria Fictícia');
        $this->put(route('treasury.expenses.update', $expense), [
            'supplier_id' => $expense->supplier_id, 'kind' => 'purchase',
        ] + $this->expenseFields())->assertSessionHasNoErrors();
        $this->get(route('treasury.expenses.index', ['q' => 'Papelaria']))->assertOk()->assertSee('Papelaria Fictícia');
        $this->get(route('treasury.documents.queue'))->assertOk()->assertSee('Compra de papel');

        $this->enter($this->partner);
        $note = $expense->documents()->sole();
        $this->get(route('treasury.documents.show', $note))->assertOk()->assertSee('Aceitar documento');
        $this->post(route('treasury.documents.review', $note), $this->noteFields('101', '60,00') + ['decision' => 'accepted'])->assertSessionHasNoErrors();
        $this->post(route('treasury.documents.store', $expense), $this->noteFields('102', '40,00') + [
            'submission_key' => (string) Str::uuid(), 'files' => [$this->pdf()],
        ])->assertSessionHasNoErrors();
        $second = $expense->documents()->where('number', '102')->sole();
        $this->get(route('treasury.expenses.show', $expense))->assertOk()->assertSee('R$ 60,00')->assertSee('R$ 40,00');
        $this->post(route('treasury.expenses.pay', $expense), $this->paymentFields())->assertSessionHasNoErrors();
        $this->post(route('treasury.documents.review', $second), $this->noteFields('102', '40,00') + ['decision' => 'accepted'])->assertSessionHasNoErrors();
        $this->post(route('treasury.documents.append', $second), ['files' => [
            UploadedFile::fake()->createWithContent('ficticia.xml', '<?xml version="1.0"?><nfeProc><NFe/></nfeProc>'),
        ]])->assertSessionHasNoErrors();
        $this->get(route('treasury.expenses.show', $expense))->assertOk()->assertSee('Completa')->assertSee('Paga');
        $this->assertSame($this->treasurer->user_id, $expense->created_by);
        $this->assertSame($this->partner->user_id, $expense->payments()->sole()->recorded_by);
        $this->assertSame(2, $second->files()->count());
        $this->assertDatabaseCount('treasury_payments', 1);
        $this->post(route('treasury.documents.review', $second), ['decision' => 'pending', 'reason' => 'Rever o valor do documento de teste.'])->assertSessionHasNoErrors();
        $report = $this->get(route('treasury.export', ['from' => '2026-02-01', 'to' => '2026-02-28', 'basis' => 'cash']))->assertOk();
        $this->assertStringContainsString('100,00;0,00;100,00', $report->streamedContent());
        $this->assertStringContainsString('60,00;40,00', $report->streamedContent());
    }

    public function test_access_follows_the_approved_designation_and_files_follow_the_unit(): void
    {
        $this->prepareFixture();
        $record = $this->expense();
        $this->post(route('treasury.documents.store', $record), [
            'submission_key' => (string) Str::uuid(), 'files' => [$this->pdf()],
        ])->assertSessionHasNoErrors();
        $file = TreasuryFile::sole();
        $context = $this->context($this->treasurer);
        $route = ['expense' => $record->id, 'file' => $file->id];
        $link = app(LibraryDownloads::class)->url('treasury.documents.file', $route, $this->treasurer->user, $context);
        $this->get($link)->assertOk()->assertDownload($file->downloadName());
        $this->get(route('treasury.documents.file', $route))->assertForbidden();

        $neighbor = LocalUnit::where('code', 'PONTE')->sole();
        $other = $this->designate($this->directorFor($neighbor), ResponsibilityArea::Treasury, [User::factory()->create(['is_active' => true])])[0];
        $this->enter($other);
        $this->get(route('treasury.expenses.index'))->assertOk()->assertDontSee('Compra de papel');
        $this->get(route('treasury.expenses.show', $record))->assertNotFound();
        $this->get($link)->assertForbidden();
        $otherLink = app(LibraryDownloads::class)->url('treasury.documents.file', $route, $other->user, $this->context($other));
        $this->get($otherLink)->assertNotFound();
        $this->postJson(route('treasury.expenses.pay', $record), $this->paymentFields())->assertNotFound();

        $events = $this->designate($this->director, ResponsibilityArea::Events, [$this->treasurer->user])[0];
        $this->enter($events);
        $this->get(route('home.work'))->assertOk()->assertDontSee('Abrir Tesouraria');
        $this->getJson(route('treasury.overview'))->assertForbidden();
        $this->getJson(route('treasury.export'))->assertForbidden();
        $this->enter($this->director);
        $this->getJson(route('treasury.overview'))->assertForbidden();

        $designation = $this->treasurer->responsibilityMember->responsibility;
        app(UnitResponsibilities::class)->end($this->director->user, $this->context($this->director), $this->unit->id, $designation->id, 'Encerramento fictício.');
        $this->enter($this->treasurer);
        $this->getJson($link)->assertForbidden();
    }

    public function test_cash_and_competence_use_different_dates_with_idempotency_and_reversal(): void
    {
        $this->prepareFixture();
        $expense = $this->expense();
        $payment = $this->paymentFields();
        $this->post(route('treasury.expenses.pay', $expense), $payment)->assertSessionHasNoErrors();
        $this->post(route('treasury.expenses.pay', $expense), $payment)->assertSessionHasNoErrors();
        $this->postJson(route('treasury.expenses.pay', $expense), $this->paymentFields())->assertConflict();
        $this->assertDatabaseCount('treasury_payments', 1);
        $this->assertDatabaseCount('treasury_expense_events', 2);

        $january = $this->get(route('treasury.overview', ['from' => '2026-01-01', 'to' => '2026-01-31']))->viewData('totals');
        $february = $this->get(route('treasury.overview', ['from' => '2026-02-01', 'to' => '2026-02-28']))->viewData('totals');
        $this->assertSame(10000, $january['competence']);
        $this->assertSame(0, $january['paid']);
        $this->assertSame(10000, $february['paid']);
        $this->assertSame(0, $february['competence']);

        $record = TreasuryPayment::sole();
        $this->get(route('treasury.expenses.adjustment', ['expense' => $expense->id, 'decision' => 'reverse']))->assertOk();
        $this->post(route('treasury.expenses.adjust', ['expense' => $expense->id, 'decision' => 'reverse']), [
            'payment_id' => $record->id, 'reason' => 'Devolução fictícia', 'reversed_on' => '2026-03-07',
        ])->assertSessionHasNoErrors();
        $march = $this->get(route('treasury.overview', ['from' => '2026-03-01', 'to' => '2026-03-31']))->viewData('totals');
        $this->assertSame(10000, $march['refunded']);
        $this->assertSame(-10000, $march['net']);
        $this->assertSame('reversed', $expense->fresh()->status);
    }

    public function test_duplicate_notes_and_unsafe_files_are_rejected_and_documentary_exceptions_are_audited(): void
    {
        $this->prepareFixture();
        $expense = $this->expense(['kind' => 'purchase', 'new_supplier' => 'Fornecedor sintético']);
        $other = $this->expense(['kind' => 'purchase', 'supplier_id' => $expense->supplier_id]);
        $fields = $this->noteFields('990', '120,00') + ['access_key' => str_repeat('1', 44)];
        $this->post(route('treasury.documents.store', $expense), $fields + [
            'submission_key' => (string) Str::uuid(), 'files' => [$this->pdf()],
        ])->assertSessionHasNoErrors();
        $this->postJson(route('treasury.documents.store', $other), $fields + [
            'submission_key' => (string) Str::uuid(), 'files' => [$this->pdf()],
        ])->assertUnprocessable()->assertJsonValidationErrors('number');
        $this->postJson(route('treasury.documents.store', $other), [
            'submission_key' => (string) Str::uuid(), 'files' => [
                $this->pdf(), UploadedFile::fake()->createWithContent('arquivo.xml', '<!DOCTYPE nota [<!ENTITY exemplo "sintetico">]><nota>&exemplo;</nota>'),
            ],
        ])->assertUnprocessable()->assertJsonValidationErrors('files');
        $this->assertDatabaseCount('treasury_documents', 1);
        $this->assertCount(1, Storage::disk('library')->allFiles());

        $note = TreasuryDocument::sole();
        $this->post(route('treasury.documents.review', $note), ['decision' => 'accepted'] + $fields)->assertSessionHasNoErrors();
        $this->get(route('treasury.documents.queue'))->assertOk()->assertSee('R$ 120,00');
        $this->get(route('treasury.documents.exception-form', $expense))->assertOk()->assertSee('Valor em divergência');
        $this->post(route('treasury.documents.exception', $expense), ['decision' => 'close', 'reason' => 'Justificativa de ensaio.'])->assertSessionHasNoErrors();
        $this->get(route('treasury.expenses.show', $expense))->assertOk()->assertSee('Encerrada com justificativa')->assertSee('Justificativa de ensaio.');
        $this->assertDatabaseHas('audit_events', ['action' => AuditAction::TreasuryDocumentException->value,
            'actor_id' => $this->treasurer->user_id, 'local_unit_id' => $this->unit->id, 'resource_id' => $expense->id]);
    }

    public function test_supplier_management_preserves_old_purchase_names_and_reports_escape_spreadsheet_text(): void
    {
        $this->prepareFixture();
        $this->get(route('treasury.suppliers.create'))->assertOk();
        $this->post(route('treasury.suppliers.store'), ['name' => 'Comércio Fictício', 'cnpj' => '12.345.678/0001-00'])->assertSessionHasNoErrors();
        $this->postJson(route('treasury.suppliers.store'), ['name' => 'Outro nome', 'cnpj' => '12345678000100'])
            ->assertUnprocessable()->assertJsonValidationErrors('cnpj');
        $supplier = TreasurySupplier::sole();
        $this->get(route('treasury.suppliers.index', ['q' => '12.345.678/0001-00']))->assertOk()->assertSee('Comércio Fictício');
        $expense = $this->expense(['kind' => 'purchase', 'supplier_id' => $supplier->id, 'description' => '=0+1']);
        $this->put(route('treasury.suppliers.update', $supplier), ['name' => 'Novo nome fictício', 'cnpj' => $supplier->cnpj])->assertSessionHasNoErrors();
        $this->patch(route('treasury.suppliers.state', $supplier), ['active' => '0'])->assertSessionHasNoErrors();
        $this->get(route('treasury.expenses.show', $expense))->assertOk()->assertSee('Comércio Fictício');
        $this->postJson(route('treasury.expenses.store'), ['kind' => 'purchase', 'supplier_id' => $supplier->id] + $this->expenseFields())
            ->assertUnprocessable()->assertJsonValidationErrors('supplier_id');
        $csv = $this->get(route('treasury.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString("'=0+1", $csv);
    }

    public function test_simultaneous_confirmations_by_two_treasurers_create_one_payment(): void
    {
        $schema = 't45_race_'.Str::lower(Str::random(12));
        $original = DB::getDefaultConnection();
        config(['database.connections.treasury_race' => array_replace(config("database.connections.$original"), ['search_path' => $schema])]);
        $database = DB::connection('treasury_race');
        $database->statement('CREATE SCHEMA "'.$schema.'"');
        $workers = [];

        try {
            DB::setDefaultConnection('treasury_race');
            $this->artisan('migrate', ['--database' => 'treasury_race', '--force' => true])->assertExitCode(0);
            $this->prepareFixture();
            $expense = $this->expense();
            $key = (string) Str::uuid();
            $database->beginTransaction();
            LocalUnit::whereKey($this->unit->id)->lockForUpdate()->firstOrFail();
            foreach ([$this->treasurer, $this->partner] as $index => $assignment) {
                $workers[] = $worker = new Process([
                    PHP_BINARY, base_path('tests/Support/record-treasury-payment.php'), $schema, (string) $expense->id,
                    (string) $this->account->id, (string) $assignment->user_id, (string) $assignment->id, $key, $schema.'_'.$index,
                ], base_path(), timeout: 55);
                $worker->start();
            }

            $until = microtime(true) + 35;
            do {
                $database->selectOne('SELECT pg_stat_clear_snapshot()');
                $waiting = $database->selectOne("SELECT count(*) AS total FROM pg_stat_activity
                    WHERE application_name IN (?, ?) AND wait_event_type = 'Lock'
                    AND query LIKE '%local_units%for update%'", [$schema.'_0', $schema.'_1'])->total;
                if ($waiting === 2 || ! $workers[0]->isRunning() || ! $workers[1]->isRunning()) {
                    break;
                }
                usleep(100_000);
            } while (microtime(true) < $until);
            $this->assertSame(2, $waiting, 'As duas requisições devem aguardar o bloqueio do mesmo núcleo.');
            $database->commit();

            foreach ($workers as $worker) {
                $this->assertSame(0, $worker->wait(), $worker->getErrorOutput().$worker->getOutput());
            }
            $this->assertSame('paid', $expense->fresh()->status);
            $this->assertSame(1, $expense->payments()->count());
            $this->assertSame(1, $expense->activity()->where('action', 'like', 'Baixa #% registrada')->count());
        } finally {
            if ($database->transactionLevel() > 0) {
                $database->rollBack();
            }
            foreach ($workers as $worker) {
                $worker->stop(1);
            }
            DB::setDefaultConnection($original);
            $database->statement('DROP SCHEMA "'.$schema.'" CASCADE');
            DB::purge('treasury_race');
        }
    }

    private function expenseFields(array $changes = []): array
    {
        return $changes + [
            'submission_key' => (string) Str::uuid(), 'document_key' => (string) Str::uuid(),
            'intent' => 'confirm', 'kind' => 'expense', 'amount' => '100,00',
            'description' => 'Compra de papel', 'category_id' => $this->category->id, 'incurred_on' => '2026-01-28',
        ];
    }

    private function expense(array $changes = []): TreasuryExpense
    {
        $fields = $this->expenseFields($changes);
        $this->post(route('treasury.expenses.store'), $fields)->assertSessionHasNoErrors();

        return TreasuryExpense::where('submission_key', $fields['submission_key'])->sole();
    }

    private function paymentFields(): array
    {
        return ['payment_key' => (string) Str::uuid(), 'paid_on' => '2026-02-03', 'account_id' => $this->account->id, 'method' => 'pix'];
    }

    private function noteFields(string $number, string $amount): array
    {
        return ['kind' => 'invoice', 'number' => $number, 'series' => '1', 'issuer' => 'Fornecedor fictício',
            'issued_on' => '2026-01-28', 'amount' => $amount];
    }

    private function pdf(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('notinha-teste.pdf', "%PDF-1.4\n%%EOF\n");
    }

    private function photo(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('cupom-ficticio.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jXcAAAAASUVORK5CYII=',
        ));
    }

    private function directorFor(LocalUnit $unit): AccessAssignment
    {
        $director = User::factory()->create(['is_active' => true]);
        $authority = User::factory()->create(['is_active' => true]);

        return AccessAssignment::create([
            'user_id' => $director->id, 'role' => 'local_director', 'scope' => 'unit', 'region_id' => $unit->region_id,
            'local_unit_id' => $unit->id, 'starts_at' => now()->subDay(), 'status' => 'active', 'requested_by' => $authority->id,
            'approved_by' => $authority->id, 'approved_at' => now()->subDay(), 'reason' => 'Ensaio local.', 'decision_reference' => 'TEST-T45',
        ]);
    }

    private function designate(AccessAssignment $director, ResponsibilityArea $area, array $users): array
    {
        $context = $this->context($director);
        $board = app(UnitResponsibilities::class);
        foreach ($users as $user) {
            if (! AccessAssignment::inEffect()->where('user_id', $user->id)->where('local_unit_id', $director->local_unit_id)->exists()) {
                AccessAssignment::create([
                    'user_id' => $user->id, 'role' => 'secretary', 'scope' => 'unit',
                    'region_id' => $director->region_id, 'local_unit_id' => $director->local_unit_id,
                    'starts_at' => now()->subDay(), 'status' => 'active', 'requested_by' => $director->user_id,
                    'approved_by' => $director->user_id, 'approved_at' => now()->subDay(),
                    'decision_reference' => 'TEST-T45', 'reason' => 'Cadastro fictício já vinculado ao núcleo.',
                ]);
            }
        }
        $record = $board->create($director->user, $context, $director->local_unit_id, [
            'area' => $area->value, 'member_count' => count($users), 'request_key' => (string) Str::uuid(),
            'starts_at' => now()->subHour()->setTimezone($director->localUnit->region->timezone)->format('Y-m-d\TH:i'),
            'members' => array_map(fn (User $user) => ['user_id' => $user->id], $users),
        ]);
        $board->approve($director->user, $context, $director->local_unit_id, $record->id, 'TESTE-T45', false);

        return array_map(fn (User $user) => AccessAssignment::where('user_id', $user->id)
            ->whereIn('unit_responsibility_member_id', $record->members()->select('id'))->sole(), $users);
    }

    private function context(AccessAssignment $assignment): AccessContext
    {
        return new AccessContext($assignment->user_id, 'assignment', $assignment->id);
    }

    private function enter(AccessAssignment $assignment): void
    {
        $user = $assignment->user;
        if (! $user->mfa_confirmed_at) {
            $user->forceFill(['mfa_confirmed_at' => now()])->save();
        }
        $this->actingAs($user)->withSession([
            AccountSession::KEY => ['user_id' => $user->id, 'version' => $user->auth_version, 'mfa' => true, 'password_at' => now()->timestamp],
            AccessControl::SESSION_KEY => $this->context($assignment)->toArray(),
        ]);
    }
}
