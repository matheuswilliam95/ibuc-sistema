<?php

namespace Tests\Feature;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Accounts\AccountLinks;
use App\Accounts\AccountSession;
use App\Accounts\LinkPurpose;
use App\Accounts\LocalAccountMailbox;
use App\Models\AccessAssignment;
use App\Models\AccountLink;
use App\Models\GuardianLink;
use App\Models\LocalUnit;
use App\Models\Person;
use App\Models\RepresentationRequest;
use App\Models\User;
use App\Representation\FamilyPower;
use Database\Seeders\AccountEntryDemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;
use Tests\PostgresTestCase;

class RepresentationTest extends PostgresTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-07T12:00:00-03:00')->utc());
        config(['structure.demo_enabled' => true, 'accounts.demo_enabled' => true]);
        $this->seed(AccountEntryDemoSeeder::class);
    }

    private function family(bool $verified = true): User
    {
        $email = AccountEntryDemoSeeder::FAMILY_EMAIL;
        $invite = AccountLink::where('recipient', $email)->where('purpose', LinkPurpose::Invitation)->firstOrFail();
        $mail = app(LocalAccountMailbox::class);
        $links = app(AccountLinks::class);
        $links->accept($mail->token($invite), 'JARDIM', 'Família Fictícia', Str::random(26));
        if ($verified) {
            $verification = AccountLink::where('recipient', $email)->where('purpose', LinkPurpose::Verification)->firstOrFail();
            $links->verify($mail->token($verification));
        }

        return User::where('email', $email)->firstOrFail();
    }

    private function enter(User $user, ?AccessContext $context = null, bool $mfa = false): void
    {
        $this->actingAs($user)->withSession([
            AccountSession::KEY => ['user_id' => $user->id, 'version' => $user->auth_version, 'mfa' => $mfa, 'password_at' => now()->timestamp],
            AccessControl::SESSION_KEY => $context?->toArray(),
        ]);
    }

    private function reviewer(bool $mfa = true, ?string $unitCode = null): AccessAssignment
    {
        $operator = User::where('email', AccountEntryDemoSeeder::OPERATOR_EMAIL)->firstOrFail();
        $assignment = AccessAssignment::where('user_id', $operator->id)->firstOrFail();
        if ($unitCode !== null) {
            $unit = LocalUnit::where('code', $unitCode)->firstOrFail();
            $assignment = AccessAssignment::create([
                'user_id' => $operator->id, 'role' => 'secretary', 'scope' => 'unit', 'status' => 'active',
                'region_id' => $unit->region_id, 'local_unit_id' => $unit->id, 'starts_at' => now(),
                'requested_by' => $assignment->requested_by, 'approved_by' => $assignment->approved_by,
                'approved_at' => now(), 'decision_reference' => 'DEMO-TESTE', 'reason' => 'Cenário fictício de isolamento.',
            ]);
            $assignment->forceFill(['representation_designated_at' => now()])->save();
        }
        if (! $operator->mfa_confirmed_at) {
            $operator->forceFill(['mfa_secret' => (new Google2FA)->generateSecretKey(), 'mfa_confirmed_at' => now()])->save();
        }
        $this->enter($operator, new AccessContext($operator->id, 'assignment', $assignment->id), $mfa);

        return $assignment;
    }

    private function applyFor(User $user, string $code = 'LIA'): RepresentationRequest
    {
        $this->enter($user);
        $this->post(route('representation.request.store'), ['dependent_code' => $code])
            ->assertRedirect(route('accounts.request'));

        return $user->registrationRequest->representationRequests()->where('dependent_code', strtoupper($code))->latest('id')->firstOrFail();
    }

    private function approval(array $powers = ['view'], array $dates = []): array
    {
        return $dates + [
            'decision' => 'approve', 'decision_reference' => 'DEMO-CONFERENCIA',
            'powers' => $powers, 'starts_on' => '2026-12-07', 'ends_on' => '2026-12-10',
        ];
    }

    private function approve(RepresentationRequest $case, array $powers = ['view'], array $dates = []): GuardianLink
    {
        $this->reviewer();
        $this->post(route('representation.review.decide', ['case' => $case->id]), $this->approval($powers, $dates))
            ->assertRedirect(route('representation.review.show', ['case' => $case->id, 'region' => $case->registrationRequest->invitation->localUnit->region_id]));

        return $case->fresh()->guardianLink;
    }

    private function enterFamily(User $user, GuardianLink $link): AccessContext
    {
        $context = new AccessContext($user->id, 'family', $link->id);
        $this->enter($user, $context);

        return $context;
    }

    private function change(RepresentationRequest $case, string $operation, array $target = [], array $fields = []): void
    {
        $this->post(route('representation.review.action', ['case' => $case->id, 'operation' => $operation] + $target),
            $fields + ['decision_reference' => 'DEMO-REVISAO'])->assertRedirect();
    }

    private function contactFields(string $kind): array
    {
        return ['kind' => $kind, 'name' => 'Contato Fictício', 'decision_reference' => 'DEMO-INDICACAO',
            'starts_on' => '2026-12-07', 'ends_on' => '2026-12-09', 'sponsor_confirmed' => '1'];
    }

    public function test_confirmed_family_can_submit_its_own_request_without_enumerating_children(): void
    {
        $family = $this->family(false);
        $this->enter($family);
        $this->get(route('representation.request.create'))->assertRedirect(route('accounts.verification.notice'));
        $this->post(route('representation.request.store'), ['dependent_code' => 'LIA'])
            ->assertRedirect(route('accounts.verification.notice'));
        $this->assertDatabaseCount('representation_requests', 0);
        $family->markEmailAsVerified();
        $lia = $this->applyFor($family, 'lia');
        $this->applyFor($family, 'LIA');
        $this->applyFor($family, 'DESCONHECIDO');
        $this->assertDatabaseCount('representation_requests', 2);
        $this->assertDatabaseHas('representation_requests', ['id' => $lia->id, 'status' => 'pending', 'guardian_link_id' => null]);
        $this->get(route('accounts.request'))->assertOk()->assertSee('Atendimento LIA')->assertSee('Atendimento DESCONHECIDO')
            ->assertDontSee('Lia Exemplo')->assertDontSee('Nina Exemplo')->assertHeader('Cache-Control', 'no-store, private');
        $this->get(route('access.contexts'))->assertRedirect(route('accounts.request'));
    }

    public function test_secretary_needs_active_designation_mfa_and_the_invitation_unit(): void
    {
        $case = $this->applyFor($this->family());
        $url = route('representation.review.show', ['case' => $case->id]);
        $this->reviewer(mfa: false);
        $this->get($url)->assertRedirect(route('accounts.mfa.challenge'));
        foreach (['PONTE', 'FAROL'] as $unit) {
            $this->reviewer(unitCode: $unit);
            $this->get(route('representation.review.index'))->assertOk()->assertDontSee('Família Fictícia');
            $this->get($url)->assertNotFound();
            $this->post(route('representation.review.decide', ['case' => $case->id]), $this->approval())->assertNotFound();
        }
        $assignment = $this->reviewer();
        $this->get($url)->assertOk()->assertSee('Lia Exemplo');
        $assignment->forceFill(['representation_designated_at' => null])->save();
        $this->get($url)->assertForbidden();
        $this->post(route('representation.review.decide', ['case' => $case->id]), $this->approval())->assertForbidden();
        $this->assertSame('pending', $case->fresh()->status);
    }

    public function test_approval_only_resolves_the_child_in_the_invitation_unit(): void
    {
        $case = $this->applyFor($this->family(), 'NINA');
        $this->reviewer();
        $this->get(route('representation.review.show', ['case' => $case->id]))
            ->assertOk()->assertSee('Código sem correspondência vigente')->assertDontSee('Nina Exemplo');
        $this->post(route('representation.review.decide', ['case' => $case->id]), $this->approval())
            ->assertSessionHasErrors('decision');
        $this->assertNull($case->fresh()->guardian_link_id);
    }

    public function test_family_context_switches_between_siblings_and_never_combines_their_powers(): void
    {
        $family = $this->family();
        $first = $this->approve($this->applyFor($family, 'LIA'), ['view', 'confirm']);
        $second = $this->approve($this->applyFor($family, 'MATEUS'), ['enroll']);
        $access = app(AccessControl::class);
        $context = $this->enterFamily($family, $first);
        $this->get(route('access.family'))->assertOk()->assertSee('Lia Exemplo')->assertSee('Confirmar ciência')->assertDontSee('Mateus Exemplo');
        $this->assertTrue($access->permitsForDependent($family, $context, FamilyPower::Confirm, $first->dependent_person_id));
        $this->assertFalse($access->permitsForDependent($family, $context, FamilyPower::Confirm, $second->dependent_person_id));
        $this->assertFalse($access->permits($family, $context, 'event_registrations.create'));
        $this->post(route('access.activate'), ['kind' => 'family', 'reference_id' => $second->id])->assertRedirect(route('access.family'));
        $this->get(route('access.family'))->assertOk()->assertSee('Solicitar matrícula e fazer inscrições')
            ->assertDontSee('Mateus Exemplo')->assertDontSee('Confirmar ciência');
        $this->get(route('access.person', ['person' => $second->dependent_person_id]))->assertForbidden();
        $this->get(route('structure.classrooms'))->assertForbidden();
        $this->get(route('accounts.request'))->assertOk()->assertSee('Atendimento LIA')->assertSee('Atendimento MATEUS');
        $this->assertDatabaseMissing('access_assignments', ['user_id' => $family->id]);
    }

    public function test_pending_contestation_blocks_approval_until_review_is_closed(): void
    {
        $family = $this->family();
        $case = $this->applyFor($family);
        $this->reviewer();
        $this->change($case, 'contestar', fields: ['power' => 'review']);
        $this->change($case, 'contestar', fields: ['power' => 'review']);
        $this->assertSame(1, $case->disputes()->count());
        $this->post(route('representation.review.decide', ['case' => $case->id]), $this->approval())
            ->assertSessionHasErrors('decision');
        $this->enter($family);
        $this->get(route('accounts.request'))->assertOk()->assertSee('Em revisão')->assertDontSee('DEMO-REVISAO');
        $this->reviewer();
        $this->change($case, 'resolver', ['dispute' => $case->disputes()->value('id')]);
        $this->assertSame('pending', $case->fresh()->status);
        $this->assertSame('reviewed', $case->disputes()->value('outcome'));
        $this->assertNotNull($this->approve($case)->verified_by);
    }

    public function test_approved_dispute_suspends_one_power_and_can_end_it_without_reopening_access(): void
    {
        $family = $this->family();
        $case = $this->applyFor($family);
        $link = $this->approve($case, ['view', 'image']);
        $context = $this->enterFamily($family, $link);
        $access = app(AccessControl::class);
        $this->assertTrue($access->permits($family, $context, 'media_consents.decide'));
        $this->reviewer();
        $this->change($case, 'contestar', fields: ['power' => 'image']);
        $this->enterFamily($family, $link);
        $this->get(route('access.family'))->assertOk()->assertSee('Acompanhar o dependente')->assertDontSee('Decidir sobre uso de imagem');
        $this->assertFalse($access->permits($family, $context, 'media_consents.decide'));
        $this->reviewer();
        $dispute = $case->disputes()->firstOrFail();
        $this->change($case, 'resolver', ['dispute' => $dispute->id], ['outcome' => 'withdrawn']);
        $this->assertSame('withdrawn', $dispute->fresh()->outcome);
        $this->assertFalse($link->fresh()->can_decide_image);
        $this->assertFalse($access->permits($family, $context, 'media_consents.decide'));
        $this->assertTrue($access->permits($family, $context, 'dependents.view'));
    }

    public function test_support_roles_have_only_their_own_purpose_and_pickup_follows_the_sponsor(): void
    {
        $case = $this->applyFor($this->family());
        $link = $this->approve($case, ['view', 'authorize-pickup']);
        $url = route('representation.review.contacts.store', ['case' => $case->id]);
        $this->get(route('representation.review.contacts.create', ['case' => $case->id]))->assertOk()->assertSee('Dados do contato');
        $fields = $this->contactFields('pickup');
        $this->post($url, array_diff_key($fields, ['sponsor_confirmed' => true]))->assertSessionHasErrors('sponsor_confirmed');
        $this->post($url, $fields)->assertRedirect();
        $this->post($url, $this->contactFields('emergency'))->assertRedirect();
        $pickup = $link->supportContacts()->where('kind', 'pickup')->firstOrFail();
        $emergency = $link->supportContacts()->where('kind', 'emergency')->firstOrFail();
        foreach (FamilyPower::cases() as $power) {
            $this->assertSame($power === FamilyPower::PickUp, $pickup->allows($power));
            $this->assertFalse($emergency->allows($power));
        }
        $this->assertDatabaseMissing('users', ['person_id' => $pickup->guardian_person_id]);
        $this->assertDatabaseMissing('users', ['person_id' => $emergency->guardian_person_id]);
        $this->change($case, 'contestar', fields: ['power' => 'authorize-pickup']);
        $this->assertFalse($pickup->allows(FamilyPower::PickUp));
        $this->post($url, $fields)->assertSessionHasErrors('kind');
        $this->change($case, 'resolver', ['dispute' => $case->disputes()->value('id')], ['outcome' => 'restored']);
        $this->assertTrue($pickup->allows(FamilyPower::PickUp));
        $this->change($case, 'encerrar', ['contact' => $pickup->id]);
        $this->assertFalse($pickup->allows(FamilyPower::PickUp));
        $this->assertTrue($link->allows(FamilyPower::AuthorizePickup));
    }

    public function test_database_rejects_granting_confirmation_to_a_pickup_contact(): void
    {
        $case = $this->applyFor($this->family());
        $link = $this->approve($case, ['authorize-pickup']);
        $this->post(route('representation.review.contacts.store', ['case' => $case->id]), $this->contactFields('pickup'))->assertRedirect();
        $this->expectException(QueryException::class);
        $this->expectExceptionCode('23514');
        $link->supportContacts()->update(['can_confirm' => true]);
    }

    public function test_ending_a_link_closes_the_open_session_and_preserves_the_review(): void
    {
        $family = $this->family();
        $case = $this->applyFor($family);
        $link = $this->approve($case);
        $this->enterFamily($family, $link);
        $this->get(route('access.family'))->assertOk();
        $reviewer = $this->reviewer();
        $this->change($case, 'encerrar');
        $this->assertSame($reviewer->user_id, $link->fresh()->revoked_by);
        $this->assertSame('approved', $case->fresh()->status);
        $this->enterFamily($family, $link);
        $this->get(route('access.family'))->assertRedirect(route('accounts.request'));
        $this->get(route('accounts.request'))->assertOk()->assertSee('Vínculo encerrado');
    }

    public function test_future_and_expired_representation_cannot_open_family_context(): void
    {
        $family = $this->family();
        $link = $this->approve($this->applyFor($family), ['view'], ['starts_on' => '2026-12-08', 'ends_on' => '2026-12-09']);
        $this->enterFamily($family, $link);
        $this->get(route('access.family'))->assertRedirect(route('accounts.request'));
        $this->travelTo(Carbon::parse('2026-12-08T00:00:00-03:00')->utc());
        $this->get(route('access.family'))->assertOk();
        $this->travelTo(Carbon::parse('2026-12-09T00:00:00-03:00')->utc());
        $this->get(route('access.family'))->assertRedirect(route('accounts.request'));
    }

    public function test_database_rejects_a_sponsor_for_a_different_dependent(): void
    {
        $case = $this->applyFor($this->family());
        $link = $this->approve($case, ['authorize-pickup']);
        $this->post(route('representation.review.contacts.store', ['case' => $case->id]), $this->contactFields('pickup'))->assertRedirect();
        $other = Person::where('reference', 'DEMO-T07-mateus')->firstOrFail();
        $this->expectException(QueryException::class);
        $this->expectExceptionCode('23503');
        $link->supportContacts()->update(['dependent_person_id' => $other->id]);
    }
}
