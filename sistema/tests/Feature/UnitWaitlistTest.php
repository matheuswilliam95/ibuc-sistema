<?php

namespace Tests\Feature;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Accounts\AccountSession;
use App\Audit\AuditAction;
use App\Library\LibraryDownloads;
use App\Models\AccessAssignment;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\EnrollmentSignedDocument;
use App\Models\GuardianLink;
use App\Models\LocalUnit;
use App\Models\Person;
use App\Models\StudentProfile;
use App\Models\UnitWaitlist;
use App\Models\UnitWaitlistEntry;
use App\Models\User;
use App\Waitlist\UnitWaitlists;
use Database\Seeders\StructureDemoSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\PostgresTestCase;

final class UnitWaitlistTest extends PostgresTestCase
{
    private LocalUnit $unit;

    private LocalUnit $otherUnit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-13 18:00:00', 'America/Sao_Paulo'));
        config(['structure.demo_enabled' => true, 'accounts.demo_enabled' => true, 'structure.examples_enabled' => false]);
        $this->seed(StructureDemoSeeder::class);
        $this->unit = LocalUnit::where('code', 'JARDIM')->sole();
        $this->otherUnit = LocalUnit::where('code', 'FAROL')->sole();
    }

    public function test_a_guest_can_join_the_right_waitlist_once_without_creating_people_accounts_or_enrollments(): void
    {
        $list = $this->openList();
        $public = route('waitlist.public.show', ['token' => $list->public_token]);
        $counts = [User::count(), Person::count(), Enrollment::count()];
        $this->get($public)->assertOk()->assertSee($this->unit->name)->assertSee('Data de nascimento')
            ->assertSee('Quer retirar o nome da lista?')->assertSee('href="mailto:privacidade@example.test"', false)
            ->assertHeaderContains('Cache-Control', 'no-store')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertDontSee('Entrar');
        $this->post($public, $this->fields() + ['unit_id' => $this->otherUnit->id, 'classroom_id' => 1])
            ->assertStatus(303)->assertRedirect($public);
        $entry = $list->entries()->sole();
        $this->assertSame('Criança de Ensaio', $entry->details['child_name']);
        $this->assertSame('+5531999990000', $entry->details['guardian_phone']);
        $this->assertArrayNotHasKey('health', $entry->details);
        $this->assertArrayNotHasKey('denomination', $entry->details);
        $this->assertSame(90, $entry->details['notice']['retention_days']);
        $this->assertTrue($entry->expires_at->equalTo(now()->addDays(90)));
        $this->assertStringNotContainsString('Criança de Ensaio', $entry->getRawOriginal('details'));
        $this->assertStringNotContainsString('999990000', $entry->getRawOriginal('details'));
        $this->get($public)->assertOk()->assertSee('Solicitação recebida')->assertDontSee('Criança de Ensaio');

        $this->post($public, array_replace($this->fields(), ['guardian_phone' => '+55 31 99999-0000']))->assertStatus(303);
        $this->assertSame(1, $list->entries()->count());
        $this->post($public, array_replace($this->fields(), ['child_name' => 'Irmã de Ensaio']))->assertStatus(303);
        $this->assertSame(2, $list->entries()->count());
        $this->assertSame($counts, [User::count(), Person::count(), Enrollment::count()]);
        $this->assertDatabaseHas('audit_events', ['action' => AuditAction::WaitlistSubmitted->value,
            'local_unit_id' => $this->unit->id, 'actor_id' => null, 'resource_id' => $entry->id]);
    }

    public function test_optional_details_are_captured_by_the_public_form_with_independent_consents(): void
    {
        $list = $this->openList();
        $public = route('waitlist.public.show', ['token' => $list->public_token]);
        $this->get($public)->assertOk()->assertSee('Segundo telefone de contato com DDD')->assertSee('Endereço residencial')
            ->assertSee('Sexo da criança ou adolescente')->assertSee('Alergias ou condições de saúde')
            ->assertSee('Igreja ou denominação')->assertSeeInOrder([
                'aria-labelledby="waitlist-guardian-title"', 'name="guardian_name"', 'name="address"',
                'aria-labelledby="waitlist-child-title"', 'name="child_name"', 'name="health_consent"', 'name="denomination_consent"',
                'aria-labelledby="waitlist-privacy-title"', 'name="consent"',
            ], false)->assertSee('Masculino')->assertSee('Feminino')->assertDontSee('value="other"', false);

        $this->post($public, $this->fields() + ['child_sex' => 'other'])
            ->assertUnprocessable()->assertSee('Selecione Masculino ou Feminino');
        $this->assertSame(0, $list->entries()->count());

        $extra = [
            'guardian_additional_phone' => '(31) 98888-0000', 'address' => 'Rua de Ensaio, 12',
            'child_sex' => 'female', 'health' => 'Cuidado de Ensaio', 'denomination' => 'Denominação de Ensaio',
        ];
        $this->post($public, $this->fields() + $extra + ['health_consent' => '1', 'denomination_consent' => '1'])->assertStatus(303);
        $entry = $list->entries()->sole();
        $this->assertSame('+5531988880000', $entry->details['guardian_additional_phone']);
        $this->assertSame($extra['address'], $entry->details['address']);
        $this->assertSame('female', $entry->details['child_sex']);
        $this->assertSame(UnitWaitlists::NOTICE_TEXT_VERSION, $entry->details['notice']['text_version']);
        $this->assertSame(['value' => $extra['health'], 'consent' => UnitWaitlists::HEALTH_CONSENT], $entry->details['health']);
        $this->assertSame(['value' => $extra['denomination'], 'consent' => UnitWaitlists::DENOMINATION_CONSENT], $entry->details['denomination']);
        foreach (['health', 'denomination', 'address'] as $field) {
            $this->assertStringNotContainsString($extra[$field], $entry->getRawOriginal('details'));
        }
        $this->post($public, array_replace($this->fields(), ['child_name' => 'Criança de Ensaio A']) + [
            'health' => $extra['health'], 'health_consent' => '1', 'child_sex' => 'male',
        ])->assertStatus(303);
        $this->post($public, array_replace($this->fields(), ['child_name' => 'Criança de Ensaio B']) + [
            'denomination' => $extra['denomination'], 'denomination_consent' => '1',
        ])->assertStatus(303);
        [$healthOnly, $denominationOnly] = $list->entries()->where('id', '>', $entry->id)->orderBy('id')->get();
        $this->assertArrayHasKey('health', $healthOnly->details);
        $this->assertSame('male', $healthOnly->details['child_sex']);
        $this->assertArrayNotHasKey('denomination', $healthOnly->details);
        $this->assertArrayHasKey('denomination', $denominationOnly->details);
        $this->assertArrayNotHasKey('health', $denominationOnly->details);
    }

    public function test_the_public_form_accepts_masked_dates_and_phones_and_checks_every_invalid_value(): void
    {
        $list = $this->openList();
        $public = route('waitlist.public.show', ['token' => $list->public_token]);
        $this->get($public)->assertOk()->assertSee('inputmode="numeric"', false)->assertDontSee('type="date"', false);

        $invalid = array_replace($this->fields(), [
            'birth_date' => '29/02/2017', 'guardian_phone' => '+55 (31) 9999-000',
            'guardian_additional_phone' => '(31) 12', 'guardian_email' => 'endereço-incompleto',
        ]);
        $this->post($public, $invalid)->assertUnprocessable()->assertSee('Informe uma data de nascimento válida.')
            ->assertSee('Informe um telefone com DDD.')->assertSee('Informe um segundo telefone com DDD.')
            ->assertSee('Informe um e-mail válido.')->assertSee('value="29/02/2017"', false);
        $this->assertSame(0, $list->entries()->count());

        $this->post($public, array_replace($this->fields(), [
            'birth_date' => '29/02/2016', 'guardian_phone' => '+55 (31) 99999-0000', 'guardian_additional_phone' => '+1 (202) 555-0100',
        ]))->assertStatus(303);
        $details = $list->entries()->sole()->details;
        $this->assertSame('2016-02-29', $details['birth_date']);
        $this->assertSame('+5531999990000', $details['guardian_phone']);
        $this->assertSame('+12025550100', $details['guardian_additional_phone']);
        $this->post($public, array_replace($this->fields(), ['birth_date' => '29022016']))->assertStatus(303);
        $this->assertSame(1, $list->entries()->count());
    }

    public function test_the_public_server_lists_all_required_items_when_a_form_is_incomplete(): void
    {
        $list = $this->openList();
        $public = route('waitlist.public.show', ['token' => $list->public_token]);

        $this->post($public, ['notice_version' => 1, 'notice_text_version' => UnitWaitlists::NOTICE_TEXT_VERSION])
            ->assertUnprocessable()->assertSee('Confira os campos antes de enviar')->assertSee('aria-label="Fechar o alerta de preenchimento"', false)
            ->assertSee('data-waitlist-error-field="guardian_name"', false)->assertSee('data-waitlist-error-field="consent"', false)
            ->assertSee('Preencha o nome completo do responsável.')
            ->assertSee('Selecione seu vínculo com a criança ou adolescente.')->assertSee('Informe um telefone com DDD.')
            ->assertSee('Preencha o nome completo da criança ou adolescente.')->assertSee('Preencha a data de nascimento da criança ou adolescente.')
            ->assertSee('Confirme que é responsável legal');
        $this->assertSame(0, $list->entries()->count());
    }

    public function test_another_purpose_or_a_consent_in_the_query_cannot_authorize_sensitive_data(): void
    {
        $list = $this->openList();
        $public = route('waitlist.public.show', ['token' => $list->public_token]);
        $extra = ['health' => 'Cuidado de Ensaio', 'denomination' => 'Denominação de Ensaio'];
        $this->post($public.'?health_consent=1', $this->fields() + $extra + ['denomination_consent' => '1'])
            ->assertUnprocessable()->assertSee('marque a autorização de saúde')->assertDontSee($extra['health'])
            ->assertDontSee($extra['denomination'])->assertSessionMissing('_old_input');
        $this->post($public, $this->fields() + $extra + ['health_consent' => '1', 'denomination_consent' => '0'])
            ->assertUnprocessable()->assertSee('marque a autorização de denominação')->assertDontSee($extra['denomination']);
        $this->assertSame(0, $list->entries()->count());
    }

    public function test_the_public_form_requires_consent_and_current_notice_without_flashing_personal_data(): void
    {
        $list = $this->openList();
        $public = route('waitlist.public.show', ['token' => $list->public_token]);
        $invalid = array_replace($this->fields(), ['consent' => null, 'birth_date' => '2027-02-01', 'guardian_phone' => '((000))']);
        $this->post($public, $invalid)->assertUnprocessable()->assertSee('Informe uma data de nascimento válida.')
            ->assertSee('Informe um telefone com DDD.')->assertSee('Confirme que é responsável legal')
            ->assertSessionMissing('_old_input')->assertHeaderContains('Cache-Control', 'no-store');
        $this->post($public, array_replace($this->fields(), ['notice_text_version' => 1]))
            ->assertUnprocessable()->assertSee('O aviso de privacidade mudou.');
        $list->update(['notice_version' => 2]);
        $this->post($public, $this->fields())->assertUnprocessable()->assertSee('O aviso de privacidade mudou.');
        $this->assertSame(0, $list->entries()->count());
    }

    public function test_a_draft_can_be_prepared_and_previewed_before_the_administrator_opens_it(): void
    {
        $this->enter('global_admin');
        $scope = ['unit' => $this->unit->id, 'region' => $this->unit->region_id];
        $index = route('waitlist.index', $scope);
        $save = route('waitlist.settings.update', $scope);
        $this->get(route('structure.units.show', $scope))->assertOk()->assertSee($index);
        $this->get(route('waitlist.preview', $scope))->assertOk()->assertSee('Prévia interna')->assertSee('Instituição a confirmar');
        $this->patch($save, ['operation' => 'save', 'privacy_email' => 'privacidade@example.test', 'retention_days' => 90])
            ->assertRedirect($index)->assertSessionHasNoErrors();
        $list = UnitWaitlist::where('local_unit_id', $this->unit->id)->sole();
        $public = route('waitlist.public.show', ['token' => $list->public_token]);
        $this->get($index)->assertOk()->assertSee('Link reservado')->assertSee($public)->assertDontSee('Copiar link');
        $this->get($public)->assertNotFound();

        $settings = ['operation' => 'open', 'retention_days' => 90, 'privacy_email' => 'privacidade@example.test'];
        $this->patch($save, $settings)->assertSessionHasErrors(['controller_name', 'authorized']);
        $this->patch($save, $settings + ['controller_name' => 'Instituição de Ensaio', 'authorized' => '1'])
            ->assertRedirect($index)->assertSessionHasNoErrors();
        $this->get($public)->assertOk()->assertSee('Instituição de Ensaio');
        $this->get($index)->assertOk()->assertSee('Copiar link')->assertSee($public);
        $this->post(route('waitlist.pause', $scope))->assertRedirect($index);
        $this->post($public, $this->fields())->assertNotFound();
        $this->assertSame(0, $list->entries()->count());
        $this->assertSame($list->public_token, $list->fresh()->public_token);
    }

    public function test_only_the_units_secretary_can_read_or_remove_waitlist_entries(): void
    {
        $list = $this->openList();
        $public = route('waitlist.public.show', ['token' => $list->public_token]);
        $this->post($public, $this->fields())->assertStatus(303);
        $entry = $list->entries()->sole();
        $scope = ['unit' => $this->unit->id, 'region' => $this->unit->region_id];
        $index = route('waitlist.index', $scope);
        $queue = route('waitlist.queue', $scope);
        $remove = route('waitlist.entries.remove', ['entry' => $entry->id] + $scope);
        $show = route('waitlist.entries.show', ['entry' => $entry->id] + $scope);
        $this->getJson($index)->assertUnauthorized();
        $this->getJson($queue)->assertUnauthorized();

        $this->enter('global_admin');
        $this->get($index)->assertOk()->assertSee($queue)->assertDontSee('Criança de Ensaio');
        $this->get($queue)->assertOk()->assertSee('Total na fila')->assertDontSee('Criança de Ensaio');
        $this->get($show)->assertForbidden();
        $this->delete($remove)->assertForbidden();
        $this->enter('local_director', $this->unit);
        $this->get($index)->assertOk()->assertSee('Configurar divulgação')->assertDontSee('Criança de Ensaio');
        $this->get($show)->assertForbidden();
        $this->enter('secretary', $this->otherUnit);
        $this->get($index)->assertNotFound();
        $this->get($queue)->assertNotFound();
        $this->get($show)->assertNotFound();
        $this->enter('secretary', $this->unit);
        $this->get($index)->assertRedirect($queue);
        $this->get($queue)->assertOk()->assertSee('Criança de Ensaio')->assertSee('Responsável de Ensaio')->assertDontSee('Copiar link');
        $details = $entry->details;
        unset($details['guardian_additional_phone'], $details['address'], $details['child_sex']);
        $details['notice']['text_version'] = 1;
        $entry->update(['details' => $details]);
        $this->get($show)->assertOk()->assertSee('Criança de Ensaio')->assertSee('Não informado');
        $entry->update(['details' => array_replace($details, ['child_sex' => 'other'])]);
        $this->get($show)->assertOk()->assertSee('Outro');
        $this->get(route('waitlist.settings.edit', $scope))->assertForbidden();

        $this->delete($remove)->assertRedirect($queue);
        $this->assertDatabaseMissing('unit_waitlist_entries', ['id' => $entry->id]);
        $this->post($public, $this->fields())->assertStatus(303);
        $this->travel(91)->days();
        $this->assertSame(0, $list->entries()->unexpired()->count());
        $this->artisan('model:prune', ['--model' => [UnitWaitlistEntry::class]])->assertSuccessful();
        $this->assertSame(0, $list->entries()->count());
    }

    public function test_the_secretary_can_filter_and_register_contact_without_changing_the_queue_order(): void
    {
        $list = $this->openList();
        $public = route('waitlist.public.show', ['token' => $list->public_token]);
        $this->post($public, $this->fields())->assertStatus(303);
        $this->travel(1)->seconds();
        $this->post($public, array_replace($this->fields(), ['child_name' => 'Outra inscrição de Ensaio']))->assertStatus(303);
        $second = $list->entries()->latest('created_at')->firstOrFail();
        $scope = ['unit' => $this->unit->id, 'region' => $this->unit->region_id];
        $queue = route('waitlist.queue', $scope);
        $contactedScope = $scope + ['situacao' => 'contato'];
        $filtered = route('waitlist.queue', $contactedScope);
        $contact = route('waitlist.entries.contact', ['entry' => $second->id] + $contactedScope);

        $this->enter('local_director', $this->unit);
        $this->get($queue)->assertOk()->assertDontSee('Outra inscrição de Ensaio')->assertDontSee('Registrar contato');
        $this->patch($contact, ['contacted' => '1'])->assertForbidden();
        $this->enter('secretary', $this->otherUnit);
        $this->patch($contact, ['contacted' => '1'])->assertNotFound();

        $this->enter('secretary', $this->unit);
        $this->get($queue)->assertOk()->assertSeeInOrder(['Criança de Ensaio', 'Posição 1', 'Outra inscrição de Ensaio', 'Posição 2']);
        $this->patch($contact, ['contacted' => '1'])->assertRedirect($filtered);
        $this->get($filtered)->assertOk()->assertSee('Outra inscrição de Ensaio')->assertSee('Posição 2')
            ->assertSee('Marcar como pendente')->assertDontSee('Criança de Ensaio');
        $this->get(route('waitlist.queue', $scope + ['situacao' => 'aguardando']))->assertOk()
            ->assertSee('Criança de Ensaio')->assertDontSee('Outra inscrição de Ensaio');
        $this->get(route('waitlist.entries.show', ['entry' => $second->id] + $contactedScope))->assertOk()->assertSee($filtered);

        $recorded = $second->fresh();
        $this->assertTrue($recorded->contacted_at->equalTo(now()));
        $this->assertTrue($recorded->created_at->equalTo($second->created_at));
        $this->assertTrue($recorded->expires_at->equalTo($second->expires_at));
        $this->travel(5)->minutes();
        $this->patch($contact, ['contacted' => '1'])->assertRedirect($filtered);
        $this->assertTrue($second->fresh()->contacted_at->equalTo($recorded->contacted_at));
        $this->assertSame(1, DB::table('audit_events')->where('action', AuditAction::WaitlistEntryContactUpdated->value)
            ->where('resource_id', $second->id)->where('result', 'succeeded')->count());

        $this->patch($contact, ['contacted' => '0'])->assertRedirect($filtered);
        $this->assertNull($second->fresh()->contacted_at);
        $this->get($queue)->assertOk()->assertSeeInOrder(['Criança de Ensaio', 'Posição 1', 'Outra inscrição de Ensaio', 'Posição 2']);
    }

    public function test_the_secretary_can_view_sensitive_details_and_honor_only_one_revocation(): void
    {
        $list = $this->openList();
        $public = route('waitlist.public.show', ['token' => $list->public_token]);
        $this->post($public, $this->fields() + [
            'health' => 'Cuidado de Ensaio', 'health_consent' => '1', 'denomination' => 'Denominação de Ensaio', 'denomination_consent' => '1',
        ])->assertStatus(303);
        $entry = $list->entries()->sole();
        $scope = ['unit' => $this->unit->id, 'region' => $this->unit->region_id];
        $entryScope = ['entry' => $entry->id] + $scope;
        $show = route('waitlist.entries.show', $entryScope);
        $withdraw = route('waitlist.entries.consent.withdraw', ['purpose' => 'saude'] + $entryScope);
        $this->enter('local_director', $this->unit);
        $this->delete($withdraw)->assertForbidden();
        $this->enter('secretary', $this->unit);
        $this->get(route('waitlist.queue', $scope))->assertOk()->assertSee($show)->assertDontSee('Cuidado de Ensaio')->assertDontSee('Denominação de Ensaio');
        $this->get($show)->assertOk()->assertSee('Cuidado de Ensaio')->assertSee('Denominação de Ensaio');
        $this->assertDatabaseHas('audit_events', ['action' => AuditAction::WaitlistEntryViewed->value, 'resource_id' => $entry->id]);
        $this->delete($withdraw)->assertRedirect($show);
        $this->assertDatabaseHas('audit_events', ['action' => AuditAction::WaitlistConsentWithdrawn->value, 'resource_id' => $entry->id]);

        $updated = $entry->fresh();
        $this->assertArrayNotHasKey('health', $updated->details);
        $this->assertSame($entry->details['denomination'], $updated->details['denomination']);
        $this->assertTrue($entry->created_at->equalTo($updated->created_at));
        $this->assertTrue($entry->expires_at->equalTo($updated->expires_at));
        $this->get($show)->assertOk()->assertDontSee('Cuidado de Ensaio')->assertSee('Denominação de Ensaio');
        $this->travel(91)->days();
        $this->get($show)->assertNotFound();
    }

    public function test_only_the_units_secretary_can_print_the_filled_enrollment_sheet(): void
    {
        $list = $this->openList();
        $public = route('waitlist.public.show', ['token' => $list->public_token]);
        $this->post($public, $this->fields() + [
            'health' => 'Informação de saúde de ensaio', 'health_consent' => '1',
            'denomination' => 'Denominação de ensaio', 'denomination_consent' => '1',
            'address' => 'Endereço de ensaio',
        ])->assertStatus(303);
        $entry = $list->entries()->sole();
        $scope = ['unit' => $this->unit->id, 'region' => $this->unit->region_id, 'entry' => $entry->id];
        $sheet = route('waitlist.entries.sheet', $scope);
        $classroom = Classroom::where('local_unit_id', $this->unit->id)->firstOrFail();

        $this->get($sheet)->assertRedirect(route('accounts.login'));
        $this->enter('local_director', $this->unit);
        $this->get($sheet)->assertForbidden();
        $this->enter('secretary', $this->otherUnit);
        $this->get($sheet)->assertNotFound();

        $this->enter('secretary', $this->unit);
        $prepare = route('waitlist.entries.enroll.form', $scope);
        $this->get($sheet)->assertRedirect($prepare);
        $this->get($prepare)->assertOk()->assertSeeText('Salvar e abrir ficha para impressão');
        $this->post(route('waitlist.entries.prepare', $scope), ['classroom_id' => $classroom->id, 'next' => 'sheet'])
            ->assertRedirect($sheet);
        $this->get($sheet)->assertOk()->assertHeaderContains('Cache-Control', 'no-store')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertSee('data-print-document', false)
            ->assertSeeText('Ficha de matrícula')->assertSeeText('Pedido de matrícula e ciência do aviso')
            ->assertSeeText('Criança de Ensaio')->assertSeeText('10/04/2018')->assertSeeText('Responsável de Ensaio')
            ->assertSeeText('+5531999990000')->assertSeeText($classroom->name)->assertSeeText($classroom->offering->module->name)
            ->assertSeeText('Instituição de Ensaio')->assertSeeText('privacidade@example.test')
            ->assertSeeText('Autorização de imagem e voz')->assertSeeText('Autorização opcional')->assertSeeText('Modelo 2')
            ->assertSeeText('aulas, cultos, confraternizações, retiros e visitas')->assertSeeText('Qual foto, vídeo ou áudio foi mostrado à família')
            ->assertSeeText('Autorizo')->assertSeeText('Recuso')->assertSeeText('Uso autorizado de')
            ->assertSeeText('Posso retirar a autorização a qualquer momento')
            ->assertDontSeeText('Informação de saúde de ensaio')->assertDontSeeText('Denominação de ensaio')
            ->assertDontSeeText('Endereço de ensaio');

        $this->get(route('waitlist.entries.signature.form', $scope))->assertOk()->assertSee($sheet);
        $this->assertDatabaseHas('audit_events', ['action' => AuditAction::WaitlistEnrollmentSheetViewed->value,
            'resource_id' => $entry->id, 'classroom_id' => $classroom->id, 'result' => 'succeeded']);
        $this->assertNull($entry->fresh()->enrollment);
        $this->assertDatabaseCount('enrollment_signed_documents', 0);

        $entry->update(['prepared_classroom_id' => Classroom::where('local_unit_id', $this->otherUnit->id)->firstOrFail()->id]);
        $this->get($sheet)->assertNotFound();
    }

    public function test_preparation_only_becomes_an_enrollment_after_receiving_the_signed_document(): void
    {
        Storage::fake('library');
        $list = $this->openList();
        $public = route('waitlist.public.show', ['token' => $list->public_token]);
        $this->post($public, $this->fields() + ['health' => 'Cuidado de Ensaio', 'health_consent' => '1'])->assertStatus(303);
        $entry = $list->entries()->sole();
        $scope = ['unit' => $this->unit->id, 'region' => $this->unit->region_id];
        $entryScope = ['entry' => $entry->id] + $scope;
        $classroom = Classroom::where('local_unit_id', $this->unit->id)->firstOrFail();
        $prepare = route('waitlist.entries.prepare', $entryScope);
        $signature = route('waitlist.entries.enroll', $entryScope);
        $signatureForm = route('waitlist.entries.signature.form', $entryScope);
        $show = route('waitlist.entries.show', $entryScope);

        $this->enter('secretary', $this->unit);
        $accounts = User::count();
        $this->get($show)->assertOk()->assertSee('Preparar matrícula');
        $this->get(route('waitlist.entries.enroll.form', $entryScope))->assertOk()->assertSeeText($classroom->name);
        $this->post($prepare, ['classroom_id' => $classroom->id])->assertRedirect($signatureForm);
        $this->get($signatureForm)->assertOk()->assertSee('Digitalização assinada')->assertDontSee('Cuidado de Ensaio');
        $this->get(route('waitlist.queue', $scope + ['situacao' => 'assinatura']))->assertOk()->assertSee('Registrar assinatura');
        $version = $entry->fresh()->preparation_version;
        $this->post($signature, ['preparation_version' => $version, 'confirmed' => '1'])->assertSessionHasErrors('file');
        $this->post($signature, ['preparation_version' => $version, 'file' => $this->signedPaper()])->assertSessionHasErrors('confirmed');
        $this->post($signature, ['preparation_version' => $version, 'confirmed' => '1',
            'file' => UploadedFile::fake()->createWithContent('ensaio.pdf', 'Arquivo de ensaio sem formato PDF')])->assertSessionHasErrors('file');
        $this->assertDatabaseCount('enrollments', 0);
        $this->assertDatabaseCount('people', 0);
        $this->assertDatabaseCount('enrollment_signed_documents', 0);
        $this->assertSame([], Storage::disk('library')->allFiles());

        $this->post($signature, ['preparation_version' => $version, 'confirmed' => '1', 'file' => $this->signedPaper()])->assertRedirect($show);
        $enrollment = $entry->fresh()->enrollment;
        $document = $enrollment->signedDocument;
        $profile = StudentProfile::where('person_id', $enrollment->dependent_person_id)->sole();
        $this->assertFalse($enrollment->enrollment_demo);
        $this->assertSame($classroom->id, $enrollment->classroom_id);
        $this->assertSame('2018-04-10', $profile->birth_date);
        $this->assertSame('+5531999990000', $profile->contacts()->sole()->phone);
        $this->assertFalse(GuardianLink::forFamilyContext()->whereKey($enrollment->intake_guardian_link_id)->exists());
        $this->assertSame($accounts, User::count());
        $this->assertStringNotContainsString('%PDF', Storage::disk('library')->get($document->path));
        $this->assertDatabaseHas('audit_events', ['action' => AuditAction::WaitlistEntryEnrolled->value,
            'resource_id' => $entry->id, 'classroom_id' => $classroom->id, 'result' => 'succeeded']);

        $this->get($show)->assertOk()->assertSee('Assinatura registrada')->assertSeeText($classroom->name);
        $this->get(route('waitlist.queue', $scope))->assertOk()->assertDontSeeText('Criança de Ensaio');
        $this->get(route('waitlist.queue', $scope + ['situacao' => 'matriculadas']))->assertOk()->assertSeeText('Criança de Ensaio');
        $this->get(route('profiles.students.show', ['person' => $enrollment->dependent_person_id, 'region' => $this->unit->region_id]))
            ->assertOk()->assertSeeText($classroom->name)->assertSeeText('+5531999990000')->assertDontSeeText('Cuidado de Ensaio');
        $this->get(route('enrollment.staff.memberships'))->assertOk()->assertSee('Baixar documento assinado');

        $context = app(AccessControl::class)->current(auth()->user());
        $link = app(LibraryDownloads::class)->url('enrollment.staff.signed-document', ['enrollment' => $enrollment->id], auth()->user(), $context);
        $download = $this->get($link)->assertOk()->assertDownload('matricula-assinada.pdf')->assertHeaderContains('Cache-Control', 'no-store');
        $this->assertStringStartsWith('%PDF-1.4', $download->streamedContent());
        $this->get(route('enrollment.staff.signed-document', ['enrollment' => $enrollment->id]))->assertForbidden();
        $this->post($signature, ['preparation_version' => $version, 'confirmed' => '1', 'file' => $this->signedPaper()])->assertRedirect($show);
        $this->assertDatabaseCount('enrollments', 1);
        $this->assertDatabaseCount('enrollment_signed_documents', 1);
        $this->assertCount(1, Storage::disk('library')->allFiles());

        $this->enter('secretary', $this->otherUnit);
        $this->get($link)->assertForbidden();
        $this->travel(91)->days();
        $this->artisan('model:prune', ['--model' => [UnitWaitlistEntry::class]])->assertSuccessful();
        $this->assertModelMissing($entry);
        $this->assertModelExists($enrollment);
        $this->assertModelExists($document);
    }

    public function test_a_preparation_is_scoped_to_the_secretarys_unit_and_signature_uses_the_current_selection(): void
    {
        Storage::fake('library');
        $list = $this->openList();
        $this->post(route('waitlist.public.show', ['token' => $list->public_token]), $this->fields())->assertStatus(303);
        $entry = $list->entries()->sole();
        [$classroom, $otherClassroom] = Classroom::where('local_unit_id', $this->unit->id)->orderBy('id')->take(2)->get();
        $foreign = Classroom::where('local_unit_id', $this->otherUnit->id)->firstOrFail();
        $scope = ['entry' => $entry->id, 'unit' => $this->unit->id];
        $prepare = route('waitlist.entries.prepare', $scope);
        $sign = route('waitlist.entries.enroll', $scope);

        $this->enter('local_director', $this->unit);
        $this->post($prepare, ['classroom_id' => $classroom->id])->assertForbidden();
        $this->enter('secretary', $this->otherUnit);
        $this->post($prepare, ['classroom_id' => $classroom->id])->assertNotFound();
        $this->enter('secretary', $this->unit);
        $this->post($prepare, ['classroom_id' => $foreign->id])->assertNotFound();
        $this->post($prepare, ['classroom_id' => $classroom->id])->assertRedirect();
        $version = $entry->fresh()->preparation_version;
        $this->post($prepare, ['classroom_id' => $otherClassroom->id])->assertRedirect();
        $this->post($sign, ['preparation_version' => $version, 'confirmed' => '1', 'file' => $this->signedPaper()])
            ->assertSessionHasErrors('preparation_version');
        $this->assertDatabaseCount('enrollments', 0);
        $this->assertSame([], Storage::disk('library')->allFiles());

        $this->post($sign, ['preparation_version' => $entry->fresh()->preparation_version, 'confirmed' => '1',
            'file' => $this->signedPaper(), 'classroom_id' => $foreign->id])->assertRedirect();
        $this->assertSame($otherClassroom->id, $entry->fresh()->enrollment->classroom_id);
    }

    public function test_signing_rechecks_capacity_for_a_prepared_classroom(): void
    {
        Storage::fake('library');
        $list = $this->openList();
        $public = route('waitlist.public.show', ['token' => $list->public_token]);
        $this->post($public, $this->fields())->assertStatus(303);
        $this->post($public, array_replace($this->fields(), ['child_name' => 'Outra criança de Ensaio']))->assertStatus(303);
        [$first, $second] = $list->entries()->orderBy('id')->get();
        $classroom = Classroom::where('local_unit_id', $this->unit->id)->firstOrFail();
        $classroom->offering->update(['capacity' => 1]);
        $this->enter('secretary', $this->unit);

        foreach ([$first, $second] as $entry) {
            $scope = ['entry' => $entry->id, 'unit' => $this->unit->id];
            $this->post(route('waitlist.entries.prepare', $scope), ['classroom_id' => $classroom->id])->assertRedirect();
        }
        $signature = ['confirmed' => '1', 'preparation_version' => 1];
        $this->post(route('waitlist.entries.enroll', ['entry' => $first->id, 'unit' => $this->unit->id]),
            $signature + ['file' => $this->signedPaper()])->assertRedirect();
        $this->post(route('waitlist.entries.enroll', ['entry' => $second->id, 'unit' => $this->unit->id]),
            $signature + ['file' => $this->signedPaper()])->assertSessionHasErrors('classroom_id');
        $this->assertNull($second->fresh()->enrollment);
        $this->assertSame($classroom->id, $second->fresh()->prepared_classroom_id);
        $this->assertDatabaseCount('enrollments', 1);
        $this->assertDatabaseCount('people', 2);
        $this->assertSame(1, EnrollmentSignedDocument::count());
        $this->assertCount(1, Storage::disk('library')->allFiles());
    }

    public function test_a_second_request_can_reuse_the_matching_student_for_another_module(): void
    {
        Storage::fake('library');
        $list = $this->openList();
        $public = route('waitlist.public.show', ['token' => $list->public_token]);
        $this->post($public, $this->fields())->assertStatus(303);
        $this->post($public, array_replace($this->fields(), ['guardian_phone' => '(31) 98888-0000']))->assertStatus(303);
        [$first, $second] = $list->entries()->orderBy('id')->get();
        $classroom = Classroom::where('local_unit_id', $this->unit->id)->firstOrFail();
        $module = $classroom->edition->modules()->create([
            'region_id' => $this->unit->region_id, 'code' => 'MOD-02', 'name' => 'Segundo módulo fictício', 'position' => 2, 'lesson_count' => 12,
        ]);
        $offering = $classroom->offering->replicate()->fill(['code' => 'SEGUNDA-OFERTA', 'curriculum_module_id' => $module->id]);
        $offering->save();
        $destination = $classroom->replicate()->fill(['module_offering_id' => $offering->id]);
        $destination->save();

        $this->enter('secretary', $this->unit);
        $firstScope = ['unit' => $this->unit->id, 'entry' => $first->id];
        $secondScope = ['unit' => $this->unit->id, 'entry' => $second->id];
        $signature = ['confirmed' => '1', 'preparation_version' => 1];
        $this->post(route('waitlist.entries.prepare', $firstScope), ['classroom_id' => $classroom->id])->assertRedirect();
        $this->post(route('waitlist.entries.enroll', $firstScope), $signature + ['file' => $this->signedPaper()])->assertRedirect();
        $studentId = $first->fresh()->enrollment->dependent_person_id;

        $this->post(route('waitlist.entries.prepare', $secondScope), ['classroom_id' => $destination->id])->assertSessionHasErrors('person_id');
        $this->post(route('waitlist.entries.prepare', $secondScope), ['classroom_id' => $destination->id, 'person_id' => $studentId])->assertRedirect();
        $this->post(route('waitlist.entries.enroll', $secondScope), $signature + ['file' => $this->signedPaper()])->assertRedirect();
        $this->assertSame($studentId, $second->fresh()->enrollment->dependent_person_id);
        $this->assertDatabaseCount('student_profiles', 1);
        $this->assertDatabaseCount('enrollments', 2);
    }

    public function test_homologation_only_opens_the_public_route_at_its_https_origin(): void
    {
        $list = $this->openList();
        $this->app->instance('env', 'homologation');
        config(['app.url' => 'https://ibuc.example', 'structure.homologation_origin' => 'https://ibuc.example', 'app.debug' => false]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.10']);
        $tail = '/lista-de-espera/'.$list->public_token;
        $this->get('https://ibuc.example'.$tail)->assertOk()->assertSee('Lista de espera');
        $this->get('http://ibuc.example'.$tail)->assertNotFound();
        $this->get('https://other.example'.$tail)->assertNotFound();
        $this->get('https://ibuc.example/estrutura/nucleos/'.$this->unit->id.'/lista-de-espera')->assertNotFound();
    }

    private function signedPaper(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('matricula-ficticia.pdf', "%PDF-1.4\n%%EOF\n");
    }

    private function openList(): UnitWaitlist
    {
        return UnitWaitlist::create([
            'local_unit_id' => $this->unit->id, 'public_token' => bin2hex(random_bytes(16)), 'controller_name' => 'Instituição de Ensaio',
            'privacy_email' => 'privacidade@example.test', 'retention_days' => 90, 'is_open' => true,
        ]);
    }

    private function fields(): array
    {
        return [
            'guardian_name' => 'Responsável de Ensaio', 'guardian_relationship' => 'father', 'guardian_phone' => '(31) 99999-0000',
            'guardian_email' => 'familia@example.test', 'child_name' => 'Criança de Ensaio', 'birth_date' => '2018-04-10',
            'consent' => '1', 'notice_version' => '1', 'notice_text_version' => (string) UnitWaitlists::NOTICE_TEXT_VERSION,
        ];
    }

    private function enter(string $role, ?LocalUnit $unit = null): void
    {
        $user = User::factory()->create(['is_active' => true, 'mfa_confirmed_at' => now()])->fresh();
        $operator = User::factory()->create(['is_active' => true]);
        $assignment = AccessAssignment::create([
            'user_id' => $user->id, 'role' => $role, 'scope' => $unit ? 'unit' : 'global',
            'region_id' => $unit?->region_id, 'local_unit_id' => $unit?->id, 'requested_by' => $operator->id,
            'approved_by' => $operator->id, 'starts_at' => now()->subDay(), 'approved_at' => now()->subDay(),
            'decision_reference' => 'DEMO-ESPERA', 'reason' => 'Atribuição de ensaio.', 'status' => 'active',
        ]);
        $this->actingAs($user)->withSession([
            AccountSession::KEY => ['user_id' => $user->id, 'version' => $user->auth_version, 'mfa' => true, 'password_at' => now()->timestamp],
            AccessControl::SESSION_KEY => (new AccessContext($user->id, 'assignment', $assignment->id))->toArray(),
        ]);
    }
}
