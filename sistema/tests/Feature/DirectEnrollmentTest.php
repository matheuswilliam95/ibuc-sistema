<?php

namespace Tests\Feature;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Accounts\AccountSession;
use App\Audit\AuditAction;
use App\Models\AccessAssignment;
use App\Models\Classroom;
use App\Models\DirectEnrollmentIntake;
use App\Models\Enrollment;
use App\Models\GuardianLink;
use App\Models\LocalUnit;
use App\Models\Person;
use App\Models\StudentProfile;
use App\Models\User;
use Database\Seeders\StructureDemoSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\PostgresTestCase;

final class DirectEnrollmentTest extends PostgresTestCase
{
    private LocalUnit $unit;

    private LocalUnit $neighbor;

    private Classroom $classroom;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-13 18:00:00', 'America/Sao_Paulo'));
        config(['structure.demo_enabled' => true, 'accounts.demo_enabled' => true, 'structure.examples_enabled' => false]);
        $this->seed(StructureDemoSeeder::class);
        $this->unit = LocalUnit::where('code', 'JARDIM')->sole();
        $this->neighbor = LocalUnit::where('code', 'FAROL')->sole();
        $this->classroom = Classroom::where('local_unit_id', $this->unit->id)->firstOrFail();
        Storage::fake('library');
    }

    public function test_only_the_secretarys_active_unit_can_prepare_and_open_a_direct_intake(): void
    {
        $create = $this->url('create');
        $store = $this->url('store');
        $this->get($create)->assertRedirect(route('accounts.login'));
        $this->enter('local_director', $this->unit);
        $this->get($create)->assertForbidden();
        $this->post($store, $this->fields())->assertForbidden();

        $this->enter('secretary', $this->unit);
        $this->get(route('home.work'))->assertOk()->assertSee($create);
        $this->get($create)->assertOk()->assertSeeText('Dados do aluno')->assertSeeText('Dados do responsável legal')
            ->assertSeeText($this->classroom->name)->assertHeaderContains('Cache-Control', 'no-store');
        $otherClassroom = Classroom::where('local_unit_id', $this->neighbor->id)->firstOrFail();
        $this->post($store, array_replace($this->fields(), ['classroom_id' => $otherClassroom->id]))->assertNotFound();
        $this->assertDatabaseCount('direct_enrollment_intakes', 0);

        $this->post($store, $this->fields())->assertStatus(303);
        $draft = DirectEnrollmentIntake::sole();
        $this->enter('secretary', $this->neighbor);
        foreach (['sheet', 'edit', 'signature'] as $page) {
            $this->get(route('enrollment.staff.direct.'.$page, ['intake' => $draft->id]))->assertNotFound();
        }
        $this->post(route('enrollment.staff.direct.confirm', ['intake' => $draft->id]), [])->assertNotFound();
        $this->get(route('enrollment.staff.direct.index'))->assertOk()->assertDontSeeText($draft->details['child_name']);
        $this->assertDatabaseCount('enrollments', 0);
    }

    public function test_paper_signature_effectivates_a_direct_enrollment_without_a_waitlist_or_a_child_account(): void
    {
        $this->enter('secretary', $this->unit);
        $accounts = User::count();
        $payload = $this->fields();
        $this->post($this->url('store'), $payload)->assertStatus(303);
        $draft = DirectEnrollmentIntake::sole();
        $this->post($this->url('store'), $payload)->assertRedirect($this->url('sheet', $draft));
        $this->assertDatabaseCount('direct_enrollment_intakes', 1);
        $this->assertDatabaseCount('people', 0);
        $this->assertDatabaseCount('enrollments', 0);
        $this->assertStringNotContainsString($payload['child_name'], $draft->getRawOriginal('details'));

        $this->get($this->url('index'))->assertOk()->assertSeeText($payload['child_name']);
        $this->get($this->url('sheet', $draft))->assertOk()->assertHeaderContains('Cache-Control', 'no-store')
            ->assertSeeText('Ficha de matrícula')->assertSeeText('Autorização de imagem e voz')->assertSeeText('Autorização opcional')
            ->assertSeeText($draft->documentReference())->assertSeeText($payload['child_name'])->assertSeeText('10/04/2018')
            ->assertSeeText($payload['guardian_name'])->assertSeeText('Segundo telefone')->assertSeeText('+5531988880000');
        $this->get($this->url('signature', $draft))->assertOk()->assertSeeText('Registrar assinatura e efetivar');
        $signature = $this->url('confirm', $draft);
        $this->post($signature, ['preparation_version' => 1, 'confirmed' => '1'])->assertSessionHasErrors('file');
        $this->post($signature, ['preparation_version' => 1, 'file' => $this->paper()])->assertSessionHasErrors('confirmed');
        $signed = ['preparation_version' => 1, 'confirmed' => '1'];
        $history = route('enrollment.staff.memberships', ['region' => $this->unit->region_id]);
        $this->post($signature, $signed + ['file' => $this->paper()])->assertRedirect($history);
        $this->post($signature, $signed + ['file' => $this->paper()])->assertRedirect($history);

        $record = Enrollment::sole();
        $profile = StudentProfile::where('person_id', $record->dependent_person_id)->sole();
        $this->assertSame($draft->id, $record->direct_intake_id);
        $this->assertNull($record->waitlist_entry_id);
        $this->assertNull($draft->fresh()->details);
        $this->assertSame($this->classroom->id, $record->classroom_id);
        $this->assertSame('+5531999990000', $profile->contacts()->sole()->phone);
        $this->assertSame($accounts, User::count());
        $this->assertDatabaseCount('unit_waitlists', 0);
        $this->assertDatabaseCount('unit_waitlist_entries', 0);
        $this->assertDatabaseCount('enrollment_signed_documents', 1);
        $this->assertFalse(GuardianLink::forFamilyContext()->whereKey($record->intake_guardian_link_id)->exists());
        $this->assertStringNotContainsString('%PDF', Storage::disk('library')->get($record->signedDocument->path));
        $this->assertDatabaseHas('audit_events', ['action' => AuditAction::DirectEnrollmentConfirmed->value, 'resource_id' => $draft->id,
            'classroom_id' => $this->classroom->id, 'actor_id' => auth()->id()]);
        $this->get($history)->assertOk()->assertSeeText($payload['child_name'])->assertSeeText('Baixar documento assinado');
        $this->get($this->url('index'))->assertOk()->assertDontSeeText($payload['child_name']);
    }

    public function test_a_match_requires_confirmation_and_an_edited_preparation_invalidates_the_old_sheet(): void
    {
        $actor = $this->enter('secretary', $this->unit);
        $payload = $this->fields();
        $student = Person::create(['name' => $payload['child_name'], 'reference' => 'ALUNO-ENSAIO']);
        StudentProfile::create(['person_id' => $student->id, 'local_unit_id' => $this->unit->id,
            'birth_date' => '2018-04-10', 'updated_by' => $actor->id]);
        $this->post($this->url('store'), $payload)->assertUnprocessable()->assertSeeText('ALUNO-ENSAIO');
        $this->assertDatabaseCount('direct_enrollment_intakes', 0);

        $this->post($this->url('store'), $payload + ['person_id' => $student->id])->assertStatus(303);
        $draft = DirectEnrollmentIntake::sole();
        $this->assertSame($student->id, $draft->student_id);
        $updated = array_replace($payload, ['guardian_phone' => '(31) 96666-0000']);
        $this->post($this->url('update', $draft), $updated + ['version' => 1, 'person_id' => $student->id])->assertStatus(303);
        $this->assertSame(2, $draft->fresh()->version);

        $this->post($this->url('confirm', $draft), ['preparation_version' => 1, 'confirmed' => '1', 'file' => $this->paper()])
            ->assertSessionHasErrors('preparation_version');
        $this->assertDatabaseCount('enrollments', 0);
        $this->post($this->url('confirm', $draft), ['preparation_version' => 2, 'confirmed' => '1', 'file' => $this->paper()])->assertStatus(303);
        $this->assertSame($student->id, Enrollment::sole()->dependent_person_id);
        $this->post($this->url('store'), $this->fields() + ['person_id' => $student->id])->assertUnprocessable()
            ->assertSeeText('Existe uma matrícula para este módulo.');
    }

    public function test_capacity_is_rechecked_on_confirmation_and_expired_drafts_are_pruned(): void
    {
        $this->enter('secretary', $this->unit);
        $this->classroom->update(['capacity' => 1]);
        $this->post($this->url('store'), array_replace($this->fields(), ['birth_date' => '31/02/2018', 'guardian_phone' => '123']))
            ->assertUnprocessable()->assertSeeText('Informe uma data de nascimento válida')->assertSeeText('Informe um telefone válido com DDD.');
        $this->post($this->url('store'), $this->fields())->assertStatus(303);
        $first = DirectEnrollmentIntake::sole();
        $this->post($this->url('store'), array_replace($this->fields(), ['child_name' => 'Segundo Aluno de Ensaio']))->assertStatus(303);
        $second = DirectEnrollmentIntake::whereKeyNot($first->id)->sole();
        $signed = ['preparation_version' => 1, 'confirmed' => '1'];
        $this->post($this->url('confirm', $first), $signed + ['file' => $this->paper()])->assertStatus(303);
        $this->post($this->url('confirm', $second), $signed + ['file' => $this->paper()])->assertSessionHasErrors('classroom_id');
        $this->assertDatabaseCount('enrollments', 1);
        $this->assertDatabaseCount('people', 2);
        $this->assertCount(1, Storage::disk('library')->allFiles());

        $this->travel(DirectEnrollmentIntake::DRAFT_DAYS + 1)->days();
        $this->get($this->url('sheet', $second))->assertNotFound();
        $this->artisan('model:prune', ['--model' => [DirectEnrollmentIntake::class]])->assertSuccessful();
        $this->assertModelMissing($second);
        $this->assertModelExists($first);
        $this->assertDatabaseCount('enrollments', 1);
    }

    private function fields(): array
    {
        return ['child_name' => 'Aluno de Ensaio', 'birth_date' => '10/04/2018', 'guardian_name' => 'Responsável de Ensaio',
            'guardian_relationship' => 'father', 'guardian_phone' => '(31) 99999-0000', 'guardian_additional_phone' => '(31) 98888-0000',
            'guardian_email' => 'familia@example.test', 'submission_key' => (string) Str::uuid(), 'classroom_id' => $this->classroom->id];
    }

    private function url(string $page, ?DirectEnrollmentIntake $draft = null): string
    {
        return route('enrollment.staff.direct.'.$page, array_filter(['intake' => $draft?->id, 'region' => $this->unit->region_id]));
    }

    private function paper(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('ficha-ficticia.pdf', "%PDF-1.4\n%%EOF\n");
    }

    private function enter(string $role, LocalUnit $unit): User
    {
        $user = User::factory()->create(['is_active' => true])->fresh();
        $operator = User::factory()->create(['is_active' => true]);
        $assignment = AccessAssignment::create([
            'user_id' => $user->id, 'role' => $role, 'scope' => 'unit', 'region_id' => $unit->region_id, 'local_unit_id' => $unit->id,
            'requested_by' => $operator->id, 'approved_by' => $operator->id, 'starts_at' => now()->subDay(),
            'approved_at' => now()->subDay(), 'decision_reference' => 'DEMO-MATRICULA', 'reason' => 'Atribuição de ensaio.', 'status' => 'active',
        ]);
        $this->actingAs($user)->withSession([
            AccountSession::KEY => ['user_id' => $user->id, 'version' => $user->auth_version, 'mfa' => false, 'password_at' => now()->timestamp],
            AccessControl::SESSION_KEY => (new AccessContext($user->id, 'assignment', $assignment->id))->toArray(),
        ]);

        return $user;
    }
}
