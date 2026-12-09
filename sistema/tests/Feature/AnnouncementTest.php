<?php

namespace Tests\Feature;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Announcements\Outbox;
use App\Announcements\Publication;
use App\Audit\AuditAction;
use App\Models\AccessAssignment;
use App\Models\Announcement;
use App\Models\AnnouncementDelivery;
use App\Models\AnnouncementDispatch;
use App\Models\Classroom;
use App\Models\GuardianLink;
use App\Models\Person;
use App\Models\User;
use Database\Seeders\AccessDemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\PostgresTestCase;

class AnnouncementTest extends PostgresTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-09T09:00:00-03:00'));
        config(['structure.demo_enabled' => true, 'accounts.demo_enabled' => true]);
        $this->seed(AccessDemoSeeder::class);
    }

    private function assignment(string $code): AccessAssignment
    {
        return AccessAssignment::whereRelation('user', 'demo_code', $code)->sole();
    }

    private function enter(AccessAssignment $assignment): AccessContext
    {
        $context = new AccessContext($assignment->user_id, 'assignment', $assignment->id);
        $this->actingAs($assignment->user)->withSession([AccessControl::SESSION_KEY => $context->toArray()]);

        return $context;
    }

    private function family(string $code): AccessContext
    {
        $bruno = User::where('demo_code', 'bruno')->sole();
        $link = GuardianLink::where('guardian_person_id', $bruno->person_id)->whereRelation('dependent', 'reference', 'DEMO-T07-'.$code)->sole();
        $context = new AccessContext($bruno->id, 'family', $link->id);
        $this->actingAs($bruno)->withSession([AccessControl::SESSION_KEY => $context->toArray()]);

        return $context;
    }

    private function fields(array $overrides = []): array
    {
        return $overrides + ['title' => 'Encontro fictício', 'body' => 'A atividade desta semana vai começar mais cedo.',
            'priority' => 'important', 'audience' => 'community', 'targets' => ['classroom:'.$this->assignment('ana')->classroom_id]];
    }

    private function review(array $fields, array $filters = []): TestResponse
    {
        $response = $this->post(route('announcements.review', $filters), $fields)->assertSessionHasNoErrors()->assertRedirect();

        return $this->get($response->headers->get('Location'))->assertOk();
    }

    private function publishReviewed(TestResponse $preview): TestResponse
    {
        return $this->post(route('announcements.publish', $preview->viewData('draft')), ['reviewed_audience' => $preview->viewData('fingerprint')]);
    }

    private function send(array $fields): Announcement
    {
        $preview = $this->review($fields);
        $this->publishReviewed($preview)->assertRedirect(route('announcements.published.show', $preview->viewData('draft')));

        return Announcement::where('public_id', $preview->viewData('draft'))->sole();
    }

    private function detail(Announcement $notice, int $number = 1): string
    {
        return route('announcements.show', ['announcement' => $notice->public_id, 'version' => $number]);
    }

    private function countUrl(AccessContext $context): string
    {
        return route('announcements.count', ['context' => hash('sha256', $context->key())]);
    }

    public function test_preview_and_publication_keep_scope_version_and_one_delivery_per_account(): void
    {
        $publisher = $this->assignment('renata');
        $this->enter($publisher);
        $keys = ['region:'.$publisher->region_id, 'classroom:'.$this->assignment('ana')->classroom_id];
        $preview = $this->review($this->fields(['targets' => $keys, 'priority' => 'critical']));
        $preview->assertViewHas('total', 6)->assertSee('6 destinatários')->assertSee('Crítico')->assertDontSee('Bruno Exemplo');
        $this->assertDatabaseCount('announcements', 0);
        $this->publishReviewed($preview)->assertRedirect();
        $this->publishReviewed($preview)->assertRedirect();

        $notice = Announcement::sole();
        $version = $notice->currentVersion;
        $this->assertSame(1, $version->number);
        $this->assertSame($publisher->id, $notice->publisher_assignment_id);
        $this->assertEqualsCanonicalizing($keys, $version->targets()->pluck('scope_key')->all());
        $this->assertSame(6, $version->deliveries()->count());
        $this->assertSame(6, $version->deliveries()->whereNotNull('delivered_at')->count());
        $this->assertSame(1, $version->dispatch->attempts);
        $this->assertNotNull($version->dispatch->processed_at);
        $ana = $this->assignment('ana')->user_id;
        $this->assertCount(2, $version->deliveries()->where('user_id', $ana)->sole()->contexts);
        $this->assertDatabaseCount('announcement_versions', 1);
        $this->assertDatabaseHas('audit_events', ['action' => AuditAction::AnnouncementPublished->value, 'actor_id' => $publisher->user_id,
            'resource_id' => $version->id, 'region_id' => $publisher->region_id, 'result' => 'succeeded']);
        $this->get(route('announcements.published.show', $notice->public_id))->assertOk()->assertSee('Destinatários na publicação')->assertSee('Versão 1');
    }

    public function test_form_and_preview_are_separate_and_editing_keeps_fields_and_mural_filters(): void
    {
        $teacher = $this->assignment('ana');
        $this->enter($teacher);
        $filters = ['region' => $teacher->region_id, 'q' => 'Encontro', 'priority' => 'info', 'page' => 2];
        $this->get(route('announcements.index', $filters))->assertOk()->assertSee('Novo aviso')->assertDontSee('Ver prévia');
        $this->get(route('announcements.create', $filters))->assertOk()->assertSee('Ver prévia')->assertDontSee('Publicar aviso');
        $preview = $this->review($this->fields(), $filters);
        $this->assertEquals($filters, $preview->viewData('filters'));
        $this->get(route('announcements.create', ['edit' => $preview->viewData('draft')] + $filters))->assertOk()
            ->assertSee('Encontro fictício')->assertSee('>A atividade desta semana vai começar mais cedo.</textarea>', false);
    }

    public function test_scoped_publishers_cannot_target_another_classroom_unit_or_region(): void
    {
        $teacher = $this->assignment('ana');
        $this->enter($teacher);
        $outside = Classroom::where('region_id', '<>', $teacher->region_id)->where('name', $teacher->classroom->name)->sole();
        foreach (['classroom:'.$outside->id, 'unit:'.$teacher->local_unit_id, 'region:'.$teacher->region_id] as $target) {
            $this->post(route('announcements.review'), $this->fields(['targets' => [$target]]))->assertSessionHasErrors('targets');
        }
        $this->enter($this->assignment('dora'));
        $this->post(route('announcements.review'), $this->fields(['targets' => ['region:'.$teacher->region_id]]))->assertSessionHasErrors('targets');
        $this->enter($this->assignment('fabio'));
        $this->get(route('announcements.create'))->assertForbidden();
        $this->assertDatabaseCount('announcements', 0);
    }

    public function test_another_account_cannot_use_a_draft_and_an_unreviewed_submission_stays_unpublished(): void
    {
        $teacher = $this->assignment('ana');
        $this->enter($teacher);
        $preview = $this->review($this->fields());
        $this->post(route('announcements.publish', $preview->viewData('draft')), ['reviewed_audience' => str_repeat('a', 64)])
            ->assertRedirect(route('announcements.preview', $preview->viewData('draft')));
        $this->enter($this->assignment('renata'));
        $this->get(route('announcements.preview', $preview->viewData('draft')))->assertNotFound();
        $this->publishReviewed($preview)->assertNotFound();
        $this->assertDatabaseCount('announcements', 0);
    }

    public function test_changes_to_the_recipients_require_a_new_preview_even_when_the_total_is_the_same(): void
    {
        $teacher = $this->assignment('ana');
        $this->enter($teacher);
        $preview = $this->review($this->fields(['audience' => 'staff']));
        $preview->assertSee('2 destinatários');
        $this->assignment('gabi')->user->forceFill(['is_active' => false])->save();
        $this->assignment('caio')->update(['ends_at' => now()->addDay()]);

        $this->publishReviewed($preview)->assertRedirect(route('announcements.preview', $preview->viewData('draft')));
        $this->assertDatabaseCount('announcements', 0);
        $updated = $this->get(route('announcements.preview', $preview->viewData('draft')))->assertOk()
            ->assertSee('Confira o público atualizado')->assertSee('2 destinatários');
        $this->assertNotSame($preview->viewData('fingerprint'), $updated->viewData('fingerprint'));
        $this->publishReviewed($updated)->assertRedirect();
        $this->assertDatabaseHas('announcement_deliveries', ['user_id' => $this->assignment('caio')->user_id]);
        $this->assertDatabaseMissing('announcement_deliveries', ['user_id' => $this->assignment('gabi')->user_id]);
    }

    public function test_family_message_uses_the_child_in_context_and_excludes_staff(): void
    {
        $teacher = $this->assignment('ana');
        $this->enter($teacher);
        $notice = $this->send($this->fields(['audience' => 'families']));
        $this->get($this->detail($notice))->assertNotFound();

        $lia = $this->family('lia');
        $this->getJson($this->countUrl($lia))->assertOk()->assertExactJson(['unread' => 1]);
        $this->get(route('announcements.notifications'))->assertOk()->assertSee('Encontro fictício')->assertDontSee('Novo aviso');
        $lucas = $this->family('lucas');
        $this->getJson($this->countUrl($lia))->assertForbidden();
        $this->getJson($this->countUrl($lucas))->assertOk()->assertExactJson(['unread' => 0]);
        $this->get(route('announcements.index'))->assertOk()->assertDontSee('Encontro fictício');
        $this->get($this->detail($notice))->assertNotFound();
    }

    public function test_priority_filter_and_opening_use_the_same_delivery_and_keep_first_open(): void
    {
        $publisher = $this->assignment('renata');
        $this->enter($publisher);
        $targets = ['region:'.$publisher->region_id];
        $this->send($this->fields(['targets' => $targets, 'priority' => 'info', 'title' => 'Orientação fictícia']));
        $critical = $this->send($this->fields(['targets' => $targets, 'priority' => 'critical', 'title' => 'Atenção fictícia']));
        $lia = $this->family('lia');

        $this->get(route('announcements.index', ['priority' => 'critical']))->assertOk()->assertSee('Atenção fictícia')->assertDontSee('Orientação fictícia');
        $this->getJson($this->countUrl($lia))->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertExactJson(['unread' => 2]);
        $this->get($this->detail($critical, 2))->assertNotFound();
        $this->get($this->detail($critical))->assertOk()->assertSee('mais cedo')->assertSee('Versão 1')->assertDontSee('Estou ciente');
        $receipt = $critical->currentVersion->deliveries()->where('user_id', $lia->userId)->sole();
        $this->assertNotNull($receipt->opened_at);
        $this->travel(10)->seconds();
        $this->get($this->detail($critical))->assertOk();
        $this->assertEquals($receipt->opened_at, $receipt->fresh()->opened_at);
        $lucas = $this->family('lucas');
        $this->getJson($this->countUrl($lucas))->assertExactJson(['unread' => 1]);
        $this->assertSame(1, DB::table('audit_events')->where('action', AuditAction::AnnouncementOpened->value)->where('result', 'succeeded')->count());
    }

    public function test_nominal_content_disappears_when_the_child_leaves_the_published_classroom(): void
    {
        $this->enter($this->assignment('ana'));
        $notice = $this->send($this->fields(['audience' => 'families']));
        $lia = $this->family('lia');
        $this->get($this->detail($notice))->assertOk();
        $person = Person::where('reference', 'DEMO-T07-lia')->sole();
        $person->classroomLinks()->update(['ends_at' => now()]);

        $this->getJson($this->countUrl($lia))->assertExactJson(['unread' => 0]);
        $this->get(route('announcements.index'))->assertOk()->assertDontSee('Encontro fictício');
        $this->get($this->detail($notice))->assertNotFound();
        $this->assertDatabaseHas('announcement_deliveries', ['user_id' => $lia->userId]);
    }

    public function test_professional_revocation_blocks_direct_link_and_bell_with_old_context(): void
    {
        $regional = $this->assignment('renata');
        $this->enter($regional);
        $notice = $this->send($this->fields(['audience' => 'staff']));
        $teacher = $this->assignment('ana');
        $this->enter($teacher);
        $this->get($this->detail($notice))->assertOk();

        $this->enter($this->assignment('dora'));
        $this->post(route('access.revoke', $teacher->id))->assertRedirect();
        $oldContext = $this->enter($teacher);
        $this->getJson($this->detail($notice))->assertForbidden();
        $this->enter($teacher);
        $this->getJson($this->countUrl($oldContext))->assertForbidden();
    }

    public function test_outbox_revalidates_saved_routes_and_never_adds_a_later_recipient(): void
    {
        $teacher = $this->assignment('ana');
        $context = $this->enter($teacher);
        $fields = $this->fields(['audience' => 'staff']);
        $publisher = app(Publication::class);
        $preview = $publisher->preview($teacher->user, $context, $fields);
        $notice = $publisher->publish($teacher->user, $context, (string) Str::uuid(), $fields, $preview['fingerprint']);
        $version = $notice->currentVersion;
        $this->getJson($this->countUrl($context))->assertExactJson(['unread' => 0]);
        $assistant = $this->assignment('gabi');
        $assistant->user->forceFill(['is_active' => false])->save();
        $this->assignment('caio')->update(['ends_at' => now()->addDay()]);

        $this->assertTrue(app(Outbox::class)->deliver($version->id));
        $this->assertFalse(app(Outbox::class)->deliver($version->id));
        $this->assertNotNull($version->deliveries()->where('user_id', $assistant->user_id)->sole()->suppressed_at);
        $this->assertDatabaseMissing('announcement_deliveries', ['user_id' => $this->assignment('caio')->user_id]);
        $this->getJson($this->countUrl($context))->assertExactJson(['unread' => 1]);
    }

    public function test_outbox_failure_stays_visible_and_a_retry_delivers_once(): void
    {
        $teacher = $this->assignment('ana');
        $context = $this->enter($teacher);
        $fields = $this->fields();
        $publisher = app(Publication::class);
        $preview = $publisher->preview($teacher->user, $context, $fields);
        $notice = $publisher->publish($teacher->user, $context, (string) Str::uuid(), $fields, $preview['fingerprint']);
        $version = $notice->currentVersion;
        DB::statement('ALTER TABLE announcement_deliveries ADD CONSTRAINT test_reject_delivery CHECK (delivered_at IS NULL)');
        $outbox = app(Outbox::class);
        $this->assertFalse($outbox->deliver($version->id));
        $this->get(route('announcements.published.show', $notice->public_id))->assertOk()->assertSee('Houve uma falha no processamento.');
        $this->assertSame(1, AnnouncementDispatch::findOrFail($version->id)->attempts);
        $this->assertSame(0, $version->deliveries()->whereNotNull('delivered_at')->count());
        DB::statement('ALTER TABLE announcement_deliveries DROP CONSTRAINT test_reject_delivery');
        $this->travel(1)->minutes();
        $this->assertSame(1, $outbox->drain());
        $this->assertSame(0, $outbox->drain());
        $this->assertSame(2, AnnouncementDispatch::findOrFail($version->id)->attempts);
        $this->assertSame($version->deliveries()->count(), $version->deliveries()->whereNotNull('delivered_at')->count());
    }

    public function test_audit_failure_rolls_back_notice_audience_and_outbox(): void
    {
        $teacher = $this->assignment('ana');
        $context = $this->enter($teacher);
        $fields = $this->fields();
        $publisher = app(Publication::class);
        $preview = $publisher->preview($teacher->user, $context, $fields);
        DB::statement("ALTER TABLE audit_events ADD CONSTRAINT test_reject_announcement CHECK (action <> 'announcement.publish')");
        try {
            $publisher->publish($teacher->user, $context, (string) Str::uuid(), $fields, $preview['fingerprint']);
            $this->fail('O aviso foi publicado sem trilha de auditoria.');
        } catch (QueryException $exception) {
            $this->assertSame('23514', $exception->getCode());
        }

        foreach (['announcements', 'announcement_versions', 'announcement_targets', 'announcement_deliveries', 'announcement_outbox'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_notice_content_is_escaped_and_outside_accounts_receive_no_recipient_metadata(): void
    {
        $this->enter($this->assignment('ana'));
        $notice = $this->send($this->fields(['body' => 'Exemplo de código <strong>texto</strong> para aula.']));
        $this->family('lia');
        $this->get($this->detail($notice))->assertOk()->assertSee('&lt;strong&gt;texto&lt;/strong&gt;', false);
        $this->get(route('announcements.published.show', $notice->public_id))->assertForbidden();
        $this->enter($this->assignment('renata'));
        $this->get(route('announcements.published.show', $notice->public_id))->assertNotFound();
        $this->get($this->detail($notice))->assertNotFound();
        $this->assertSame(0, AnnouncementDelivery::where('user_id', $this->assignment('renata')->user_id)->count());
    }
}
