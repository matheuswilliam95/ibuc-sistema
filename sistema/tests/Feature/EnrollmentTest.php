<?php

namespace Tests\Feature;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Accounts\AccountLinks;
use App\Accounts\AccountSession;
use App\Accounts\LinkPurpose;
use App\Accounts\LocalAccountMailbox;
use App\Announcements\Outbox;
use App\Announcements\Publication;
use App\Models\AccessAssignment;
use App\Models\AccountLink;
use App\Models\Classroom;
use App\Models\Enrollment;
use App\Models\EnrollmentRequest;
use App\Models\GuardianLink;
use App\Models\LocalUnit;
use App\Models\User;
use App\Representation\RepresentationReviews;
use Database\Seeders\AccountEntryDemoSeeder;
use Database\Seeders\EnrollmentDemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use Tests\PostgresTestCase;

class EnrollmentTest extends PostgresTestCase
{
    private User $secretary;

    private AccessAssignment $assignment;

    private User $family;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-07T12:00:00-03:00')->utc());
        config(['structure.demo_enabled' => true, 'accounts.demo_enabled' => true]);
        $this->seed(EnrollmentDemoSeeder::class);
        $this->secretary = User::where('email', AccountEntryDemoSeeder::OPERATOR_EMAIL)->firstOrFail();
        $this->secretary->forceFill(['mfa_secret' => (new Google2FA)->generateSecretKey(), 'mfa_confirmed_at' => now()])->save();
        $this->assignment = AccessAssignment::where('user_id', $this->secretary->id)->firstOrFail();
        $links = app(AccountLinks::class);
        $mail = app(LocalAccountMailbox::class);
        $invite = AccountLink::where('recipient', AccountEntryDemoSeeder::FAMILY_EMAIL)->where('purpose', LinkPurpose::Invitation)->firstOrFail();
        $links->accept($mail->token($invite), 'JARDIM', 'Família Fictícia T10', Str::random(26));
        $verification = AccountLink::where('recipient', $invite->recipient)->where('purpose', LinkPurpose::Verification)->firstOrFail();
        $links->verify($mail->token($verification));
        $this->family = User::where('email', $invite->recipient)->firstOrFail();
    }

    public function test_family_needs_enrollment_power_and_uses_the_dependent_and_offering_from_the_server(): void
    {
        $view = $this->represent('LIA', ['view']);
        $classroom = $this->classroom('ENTRADA');
        $this->enterFamily($view);
        $this->get(route('enrollment.family.create'))->assertForbidden();
        $this->post(route('enrollment.family.store'), ['classroom_id' => $classroom->id])->assertForbidden();

        $enroll = $this->represent('MATEUS', ['enroll']);
        $this->enterFamily($enroll);
        $this->get(route('enrollment.family.create'))->assertOk()->assertSee('Turma e oferta')->assertDontSee('Mateus Exemplo');
        $draft = Classroom::where('local_unit_id', $classroom->local_unit_id)->whereRelation('offering', 'code', 'OFERTA-DEMO')->firstOrFail();
        $this->post(route('enrollment.family.store'), ['classroom_id' => $draft->id])->assertNotFound();
        $fields = ['classroom_id' => $classroom->id, 'dependent_person_id' => $view->dependent_person_id, 'module_offering_id' => $draft->module_offering_id];
        $this->post(route('enrollment.family.store'), $fields)->assertRedirect(route('enrollment.family.index'));
        $this->post(route('enrollment.family.store'), $fields)->assertRedirect(route('enrollment.family.index'));
        $this->assertDatabaseCount('enrollment_requests', 1);
        $this->assertDatabaseHas('enrollment_requests', ['dependent_person_id' => $enroll->dependent_person_id,
            'module_offering_id' => $classroom->module_offering_id, 'status' => 'submitted']);
        $this->assertDatabaseCount('enrollments', 0);
    }

    public function test_family_switching_context_only_lists_its_own_dependent(): void
    {
        $lia = $this->represent('LIA');
        $mateus = $this->represent('MATEUS');
        $request = $this->submit($lia, $this->classroom('ENTRADA'));
        $this->enterFamily($mateus);
        $this->get(route('enrollment.family.index'))->assertOk()->assertDontSee('Solicitação '.$request->id)->assertDontSee('Lia Exemplo');
        $this->enterFamily($lia);
        $this->get(route('enrollment.family.index'))->assertOk()->assertSee('Solicitação '.$request->id);
    }

    public function test_announcement_audience_follows_approved_enrollment_instead_of_the_previous_demo_classroom(): void
    {
        $classroom = $this->classroom('ENTRADA');
        $link = $this->represent('LIA', ['view', 'enroll']);
        $request = $this->submit($link, $classroom);
        $this->decide($request);
        $this->assertSame('approved', $request->fresh()->status);
        $oldClassroom = $link->dependent->classroomLinks()->sole()->classroom_id;
        $this->assertNotSame($oldClassroom, $classroom->id);

        $director = AccessAssignment::whereRelation('user', 'demo_code', 'renata')->sole();
        $context = new AccessContext($director->user_id, 'assignment', $director->id);
        $publisher = app(Publication::class);
        $fields = ['audience' => 'families', 'priority' => 'info', 'title' => 'Material da turma matriculada', 'body' => 'Orientação fictícia.'];
        $oldPreview = $publisher->preview($director->user, $context, $fields + ['targets' => ['classroom:'.$oldClassroom]]);
        $this->assertArrayNotHasKey($this->family->id, $oldPreview['recipients']);
        $fields['targets'] = ['classroom:'.$classroom->id];
        $newPreview = $publisher->preview($director->user, $context, $fields);
        $this->assertArrayHasKey($this->family->id, $newPreview['recipients']);
        $notice = $publisher->publish($director->user, $context, (string) Str::uuid(), $fields, $newPreview['fingerprint']);
        $this->assertTrue(app(Outbox::class)->deliver($notice->currentVersion->id));

        $this->enterFamily($link);
        $this->get(route('announcements.index'))->assertOk()->assertSee('Material da turma matriculada');
    }

    public function test_module_already_started_waits_and_a_new_offering_can_be_requested(): void
    {
        $guardian = $this->represent('LIA');
        $waiting = $this->submit($guardian, $this->classroom('INICIADA'));
        $this->assertSame('started', $waiting->waiting_reason);
        $this->get(route('enrollment.family.index'))->assertOk()->assertSee('Em espera')->assertSee('O módulo já iniciou');
        $this->decide($waiting);
        $this->assertSame('waiting', $waiting->fresh()->status);
        $this->assertDatabaseCount('enrollments', 0);
        $next = $this->submit($guardian, $this->classroom('NOVA'));
        $this->decide($next);
        $this->assertSame('approved', $next->fresh()->status);
    }

    public function test_a_delayed_module_accepts_approval_and_repeating_the_decision_cannot_grant_a_second_seat(): void
    {
        $classroom = $this->classroom('ENTRADA');
        $this->assertTrue($classroom->offering->starts_on->isPast());
        $this->assertNull($classroom->offering->actual_started_at);
        $pending = $this->submit($this->represent('LIA'), $classroom);
        $review = route('enrollment.staff.review', ['application' => $pending->id, 'region' => $this->assignment->region_id, 'status' => 'submitted']);
        $this->enterStaff();
        $this->get($review)->assertOk()->assertSee('Decisão sobre a matrícula')
            ->assertSee(route('enrollment.staff.index', ['region' => $this->assignment->region_id, 'status' => 'submitted']));
        $this->decide($pending);
        $this->decide($pending);
        $enrollment = $pending->fresh()->enrollment;
        $this->assertSame($classroom->id, $enrollment->classroom_id);
        $this->assertSame($classroom->offering->rule->version, $enrollment->rule_version);
        $this->assertSame($this->secretary->id, $enrollment->approved_by);
        $this->assertTrue($enrollment->starts_at->equalTo(now()));
        $this->assertDatabaseCount('enrollments', 1);
        $this->assertDatabaseMissing('users', ['person_id' => $enrollment->dependent_person_id]);
    }

    public function test_review_needs_mfa_and_an_assignment_in_the_same_unit(): void
    {
        $pending = $this->submit($this->represent('LIA'), $this->classroom('ENTRADA'));
        $this->get(route('enrollment.staff.index'))->assertForbidden();
        $this->enterStaff(mfa: false);
        $this->get(route('enrollment.staff.index'))->assertRedirect(route('accounts.mfa.challenge'));

        $other = $this->assignment->replicate();
        $unit = LocalUnit::where('code', 'PONTE')->firstOrFail();
        $other->forceFill(['local_unit_id' => $unit->id])->save();
        $this->enterStaff($other);
        $this->get(route('enrollment.staff.index'))->assertOk()->assertDontSee('Lia Exemplo');
        $this->get(route('enrollment.staff.review', $pending->id))->assertNotFound();
        $this->post(route('enrollment.staff.decide', $pending->id), $this->decision())->assertNotFound();
        $this->assertDatabaseCount('enrollments', 0);
    }

    public function test_confirming_effective_start_reclassifies_a_pending_request_at_review(): void
    {
        $classroom = $this->classroom('ENTRADA');
        $request = $this->submit($this->represent('LIA'), $classroom);
        $this->assertSame('submitted', $request->status);
        $this->enterStaff();
        $start = route('enrollment.staff.start', $classroom->module_offering_id);
        $this->post($start)->assertSessionHasErrors('confirmed');
        $this->post(route('enrollment.staff.start', $this->classroom('NOVA')->module_offering_id), ['confirmed' => '1'])
            ->assertSessionHasErrors('confirmed');
        $this->get(route('enrollment.staff.start.form', $classroom->module_offering_id))->assertOk()->assertSee('Confirmo que o módulo começou');
        $this->post($start, ['confirmed' => '1'])->assertRedirect(route('enrollment.staff.offerings', ['region' => $this->assignment->region_id]));
        $this->assertSame($this->secretary->id, $classroom->offering()->first()->started_by);
        $started = $classroom->offering()->first()->actual_started_at;
        $this->travel(1)->minute();
        $this->post($start, ['confirmed' => '1'])->assertRedirect();
        $this->assertTrue($classroom->offering()->first()->actual_started_at->equalTo($started));
        $this->decide($request);
        $this->assertSame('started', $request->fresh()->waiting_reason);
        $this->assertDatabaseCount('enrollments', 0);
    }

    public function test_only_one_of_two_classrooms_can_use_the_last_seat_in_the_offering(): void
    {
        $firstClass = $this->classroom('ENTRADA');
        $secondClass = $this->classroom('ENTRADA', 'TURMA-N2');
        $firstClass->offering->update(['capacity' => 1]);
        $first = $this->submit($this->represent('LIA'), $firstClass);
        $second = $this->submit($this->represent('MATEUS'), $secondClass);
        $this->travelTo(now()->setMicrosecond(820123));
        $this->decide($first);
        $this->assertTrue($first->fresh()->enrollment->starts_at->equalTo(now()));
        $this->decide($second);
        $this->assertSame('capacity', $second->fresh()->waiting_reason);
        $this->assertDatabaseCount('enrollments', 1);
    }

    public function test_suspended_representation_cannot_be_used_to_approve_a_waiting_request(): void
    {
        $guardian = $this->represent('LIA');
        $pending = $this->submit($guardian, $this->classroom('ENTRADA'));
        app(RepresentationReviews::class)->contest($this->secretary, $this->staffContext(), $guardian->representationRequest->id, 'enroll', 'DEMO-CONTESTACAO');
        $this->enterStaff();
        $this->post(route('enrollment.staff.decide', $pending->id), $this->decision())->assertSessionHasErrors('decision');
        $this->assertDatabaseCount('enrollments', 0);
        $this->decide($pending, 'decline');
        $this->assertSame('declined', $pending->fresh()->status);
    }

    public function test_transfer_keeps_the_source_at_the_original_dates_and_switches_the_current_roster(): void
    {
        $source = $this->classroom('ENTRADA');
        $destination = $this->classroom('NOVA');
        $request = $this->submit($this->represent('LIA'), $source);
        $this->decide($request);
        $original = $request->fresh()->enrollment;
        $this->travel(1)->day();
        $route = route('enrollment.staff.transfer', $original->id);
        $this->get(route('enrollment.staff.transfer.form', $original->id))->assertOk()->assertSee('Turma de destino');
        $this->post($route, $this->movement($destination))->assertRedirect();
        $this->post($route, $this->movement($destination))->assertRedirect();
        $original->refresh();
        $next = $original->successor;
        $this->assertTrue($original->ends_at->equalTo($next->starts_at));
        $this->assertSame('DEMO-DECISAO-T10', $original->decision_reference);
        $this->assertSame($next->id, Enrollment::effectiveAt($next->starts_at)->sole()->id);
        $this->assertSame($original->id, Enrollment::effectiveAt($next->starts_at->subMicrosecond())->sole()->id);
        $this->assertDatabaseCount('enrollments', 2);
        $this->get(route('access.roster', $source->id))->assertOk()->assertDontSee('Lia Exemplo');
        $this->get(route('access.roster', $destination->id))->assertOk()->assertSee('Lia Exemplo');
        $this->get(route('enrollment.staff.memberships'))->assertOk()->assertSee('Transferida')->assertSee('Ajuste de horário');
    }

    public function test_a_full_or_incompatible_transfer_leaves_the_original_enrollment_unchanged(): void
    {
        $destination = $this->classroom('NOVA');
        $destination->update(['capacity' => 1]);
        $occupied = $this->submit($this->represent('MATEUS'), $destination);
        $this->decide($occupied);
        $request = $this->submit($this->represent('LIA'), $this->classroom('ENTRADA'));
        $this->decide($request);
        $source = $request->fresh()->enrollment;
        $route = route('enrollment.staff.transfer', $source->id);
        $this->post($route, $this->movement($destination))->assertSessionHasErrors('classroom_id');
        $this->post($route, $this->movement($this->classroom('NOVA', 'TURMA-N2')))->assertNotFound();
        $this->assertTrue($source->ends_at->equalTo($source->fresh()->ends_at));
        $this->assertNull($source->fresh()->successor);
    }

    public function test_postgres_rejects_overlapping_enrollments_for_the_same_module(): void
    {
        $guardian = $this->represent('LIA');
        $destination = $this->classroom('NOVA');
        $first = $this->submit($guardian, $this->classroom('ENTRADA'));
        $second = $this->submit($guardian, $destination);
        $this->decide($first);
        $existing = $first->fresh()->enrollment;

        try {
            DB::transaction(fn () => $existing->replicate()->forceFill(['enrollment_request_id' => $second->id,
                'classroom_id' => $destination->id, 'module_offering_id' => $destination->module_offering_id])->save());
            $this->fail('O banco aceitou uma segunda matrícula no mesmo período e módulo.');
        } catch (QueryException $exception) {
            $this->assertSame('23P01', $exception->getCode());
        }
    }

    private function classroom(string $offer, string $classroom = 'TURMA-N1'): Classroom
    {
        return Classroom::where('code', $classroom)->whereRelation('offering', 'code', 'DEMO-T10-'.$offer)->firstOrFail();
    }

    private function represent(string $code, array $powers = ['view', 'enroll']): GuardianLink
    {
        $reviews = app(RepresentationReviews::class);
        $reviews->submit($this->family, $code);
        $case = $this->family->registrationRequest->representationRequests()->where('dependent_code', $code)->firstOrFail();
        $reviews->decide($this->secretary, $this->staffContext(), $case->id, [
            'decision' => 'approve', 'decision_reference' => 'DEMO-CONFERENCIA', 'powers' => $powers, 'starts_on' => '2026-12-07',
        ]);

        return $case->fresh()->guardianLink;
    }

    private function enterFamily(GuardianLink $link): void
    {
        $this->family->refresh();
        $this->enter($this->family, new AccessContext($this->family->id, 'family', $link->id), false);
    }

    private function enterStaff(?AccessAssignment $assignment = null, bool $mfa = true): void
    {
        $this->enter($this->secretary, $this->staffContext($assignment), $mfa);
    }

    private function staffContext(?AccessAssignment $assignment = null): AccessContext
    {
        return new AccessContext($this->secretary->id, 'assignment', ($assignment ?? $this->assignment)->id);
    }

    private function enter(User $user, AccessContext $context, bool $mfa): void
    {
        $this->actingAs($user)->withSession([
            AccountSession::KEY => ['user_id' => $user->id, 'version' => $user->auth_version, 'mfa' => $mfa, 'password_at' => now()->timestamp],
            AccessControl::SESSION_KEY => $context->toArray(),
        ]);
    }

    private function submit(GuardianLink $guardian, Classroom $classroom): EnrollmentRequest
    {
        $this->enterFamily($guardian);
        $this->post(route('enrollment.family.store'), ['classroom_id' => $classroom->id])->assertRedirect(route('enrollment.family.index'));

        return EnrollmentRequest::where('guardian_link_id', $guardian->id)->where('classroom_id', $classroom->id)->sole();
    }

    private function decision(string $kind = 'approve'): array
    {
        return ['decision' => $kind, 'decision_reference' => 'DEMO-DECISAO-T10'];
    }

    private function decide(EnrollmentRequest $request, string $kind = 'approve'): void
    {
        $this->enterStaff();
        $this->post(route('enrollment.staff.decide', $request->id), $this->decision($kind))
            ->assertRedirect(route('enrollment.staff.index', ['region' => $this->assignment->region_id]));
    }

    private function movement(Classroom $classroom): array
    {
        return ['classroom_id' => $classroom->id, 'transfer_reason' => 'schedule', 'decision_reference' => 'DEMO-TRANSFERENCIA'];
    }
}
