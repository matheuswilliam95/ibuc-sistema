<?php

namespace Tests\Feature;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Announcements\PhoneOutcome;
use App\Audit\AuditAction;
use App\Models\AccessAssignment;
use App\Models\AcknowledgementObligation;
use App\Models\AcknowledgementPhoneCall;
use App\Models\AcknowledgementReceipt;
use App\Models\Announcement;
use App\Models\GuardianLink;
use App\Models\User;
use Database\Seeders\AccessDemoSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\PostgresTestCase;

class AcknowledgementTest extends PostgresTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-09T09:00:00-03:00'));
        config(['structure.demo_enabled' => true, 'accounts.demo_enabled' => true]);
        $this->seed(AccessDemoSeeder::class);
        GuardianLink::whereRelation('guardian', 'reference', 'like', 'DEMO-T07-%')->update(['can_confirm' => true]);
    }

    private function assignment(string $code): AccessAssignment
    {
        return AccessAssignment::whereRelation('user', 'demo_code', $code)->sole();
    }

    private function staff(string $code): AccessAssignment
    {
        $assignment = $this->assignment($code);
        $this->activate($assignment->user, 'assignment', $assignment->id);

        return $assignment;
    }

    private function family(string $child, string $guardian = 'bruno'): GuardianLink
    {
        $actor = User::where('demo_code', $guardian)->sole();
        $link = GuardianLink::where('guardian_person_id', $actor->person_id)
            ->whereRelation('dependent', 'reference', 'DEMO-T07-'.$child)->sole();
        $this->activate($actor, 'family', $link->id);

        return $link;
    }

    private function activate(User $actor, string $kind, int $id): void
    {
        $this->actingAs($actor)->withSession([AccessControl::SESSION_KEY => (new AccessContext($actor->id, $kind, $id))->toArray()]);
    }

    private function fields(array $overrides = []): array
    {
        return $overrides + ['title' => 'Mudança no encontro fictício', 'body' => 'A atividade mudou de horário.',
            'priority' => 'critical', 'audience' => 'families', 'targets' => ['region:'.$this->assignment('renata')->region_id],
            'requires_acknowledgement' => '1'];
    }

    private function preview(array $fields = [], ?Announcement $revision = null): TestResponse
    {
        $url = $revision ? route('announcements.revise.review', ['announcement' => $revision->public_id, 'version' => 1]) : route('announcements.review');
        $response = $this->post($url, $this->fields($fields))->assertRedirect()->assertSessionHasNoErrors();

        return $this->get($response->headers->get('Location'))->assertOk();
    }

    private function publish(TestResponse $preview): TestResponse
    {
        return $this->post(route('announcements.publish', $preview->viewData('draft')), ['reviewed_audience' => $preview->viewData('fingerprint')]);
    }

    private function send(array $fields = []): Announcement
    {
        $this->staff('renata');
        $preview = $this->preview($fields);
        $this->publish($preview)->assertRedirect();

        return Announcement::where('public_id', $preview->viewData('draft'))->sole();
    }

    private function child(Announcement $notice, string $child, int $number = 1): AcknowledgementObligation
    {
        return AcknowledgementObligation::whereHas('version', fn ($version) => $version
            ->where('announcement_id', $notice->id)->where('number', $number))
            ->whereRelation('dependent', 'reference', 'DEMO-T07-'.$child)->sole();
    }

    private function detail(Announcement $notice, int $version = 1): string
    {
        return route('announcements.show', ['announcement' => $notice->public_id, 'version' => $version]);
    }

    private function confirmUrl(Announcement $notice, AcknowledgementObligation $obligation): string
    {
        return route('announcements.acknowledgements.confirm', ['announcement' => $notice->public_id,
            'version' => $obligation->version->number, 'obligation' => $obligation->id]);
    }

    public function test_two_children_have_separate_obligations_and_opening_or_double_tap_does_not_duplicate_receipts(): void
    {
        $renata = $this->staff('renata');
        $preview = $this->preview(['targets' => ['region:'.$renata->region_id, 'classroom:'.$this->assignment('ana')->classroom_id]]);
        $preview->assertSee('2 destinatários')->assertSee('2 confirmações esperadas')->assertDontSee('Lucas Exemplo');
        $this->publish($preview)->assertRedirect();
        $this->publish($preview)->assertRedirect();
        $notice = Announcement::sole();
        $lia = $this->child($notice, 'lia');
        $lucas = $this->child($notice, 'lucas');
        $this->assertDatabaseCount('acknowledgement_obligations', 2);
        $this->assertDatabaseCount('acknowledgement_participants', 3);

        $this->family('lia');
        $this->get($this->detail($notice))->assertOk()->assertSee('Estou ciente')->assertSee('Ciência pendente')->assertDontSee('Lucas Exemplo');
        $this->assertDatabaseCount('acknowledgement_receipts', 0);
        $this->post($this->confirmUrl($notice, $lucas))->assertNotFound();
        $this->post($this->confirmUrl($notice, $lia))->assertRedirect($this->detail($notice));
        $receipt = $lia->receipts()->sole();
        $this->travel(2)->minutes();
        $this->post($this->confirmUrl($notice, $lia))->assertRedirect();
        $this->get($this->detail($notice))->assertOk()->assertSee('Ciência confirmada por você')->assertDontSee('Estou ciente');
        $this->assertTrue($receipt->confirmed_at->equalTo($receipt->fresh()->confirmed_at));
        $this->assertDatabaseHas('audit_events', ['action' => AuditAction::AcknowledgementConfirmed->value,
            'actor_id' => $receipt->actor_id, 'resource_id' => $receipt->id, 'result' => 'succeeded']);

        $this->family('lucas');
        $this->get($this->detail($notice))->assertOk()->assertSee('Ciência pendente')->assertSee('Estou ciente');
        $this->assertFalse($lucas->receipts()->exists());
        $this->assertDatabaseCount('acknowledgement_receipts', 1);
    }

    public function test_two_authorized_guardians_can_confirm_one_obligation_with_separate_authors(): void
    {
        $notice = $this->send();
        $lucas = $this->child($notice, 'lucas');
        $this->family('lucas');
        $this->post($this->confirmUrl($notice, $lucas))->assertRedirect();
        $this->family('lucas', 'ana');
        $this->get($this->detail($notice))->assertOk()->assertSee('Ciência confirmada por outro responsável')->assertSee('Estou ciente');
        $this->post($this->confirmUrl($notice, $lucas))->assertRedirect();
        $this->assertSame(2, $lucas->receipts()->distinct()->count('actor_id'));
        $this->assertSame(1, $notice->currentVersion->obligations()->whereHas('receipts')->count());
    }

    public function test_family_read_permission_and_active_confirm_permission_are_required(): void
    {
        $notice = $this->send();
        $lia = $this->child($notice, 'lia');
        $link = $this->family('lia');
        $link->update(['can_confirm' => false]);
        $this->get($this->detail($notice))->assertOk()->assertSee('Um responsável habilitado')->assertDontSee('Estou ciente');
        $this->post($this->confirmUrl($notice, $lia))->assertForbidden();
        $link->update(['can_view' => false, 'can_confirm' => true]);
        $this->post($this->confirmUrl($notice, $lia))->assertForbidden();
        $link->update(['can_view' => true, 'ends_at' => now()]);
        $this->post($this->confirmUrl($notice, $lia))->assertForbidden();
        $this->assertDatabaseCount('acknowledgement_receipts', 0);
    }

    public function test_staff_confirms_a_personal_obligation_in_the_professional_context_only(): void
    {
        $notice = $this->send(['audience' => 'community']);
        $ana = $this->assignment('ana');
        $staff = $notice->currentVersion->obligations()->where('staff_user_id', $ana->user_id)->sole();
        $lucas = $this->child($notice, 'lucas');
        $this->assertSame(1, $notice->currentVersion->deliveries()->where('user_id', $ana->user_id)->count());
        $this->family('lucas', 'ana');
        $this->post($this->confirmUrl($notice, $staff))->assertNotFound();
        $this->staff('ana');
        $this->post($this->confirmUrl($notice, $lucas))->assertNotFound();
        $this->post($this->confirmUrl($notice, $staff))->assertRedirect();
        $this->assertSame($ana->user_id, $staff->receipts()->sole()->actor_id);
        $this->assertFalse($lucas->receipts()->exists());
    }

    public function test_material_revision_preserves_receipts_and_reopens_only_the_current_version(): void
    {
        $notice = $this->send();
        $lia = $this->child($notice, 'lia');
        $this->family('lia');
        $this->post($this->confirmUrl($notice, $lia))->assertRedirect();
        $first = $lia->receipts()->sole()->id;

        $this->staff('dora');
        $this->get(route('announcements.revise', $notice->public_id))->assertNotFound();
        $this->staff('renata');
        $callFields = ['contact' => $lia->participants()->sole()->id, 'outcome' => PhoneOutcome::GuidanceGiven->value,
            'request_key' => (string) Str::uuid()];
        $this->post(route('announcements.acknowledgements.phone.store', $lia->id), $callFields)->assertRedirect();
        $this->get(route('announcements.revise', $notice->public_id))->assertOk()->assertSee('A nova versão exigirá outra confirmação');
        $route = route('announcements.revise.review', ['announcement' => $notice->public_id, 'version' => 1]);
        $this->post($route, $this->fields())->assertSessionHasErrors('revision');
        $preview = $this->preview(['title' => 'Novo horário fictício', 'requires_acknowledgement' => '0'], $notice);
        $this->publish($preview)->assertRedirect();
        $this->publish($preview)->assertRedirect();
        $this->assertDatabaseCount('announcement_versions', 2);
        $this->assertDatabaseCount('acknowledgement_obligations', 4);
        $this->post($route, $this->fields(['title' => 'Uma edição atrasada']))->assertStatus(409);
        $current = $this->child($notice, 'lia', 2);
        $this->assertTrue($current->version->requires_acknowledgement);
        $this->assertFalse($current->receipts()->exists());
        $this->get(route('announcements.published.show', ['announcement' => $notice->public_id, 'version' => 1]))
            ->assertOk()->assertSee('1 de 2')->assertSee('Histórico de versões');
        $history = ['notice' => $notice->public_id, 'version' => 1, 'status' => 'all'];
        $this->get(route('announcements.acknowledgements.index', $history))->assertOk()->assertSee('Histórico da versão 1')->assertSee('Lia Exemplo');
        $this->get(route('announcements.acknowledgements.show', ['obligation' => $lia->id] + $history))
            ->assertOk()->assertSee('Confirmada no aplicativo por Bruno Exemplo')->assertDontSee('Enviar lembrete');
        $this->get(route('announcements.acknowledgements.phone', ['obligation' => $lia->id] + $history))
            ->assertOk()->assertSee('Orientação transmitida')->assertDontSee('Salvar retorno');
        $this->post(route('announcements.acknowledgements.phone.store', ['obligation' => $lia->id] + $history), $callFields)->assertNotFound();

        $this->family('lia');
        $this->get(route('announcements.index'))->assertOk()->assertSee('Novo horário fictício')->assertDontSee('Mudança no encontro fictício');
        $this->get($this->detail($notice))->assertOk()->assertSee('Versão anterior')->assertSee('Ciência confirmada por você')->assertDontSee('Estou ciente');
        $this->post($this->confirmUrl($notice, $lia))->assertStatus(409);
        $this->get($this->detail($notice, 2))->assertOk()->assertSee('Ciência pendente');
        $this->post($this->confirmUrl($notice, $current))->assertRedirect();
        $this->assertSame($first, $lia->receipts()->sole()->id);
        $this->assertDatabaseCount('acknowledgement_receipts', 2);
    }

    public function test_tracking_filters_by_scope_and_supports_a_targeted_idempotent_reminder(): void
    {
        $notice = $this->send();
        $lia = $this->child($notice, 'lia');
        $lucas = $this->child($notice, 'lucas');
        $teacher = $this->staff('ana');
        $scope = ['scope' => 'classroom:'.$teacher->classroom_id, 'status' => 'pending'];
        $this->get(route('announcements.acknowledgements.index', $scope))->assertOk()->assertSee('Lia Exemplo')->assertDontSee('Lucas Exemplo');
        $this->get(route('announcements.acknowledgements.index', ['scope' => 'region:'.$teacher->region_id]))->assertNotFound();
        $this->get(route('announcements.acknowledgements.show', $lucas->id))->assertNotFound();
        $url = route('announcements.acknowledgements.remind', ['obligation' => $lia->id] + $scope);
        $payload = ['request_key' => (string) Str::uuid()];
        $this->post($url, $payload)->assertRedirect();
        $this->post($url, $payload)->assertRedirect();
        $this->assertDatabaseCount('acknowledgement_reminders', 1);
        $this->assertDatabaseCount('acknowledgement_reminder_recipients', 1);

        $this->family('lucas');
        $this->get(route('announcements.notifications'))->assertOk()->assertDontSee('Lembrete de ciência');
        $this->family('lia');
        $this->get($this->detail($notice))->assertOk()->assertSee('Lembrete de ciência');
        $this->get(route('announcements.notifications'))->assertOk()->assertSee('Lembrete de ciência');
        $this->post($this->confirmUrl($notice, $lia))->assertRedirect();
        $this->get(route('announcements.notifications'))->assertOk()->assertDontSee('Lembrete de ciência');
        $this->staff('ana');
        $this->post($url, ['request_key' => (string) Str::uuid()])->assertStatus(409);
        $this->get(route('announcements.acknowledgements.index', $scope))->assertOk()->assertDontSee('Lia Exemplo');
        $this->get(route('announcements.acknowledgements.index', ['status' => 'confirmed']))->assertOk()->assertSee('Lia Exemplo');
    }

    public function test_phone_record_is_scoped_idempotent_and_keeps_digital_confirmation_pending(): void
    {
        $notice = $this->send();
        $lia = $this->child($notice, 'lia');
        $lucas = $this->child($notice, 'lucas');
        $teacher = $this->staff('ana');
        $url = route('announcements.acknowledgements.phone.store', $lia->id);
        $this->get(route('announcements.acknowledgements.phone', $lucas->id))->assertNotFound();
        $this->get(route('announcements.acknowledgements.phone', $lia->id))->assertOk()
            ->assertSee('Bruno Exemplo')->assertDontSee('bruno@example.invalid');
        $payload = ['contact' => $lucas->participants()->firstOrFail()->id, 'outcome' => PhoneOutcome::AwarenessDeclared->value,
            'request_key' => (string) Str::uuid()];
        $this->post($url, $payload)->assertNotFound();
        $payload['contact'] = $lia->participants()->sole()->id;
        $this->post($url, $payload)->assertRedirect();
        $this->post($url, $payload)->assertRedirect();
        $this->post($url, ['outcome' => PhoneOutcome::GuidanceGiven->value] + $payload)->assertStatus(409);
        $call = AcknowledgementPhoneCall::sole();
        $this->assertSame($teacher->user_id, $call->operator_id);
        $this->assertSame($lia->version_id, $call->participant->obligation->version_id);
        $this->assertSame(PhoneOutcome::AwarenessDeclared, $call->outcome);
        $this->assertDatabaseCount('acknowledgement_receipts', 0);
        $this->get(route('announcements.acknowledgements.phone', $lia->id))->assertOk()->assertSee('Histórico de retornos');
        $this->family('lia');
        $this->get($this->detail($notice))->assertOk()->assertSee('Ciência pendente')->assertDontSee('Histórico de retornos');
        $this->get(route('announcements.acknowledgements.phone', $lia->id))->assertForbidden();
    }

    public function test_optional_announcement_keeps_its_open_event_without_creating_obligations(): void
    {
        $notice = $this->send(['requires_acknowledgement' => '0']);
        $this->assertFalse($notice->currentVersion->requires_acknowledgement);
        $this->family('lia');
        $this->get($this->detail($notice))->assertOk()->assertDontSee('Estou ciente');
        $this->assertDatabaseCount('acknowledgement_obligations', 0);
        $this->assertFalse(AcknowledgementReceipt::query()->exists());
        $this->assertSame(1, $notice->currentVersion->deliveries()->whereNotNull('opened_at')->count());
    }
}
