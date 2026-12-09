<?php

namespace Tests\Feature;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Access\AssignmentManager;
use App\Accounts\AccountLinks;
use App\Accounts\AccountSession;
use App\Accounts\LinkPurpose;
use App\Accounts\LocalAccountMailbox;
use App\Accounts\StaffInvitations;
use App\Models\AccessAssignment;
use App\Models\AccountLink;
use App\Models\LocalUnit;
use App\Models\StaffInvitation;
use App\Models\User;
use App\Representation\RepresentationReviews;
use Database\Seeders\AccountEntryDemoSeeder;
use Database\Seeders\StaffDemoSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use Tests\PostgresTestCase;

class StaffInvitationTest extends PostgresTestCase
{
    private User $director;

    private AccessAssignment $authority;

    private AccessAssignment $holder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-08T12:00:00-03:00')->utc());
        config(['structure.demo_enabled' => true, 'accounts.demo_enabled' => true]);
        $this->seed(StaffDemoSeeder::class);
        $this->director = User::where('email', StaffDemoSeeder::DIRECTOR_EMAIL)->firstOrFail();
        $this->authority = AccessAssignment::where('user_id', $this->director->id)->firstOrFail();
        $this->holder = AccessAssignment::whereRelation('user', 'demo_code', 'ana')->firstOrFail();
        $this->director->forceFill(['mfa_secret' => (new Google2FA)->generateSecretKey(), 'mfa_confirmed_at' => now()])->save();
    }

    public function test_named_staff_invite_requires_acceptance_verified_email_approval_and_mfa(): void
    {
        $fields = $this->fields();
        $this->enterDirector();
        $this->get(route('accounts.staff.create'))->assertOk()->assertSee('Convidar colaborador')->assertDontSee('Núcleo Farol');
        $record = $this->send($fields);
        $this->send($fields);
        $this->assertDatabaseCount('staff_invitations', 1);
        $this->assertDatabaseMissing('users', ['email' => $record->link->recipient]);
        $token = $this->token($record->link);
        $password = Str::random(26);
        $this->post(route('access.logout'));
        $this->post(route('accounts.accept'), ['password' => $password, 'password_confirmation' => $password,
            'name' => 'Nome divergente', 'unit_code' => 'JARDIM', 'link_token' => $token])->assertSessionHasErrors('link_token');
        $this->post(route('accounts.mailbox.open'), ['email' => $record->link->recipient, 'message' => $record->link->id])
            ->assertRedirect(route('accounts.staff-invitation'));
        $this->get(route('accounts.staff-invitation'))->assertOk()->assertSee('Código carregado')->assertDontSee($token);
        $this->post(route('accounts.accept-staff'), ['unit_code' => 'JARDIM', 'password' => $password,
            'password_confirmation' => $password, 'name' => 'Outro nome', 'role' => 'global_admin'])->assertRedirect(route('accounts.login'));
        $assignment = $record->fresh()->assignment;
        $this->assertSame('Professor Fictício T12', $assignment->user->name);
        $this->assertSame('teacher', $assignment->role);
        $this->assertSame('pending', $assignment->status);
        $this->assertDatabaseMissing('registration_requests', ['user_id' => $assignment->user_id]);
        $this->post(route('accounts.accept-staff'), ['unit_code' => 'JARDIM', 'password' => $password,
            'password_confirmation' => $password, 'link_token' => $token])->assertSessionHasErrors('link_token');

        $this->enterDirector();
        $this->post(route('accounts.staff.approve', $record->id), ['reference' => 'DEMO-T12-TESTE'])->assertSessionHasErrors('reference');
        $this->verify($assignment->user);
        $this->get(route('accounts.staff.review', $record->id))->assertOk()->assertSee('Aguardando aprovação');
        $this->approve($record);
        $this->post(route('access.logout'));
        $this->post(route('accounts.authenticate'), ['email' => $assignment->user->email, 'password' => $password])
            ->assertRedirect(route('accounts.mfa.setup'));
        $this->getJson(route('structure.classrooms'))->assertForbidden();
        $this->completeSetup();
        $this->post(route('access.activate'), ['kind' => 'assignment', 'reference_id' => $assignment->id])->assertRedirect(route('structure.classrooms'));
        $this->get(route('access.roster', $this->holder->classroom_id))->assertOk()->assertSee('Lia Exemplo')->assertDontSee('Lucas Exemplo');
    }

    public function test_issuer_needs_mfa_and_can_only_propose_delegable_assignments_in_its_unit(): void
    {
        $this->enterDirector(false);
        $this->post(route('accounts.staff.store'), $this->fields())->assertRedirect(route('accounts.mfa.challenge'));
        $this->enterDirector();
        $farol = LocalUnit::where('code', 'FAROL')->firstOrFail();
        $this->post(route('accounts.staff.store'), ['local_unit_id' => $farol->id] + $this->fields())->assertNotFound();
        $this->post(route('accounts.staff.store'), ['role' => 'regional_director'] + $this->fields())->assertSessionHasErrors('role');
        $this->post(route('accounts.staff.store'), ['email' => $this->director->email] + $this->fields())->assertForbidden();
        $this->assertDatabaseCount('staff_invitations', 0);
    }

    public function test_expiry_at_exact_end_blocks_livewire_with_the_original_session(): void
    {
        $record = $this->send(['replaces_assignment_id' => $this->holder->id, 'ends_at' => '2026-12-08T13:00'] + $this->fields());
        $assignment = $this->acceptAndApprove($record);
        $this->assertTrue($assignment->is_substitute);
        $this->enterSubstitute($assignment);
        $html = $this->get(route('access.roster', $assignment->classroom_id))->assertOk()->getContent();
        $this->assertSame(1, preg_match('/wire:snapshot="([^"]+)"/', $html, $matches));
        $this->travelTo($assignment->ends_at->utc());
        app('livewire')->flushState();
        $this->withHeader('X-Livewire', 'true')->postJson(app('livewire')->getUpdateUri(), [
            '_token' => session()->token(),
            'components' => [['snapshot' => html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8'), 'updates' => ['search' => 'Lia'], 'calls' => []]],
        ])->assertForbidden();
        $this->assertTrue(AccessAssignment::inEffect()->whereKey($this->holder->id)->exists());
    }

    public function test_future_start_and_revocation_are_checked_with_an_open_session(): void
    {
        $record = $this->send(['starts_at' => '2026-12-08T13:00'] + $this->fields());
        $assignment = $this->acceptAndApprove($record);
        $this->enterSubstitute($assignment);
        $this->getJson(route('access.roster', $assignment->classroom_id))->assertForbidden();
        $this->travelTo($assignment->starts_at->utc());
        $this->enterSubstitute($assignment);
        $this->get(route('access.roster', $assignment->classroom_id))->assertOk();
        app(AssignmentManager::class)->revoke($this->director, new AccessContext($this->director->id, 'assignment', $this->authority->id), $assignment->id);
        $this->getJson(route('access.roster', $assignment->classroom_id))->assertForbidden();
        $this->assertSame('revoked', $assignment->fresh()->status);
    }

    public function test_substitution_rejects_missing_end_and_an_unrelated_holder(): void
    {
        $this->enterDirector();
        $this->post(route('accounts.staff.store'), ['replaces_assignment_id' => $this->holder->id] + $this->fields())
            ->assertSessionHasErrors('replaces_assignment_id');
        $this->post(route('accounts.staff.store'), ['role' => 'assistant', 'replaces_assignment_id' => $this->holder->id,
            'ends_at' => '2026-12-09T12:00'] + $this->fields())->assertSessionHasErrors('replaces_assignment_id');
        $this->assertDatabaseCount('staff_invitations', 0);
    }

    public function test_reissue_cancellation_and_issuer_revocation_disable_their_links(): void
    {
        $first = $this->send();
        $firstToken = $this->token($first->link);
        $second = $this->send();
        $secondToken = $this->token($second->link);
        $this->assertNotNull($first->link->fresh()->revoked_at);
        $this->post(route('accounts.staff.cancel', $second->id))->assertRedirect();
        $third = $this->send();
        $thirdToken = $this->token($third->link);
        $this->post(route('access.logout'));
        $regional = User::where('demo_code', 'renata')->firstOrFail();
        $regionalAssignment = AccessAssignment::where('user_id', $regional->id)->firstOrFail();
        app(AssignmentManager::class)->revoke($regional, new AccessContext($regional->id, 'assignment', $regionalAssignment->id), $this->authority->id);
        foreach ([$firstToken, $secondToken, $thirdToken] as $token) {
            $password = Str::random(25);
            $this->post(route('accounts.accept-staff'), ['unit_code' => 'JARDIM', 'link_token' => $token, 'password' => $password,
                'password_confirmation' => $password])->assertSessionHasErrors('link_token');
        }
        $this->assertDatabaseMissing('users', ['email' => $third->link->recipient]);
    }

    public function test_existing_family_account_keeps_credentials_and_uses_separate_contexts_after_approval(): void
    {
        $email = AccountEntryDemoSeeder::FAMILY_EMAIL;
        $password = Str::random(26);
        $familyInvite = AccountLink::where('recipient', $email)->where('purpose', LinkPurpose::Invitation)->firstOrFail();
        app(AccountLinks::class)->accept($this->token($familyInvite), 'JARDIM', 'Família Fictícia', $password);
        $family = User::where('email', $email)->firstOrFail();
        $this->verify($family);
        $reviews = app(RepresentationReviews::class);
        $reviews->submit($family, 'LIA');
        $case = $family->registrationRequest->representationRequests()->firstOrFail();
        $secretary = User::where('email', AccountEntryDemoSeeder::OPERATOR_EMAIL)->firstOrFail();
        $reviews->decide($secretary, new AccessContext($secretary->id, 'assignment', AccessAssignment::where('user_id', $secretary->id)->firstOrFail()->id),
            $case->id, ['decision' => 'approve', 'decision_reference' => 'DEMO-T12-FAMILIA', 'powers' => ['view'], 'starts_on' => '2026-12-08']);
        $invite = $this->send(['email' => $email] + $this->fields());
        $token = $this->token($invite->link);
        $this->post(route('access.logout'));
        $this->post(route('accounts.accept-staff'), ['unit_code' => 'JARDIM', 'link_token' => $token,
            'password' => $password, 'password_confirmation' => $password])->assertSessionHasErrors('link_token');
        $this->post(route('accounts.authenticate'), ['email' => $email, 'password' => $password])->assertRedirect(route('access.contexts'));
        $this->post(route('accounts.accept-staff'), ['unit_code' => 'JARDIM', 'link_token' => $token])->assertRedirect(route('accounts.home'));
        $this->enterDirector();
        $this->approve($invite);
        $assignment = $invite->fresh()->assignment;
        $this->assertSame($family->id, $assignment->user_id);
        $this->assertTrue(Hash::check($password, $family->fresh()->password));
        $this->assertSame('Família Fictícia', $family->fresh()->name);
        $this->enter($family->fresh(), null, false);
        $this->get(route('access.contexts'))->assertRedirect(route('accounts.mfa.setup'));
        $this->completeSetup();
        $this->get(route('access.contexts'))->assertOk()->assertSee('Responsável por Lia Exemplo')->assertSee('Professor');
        $this->post(route('access.activate'), ['kind' => 'family', 'reference_id' => $case->fresh()->guardian_link_id])->assertRedirect(route('access.family'));
        $this->get(route('access.roster', $assignment->classroom_id))->assertForbidden();
    }

    private function fields(): array
    {
        return ['name' => 'Professor Fictício T12', 'email' => 'professor.t12@example.invalid', 'role' => 'teacher',
            'local_unit_id' => $this->authority->local_unit_id, 'classroom_id' => $this->holder->classroom_id,
            'starts_at' => '2026-12-08T12:00', 'request_key' => (string) Str::uuid()];
    }

    private function send(?array $fields = null): StaffInvitation
    {
        $this->enterDirector();
        $fields ??= $this->fields();
        $this->post(route('accounts.staff.store'), $fields)->assertRedirect(route('accounts.staff.index', ['region' => $this->authority->region_id]));

        return StaffInvitation::where('request_key', $fields['request_key'])->firstOrFail();
    }

    private function approve(StaffInvitation $record): void
    {
        $this->post(route('accounts.staff.approve', $record->id), ['reference' => 'DEMO-T12-TESTE'])
            ->assertRedirect(route('accounts.staff.index', ['region' => $this->authority->region_id]));
    }

    private function token(AccountLink $link): string
    {
        return app(LocalAccountMailbox::class)->token($link);
    }

    private function verify(User $user): void
    {
        $link = AccountLink::available()->where('purpose', LinkPurpose::Verification)->where('user_id', $user->id)->firstOrFail();
        app(AccountLinks::class)->verify($this->token($link));
    }

    private function acceptAndApprove(StaffInvitation $record): AccessAssignment
    {
        app(StaffInvitations::class)->accept(null, $this->token($record->link), 'JARDIM', Str::random(26));
        $this->verify($record->fresh()->assignment->user);
        $this->enterDirector();
        $this->approve($record);

        return $record->fresh()->assignment;
    }

    private function completeSetup(): void
    {
        $this->post(route('accounts.mfa.start'))->assertRedirect(route('accounts.mfa.setup'));
        $totp = new Google2FA;
        $secret = Crypt::decryptString(session('ibuc.mfa_enrollment'));
        $code = $totp->oathTotp($secret, intdiv(now()->timestamp, $totp->getKeyRegeneration()));
        $this->post(route('accounts.mfa.enable'), ['mfa_code' => $code])->assertRedirect(route('accounts.mfa.codes'));
    }

    private function enterDirector(bool $mfa = true): void
    {
        $this->enter($this->director, $this->authority, $mfa);
    }

    private function enterSubstitute(AccessAssignment $assignment): void
    {
        $user = $assignment->user;
        $user->forceFill(['mfa_secret' => (new Google2FA)->generateSecretKey(), 'mfa_confirmed_at' => now()])->save();
        $this->enter($user, $assignment, true);
    }

    private function enter(User $user, ?AccessAssignment $assignment, bool $mfa): void
    {
        $this->actingAs($user)->withSession([
            AccountSession::KEY => ['user_id' => $user->id, 'version' => $user->auth_version, 'mfa' => $mfa, 'password_at' => now()->timestamp],
            AccessControl::SESSION_KEY => $assignment ? (new AccessContext($user->id, 'assignment', $assignment->id))->toArray() : null,
        ]);
    }
}
