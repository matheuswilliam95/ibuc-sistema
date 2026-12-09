<?php

namespace Tests\Feature;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Audit\AuditAction;
use App\Models\AccessAssignment;
use App\Models\Classroom;
use App\Models\ClassroomPersonLink;
use App\Models\ClassroomTopic;
use App\Models\GuardianLink;
use App\Models\Person;
use App\Models\TopicConversation;
use App\Models\TopicReport;
use App\Models\User;
use Database\Seeders\AccessDemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\PostgresTestCase;

class ClassroomTopicTest extends PostgresTestCase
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

    private function jardim(): Classroom
    {
        return $this->assignment('ana')->classroom;
    }

    private function ponte(): Classroom
    {
        return Classroom::where('region_id', $this->jardim()->region_id)->where('name', 'Caminhos')->sole();
    }

    private function fields(Classroom $classroom, array $overrides = []): array
    {
        return $overrides + ['classroom_id' => $classroom->id, 'request_key' => (string) Str::uuid(),
            'topic_title' => 'Encontro fictício da turma', 'topic_body' => 'Separem o material da próxima atividade.'];
    }

    private function publish(Classroom $classroom, array $overrides = []): ClassroomTopic
    {
        $this->staff('renata');
        $fields = $this->fields($classroom, $overrides);
        $this->post(route('topics.store'), $fields)->assertSessionHasNoErrors()->assertRedirect();

        return ClassroomTopic::where('public_id', $fields['request_key'])->sole();
    }

    private function url(string $action, ClassroomTopic $topic, ?TopicConversation $thread = null, array $extra = []): string
    {
        return route('topics.'.$action, ['topic' => $topic->public_id] + ($thread ? ['conversation' => $thread->public_id] : []) + $extra);
    }

    private function message(string $body): array
    {
        return ['message_body' => $body, 'request_key' => (string) Str::uuid()];
    }

    private function start(ClassroomTopic $topic, string $body = 'Mensagem fictícia da minha família.'): TopicConversation
    {
        $this->post($this->url('conversations.send', $topic), $this->message($body))->assertSessionHasNoErrors()->assertRedirect();

        return $topic->conversations()->latest('id')->firstOrFail();
    }

    public function test_publication_is_scoped_and_repeated_submission_keeps_the_original_topic(): void
    {
        $teacher = $this->staff('ana');
        $filters = ['region' => $teacher->region_id, 'q' => 'Encontro', 'classroom' => $teacher->classroom_id];
        $this->get(route('topics.index', $filters))->assertOk()->assertSee('Novo tópico')->assertDontSee('Mensagem para a turma');
        $this->get(route('topics.create', $filters))->assertOk()->assertSee('Mensagem para a turma')
            ->assertSee(route('topics.index', $filters));
        $fields = $this->fields($this->jardim());
        $this->post(route('topics.store', $filters), $fields)->assertRedirect();
        $this->post(route('topics.store', $filters), $fields)->assertRedirect();
        $this->post(route('topics.store'), ['topic_title' => 'Uma publicação diferente'] + $fields)->assertStatus(409);
        $topic = ClassroomTopic::sole();
        $this->assertSame($teacher->id, $topic->assignment_id);
        $this->assertSame($this->jardim()->local_unit_id, $topic->local_unit_id);
        $this->assertDatabaseHas('audit_events', ['action' => AuditAction::TopicPublished->value,
            'resource_id' => $topic->id, 'classroom_id' => $teacher->classroom_id, 'result' => 'succeeded']);
        $this->post(route('topics.store'), $this->fields($this->ponte()))->assertNotFound();
        $outside = Classroom::where('region_id', '<>', $teacher->region_id)->where('name', $teacher->classroom->name)->firstOrFail();
        $this->post(route('topics.store'), $this->fields($outside))->assertNotFound();
        $this->get(route('topics.index', ['classroom' => $outside->id]))->assertNotFound();

        $this->staff('gabi');
        $this->get($this->url('show', $topic))->assertOk()->assertSee($topic->title)->assertDontSee('Ver respostas privadas');
        $this->post(route('topics.store'), $fields)->assertForbidden();
        $this->staff('fabio');
        $this->get(route('topics.index'))->assertForbidden();
    }

    public function test_two_families_in_the_same_class_cannot_open_or_report_each_others_conversations(): void
    {
        $topic = $this->publish($this->ponte());
        $this->family('lucas');
        $this->get($this->url('show', $topic))->assertOk()->assertSee('Responder em privado');
        $this->get($this->url('conversations.start', $topic))->assertOk()->assertSee('Enviar resposta');
        $payload = $this->message('O material fictício da família de Bruno está separado.');
        $this->post($this->url('conversations.send', $topic), $payload)->assertRedirect();
        $this->post($this->url('conversations.send', $topic), $payload)->assertRedirect();
        $thread = TopicConversation::sole();
        $message = $thread->messages()->sole();
        $this->assertNotSame($payload['message_body'], $message->getRawOriginal('body'));
        $this->assertSame($payload['message_body'], $message->body);
        $this->assertDatabaseCount('topic_messages', 1);

        $this->family('lucas', 'ana');
        $this->get($this->url('show', $topic))->assertOk()->assertDontSee($payload['message_body'])->assertSee('Responder em privado');
        $this->get($this->url('conversations.show', $topic, $thread))->assertNotFound();
        $this->post($this->url('conversations.store', $topic, $thread), $this->message('Resposta indevida'))->assertNotFound();
        $this->get($this->url('report.message.create', $topic, $thread, ['message' => $message->id]))->assertNotFound();
        $this->post($this->url('report.message.store', $topic, $thread, ['message' => $message->id]), ['reason' => 'privacy'])->assertNotFound();
        $other = $this->start($topic, 'Mensagem fictícia da família de Ana.');
        $this->assertNotEquals($other->id, $thread->id);

        $this->family('lucas');
        $this->get(route('topics.conversations.index'))->assertOk()->assertDontSee($other->public_id);
        $this->get($this->url('conversations.show', $topic, $thread))->assertOk()->assertSee($payload['message_body'])
            ->assertDontSee('Mensagem fictícia da família de Ana.')->assertDontSee('bruno@example.invalid');
        $this->staff('ana');
        $this->get($this->url('show', $topic))->assertNotFound();
        $this->get($this->url('conversations.show', $topic, $other))->assertNotFound();
        $this->assertDatabaseCount('topic_reports', 0);
    }

    public function test_siblings_in_the_same_class_keep_distinct_conversations_in_the_responsibles_account(): void
    {
        $topic = $this->publish($this->jardim());
        ClassroomPersonLink::create(['person_id' => Person::where('reference', 'DEMO-T07-lucas')->sole()->id,
            'classroom_id' => $topic->classroom_id, 'starts_at' => now()]);
        $lia = $this->family('lia');
        $thread = $this->start($topic, 'Informação fictícia para acompanhar Lia.');
        $this->assertSame($lia->id, $thread->guardian_link_id);
        $lucas = $this->family('lucas');
        $this->get($this->url('show', $topic))->assertOk()->assertSee('Responder em privado');
        $this->get($this->url('conversations.show', $topic, $thread))->assertNotFound();
        $other = $this->start($topic, 'Informação fictícia para acompanhar Lucas.');
        $this->assertSame($lucas->id, $other->guardian_link_id);
        $this->assertSame($thread->family_user_id, $other->family_user_id);
    }

    public function test_staff_can_reply_in_the_existing_conversation_only_with_active_assignment_and_no_contact_data(): void
    {
        $topic = $this->publish($this->jardim());
        $this->family('lia');
        $thread = $this->start($topic, 'Temos uma dúvida fictícia para a professora.');
        $teacher = $this->staff('ana');
        $this->get($this->url('conversations.start', $topic))->assertForbidden();
        $this->post($this->url('conversations.send', $topic), $this->message('Nova conversa iniciada pela equipe'))->assertForbidden();
        $this->get(route('topics.conversations.index', ['topic' => $topic->public_id]))->assertOk()
            ->assertSee('Bruno Exemplo')->assertSee('Lia Exemplo')->assertDontSee('bruno@example.invalid')->assertDontSee('Temos uma dúvida fictícia');
        $this->get($this->url('conversations.show', $topic, $thread))->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('Temos uma dúvida fictícia')->assertSee('Escrever resposta');
        $reply = $this->message('A professora conferiu a atividade fictícia.');
        $this->post($this->url('conversations.store', $topic, $thread), $reply)->assertRedirect();
        $this->post($this->url('conversations.store', $topic, $thread), $reply)->assertRedirect();
        $this->assertSame($teacher->id, $thread->messages()->latest('id')->firstOrFail()->assignment_id);
        $this->assertDatabaseCount('topic_messages', 2);
        $teacher->update(['ends_at' => now()]);
        $this->post($this->url('conversations.store', $topic, $thread), $this->message('Resposta após o fim'))->assertForbidden();
        $this->family('lia');
        $this->get($this->url('conversations.show', $topic, $thread))->assertOk()->assertSee($reply['message_body']);
    }

    public function test_leaving_the_class_blocks_family_access_and_team_delivery(): void
    {
        $topic = $this->publish($this->jardim());
        $link = $this->family('lia');
        $thread = $this->start($topic);
        ClassroomPersonLink::where('person_id', $link->dependent_person_id)->where('classroom_id', $topic->classroom_id)
            ->update(['ends_at' => now()]);
        $this->get(route('topics.index'))->assertOk()->assertDontSee($topic->title);
        $this->get($this->url('conversations.show', $topic, $thread))->assertNotFound();
        $this->post($this->url('conversations.store', $topic, $thread), $this->message('Envio após a transferência'))->assertNotFound();

        $this->staff('ana');
        $this->get($this->url('conversations.show', $topic, $thread))->assertOk()
            ->assertSee('Vínculo encerrado')->assertDontSee('Escrever resposta');
        $this->post($this->url('conversations.store', $topic, $thread), $this->message('Resposta após a transferência'))->assertStatus(409);
        $this->assertDatabaseCount('topic_messages', 1);
    }

    public function test_moderation_closes_hides_and_restores_a_topic_without_reopening_closed_replies(): void
    {
        $topic = $this->publish($this->jardim());
        $this->family('lia');
        $thread = $this->start($topic);
        $this->post($this->url('moderation.change-topic', $topic), ['change' => 'hide'])->assertForbidden();
        $this->staff('ana');
        $this->post($this->url('moderation.change-topic', $topic), ['change' => 'close'])->assertForbidden();
        $this->staff('dora');
        $this->post($this->url('moderation.change-topic', $topic), ['change' => 'close'])->assertRedirect();
        $this->post($this->url('moderation.change-topic', $topic), ['change' => 'close'])->assertRedirect();
        $this->assertSame(1, DB::table('audit_events')->where('action', AuditAction::TopicClosed->value)->where('result', 'succeeded')->count());
        $this->family('lia');
        $this->get($this->url('conversations.show', $topic, $thread))->assertOk()->assertSee('Respostas encerradas');
        $this->post($this->url('conversations.store', $topic, $thread), $this->message('Nova resposta fora do prazo'))->assertStatus(409);

        $this->staff('dora');
        $this->post($this->url('moderation.change-topic', $topic), ['change' => 'hide'])->assertRedirect();
        $this->get(route('topics.moderation.hidden'))->assertOk()->assertSee($topic->title);
        $this->family('lia');
        $this->get(route('topics.index'))->assertOk()->assertDontSee($topic->title);
        $this->get($this->url('conversations.show', $topic, $thread))->assertNotFound();
        $this->staff('dora');
        $this->post($this->url('moderation.change-topic', $topic), ['change' => 'restore'])->assertRedirect();
        $this->assertNull($topic->fresh()->hidden_at);
        $this->assertNotNull($topic->fresh()->closed_at);
        $this->post($this->url('moderation.change-topic', $topic), ['change' => 'reopen'])->assertRedirect();
        $this->family('lia');
        $this->post($this->url('conversations.store', $topic, $thread), $this->message('Resposta após reabertura'))->assertRedirect();
        $this->assertDatabaseCount('topic_messages', 2);
    }

    public function test_private_message_reports_are_scoped_and_moderation_preserves_the_receipt_of_review(): void
    {
        $topic = $this->publish($this->ponte());
        $this->family('lucas');
        $thread = $this->start($topic, 'Mensagem fictícia <script>simulação</script>');
        $message = $thread->messages()->sole();
        $target = ['message' => $message->id];
        $details = 'Este conteúdo fictício precisa ser revisto.';
        $this->get($this->url('report.message.create', $topic, $thread, $target))->assertOk()->assertSee('Denunciar mensagem')
            ->assertDontSee('<script>simulação</script>', false);
        $payload = ['reason' => 'conduct', 'report_details' => $details];
        $this->post($this->url('report.message.store', $topic, $thread, $target), $payload)->assertRedirect();
        $this->post($this->url('report.message.store', $topic, $thread, $target), $payload)->assertRedirect();
        $case = TopicReport::sole();
        $this->assertNotSame($details, $case->getRawOriginal('details'));
        $this->assertSame($message->id, $case->message_id);
        $this->get(route('topics.moderation.report', $case->public_id))->assertForbidden();

        $this->staff('dora');
        $this->get(route('topics.moderation.index'))->assertOk()->assertDontSee($topic->title);
        $this->get(route('topics.moderation.report', $case->public_id))->assertNotFound();
        $this->post(route('topics.moderation.review', $case->public_id), ['decision' => 'hide'])->assertNotFound();
        $renata = $this->staff('renata');
        $this->get(route('topics.moderation.index'))->assertOk()->assertSee('Mensagem privada')->assertDontSee($details)->assertDontSee($message->body);
        $this->get(route('topics.moderation.report', $case->public_id))->assertOk()->assertSee($details)
            ->assertSee($message->body)->assertDontSee('bruno@example.invalid')->assertDontSee('Bruno Exemplo');
        $this->post(route('topics.moderation.review', $case->public_id), ['decision' => 'hide'])->assertRedirect();
        $this->post(route('topics.moderation.review', $case->public_id), ['decision' => 'hide'])->assertRedirect();
        $this->post(route('topics.moderation.review', $case->public_id), ['decision' => 'keep'])->assertStatus(409);
        $this->assertSame($renata->user_id, $case->fresh()->reviewed_by);
        $this->assertSame(1, DB::table('audit_events')->where('action', AuditAction::TopicReportReviewed->value)->where('result', 'succeeded')->count());
        $this->get(route('topics.moderation.index', ['status' => 'reviewed']))->assertOk()->assertSee($topic->title);
        $this->family('lucas');
        $this->get($this->url('show', $topic))->assertOk();
        $this->get($this->url('conversations.show', $topic, $thread))->assertOk()->assertSee('Mensagem ocultada pela moderação.')
            ->assertDontSee($message->body);
        $this->get($this->url('report.message.create', $topic, $thread, $target))->assertNotFound();
        $this->staff('renata');
        $this->post(route('topics.moderation.restore-message', $case->public_id))->assertRedirect();
        $this->assertSame('hide', $case->fresh()->decision);
        $this->assertNull($message->fresh()->hidden_at);
    }

    public function test_topic_report_and_phone_validation_keep_contact_and_private_text_out_of_lists_and_flash_data(): void
    {
        $this->staff('renata');
        $this->post(route('topics.store'), $this->fields($this->jardim(), ['topic_body' => 'Telefone (00) 90000-0000.']))
            ->assertSessionHasErrors('topic_body')->assertSessionMissing('_old_input.topic_body');
        $this->assertDatabaseCount('classroom_topics', 0);
        $topic = $this->publish($this->jardim());
        $this->family('lia');
        $this->post($this->url('conversations.send', $topic), $this->message('Contato fictício (00) 90000-0000.'))
            ->assertSessionHasErrors('message_body')->assertSessionMissing('_old_input.message_body');
        $this->assertDatabaseCount('topic_conversations', 0);
        $this->get($this->url('report.create', $topic))->assertOk()->assertSee('Enviar denúncia');
        $this->post($this->url('report.store', $topic), ['reason' => 'privacy', 'report_details' => 'Telefone (00) 90000-0000.'])
            ->assertSessionHasErrors('report_details')->assertSessionMissing('_old_input.report_details');
        $this->post($this->url('report.store', $topic), ['reason' => 'privacy'])->assertRedirect();
        $case = TopicReport::sole();
        $this->assertNull($case->message_id);
        $this->staff('dora');
        $this->post(route('topics.moderation.review', $case->public_id), ['decision' => 'hide'])->assertRedirect();
        $this->assertNotNull($topic->fresh()->hidden_at);
        $this->assertSame('hide', $case->fresh()->decision);
    }

    public function test_database_rejects_a_report_linking_a_message_to_another_topic(): void
    {
        $topic = $this->publish($this->jardim());
        $other = $this->publish($this->jardim(), ['topic_title' => 'Segundo tópico fictício']);
        $link = $this->family('lia');
        $thread = $this->start($topic);
        $message = $thread->messages()->sole();
        $this->post($this->url('report.message.store', $other, $thread, ['message' => $message->id]), ['reason' => 'other'])->assertNotFound();

        $this->expectException(QueryException::class);
        $this->expectExceptionCode('23503');
        $other->reports()->create(['public_id' => (string) Str::uuid(), 'message_id' => $message->id,
            'reporter_id' => $thread->family_user_id, 'reporter_guardian_link_id' => $link->id,
            'reason' => 'other', 'submitted_at' => now()]);
    }
}
