<?php

namespace Tests\Feature;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Accounts\AccountLinks;
use App\Accounts\AccountSession;
use App\Accounts\LinkPurpose;
use App\Accounts\LocalAccountMailbox;
use App\Accounts\StaffInvitations;
use App\Attendance\AttendanceStatus;
use App\Audit\AuditAction;
use App\Models\AccessAssignment;
use App\Models\AccountLink;
use App\Models\CalendarEvent;
use App\Models\Classroom;
use App\Models\GuardianLink;
use App\Models\Level;
use App\Models\LocalUnit;
use App\Models\StaffInvitation;
use App\Models\UnitResponsibility;
use App\Models\User;
use App\Organization\ResponsibilityArea;
use Database\Seeders\AttendanceDemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\PostgresTestCase;

class UnitResponsibilityTest extends PostgresTestCase
{
    private LocalUnit $unit;

    private AccessAssignment $director;

    private AccessAssignment $regional;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-09T09:00:00-03:00'));
        config(['structure.demo_enabled' => true, 'accounts.demo_enabled' => true]);
        $this->seed(AttendanceDemoSeeder::class);
        $this->unit = LocalUnit::where('code', 'JARDIM')->sole();
        $this->director = $this->professional('direcao', 'local_director');
        $this->regional = $this->professional('regional', 'regional_director');
    }

    public function test_board_starts_empty_and_lists_two_couples_in_the_directorate_and_mixed_events(): void
    {
        $neighbor = LocalUnit::where('code', 'FAROL')->sole();
        $sameRegionNeighbor = LocalUnit::where('code', 'PONTE')->sole();
        $this->enter($this->director);
        $unitPage = route('structure.units.show', ['unit' => $this->unit->id, 'region' => $this->unit->region_id]);
        $this->get(route('structure.units', ['region' => $this->unit->region_id]))->assertOk()->assertSee($unitPage);
        $this->get($unitPage)->assertOk()->assertSee('Ver responsáveis')->assertSee($this->url('index'));
        $this->get(route('structure.units.show', ['unit' => $sameRegionNeighbor->id]))->assertNotFound();
        $this->get(route('structure.units.show', ['unit' => $neighbor->id]))->assertNotFound();
        $this->get($this->url('index'))->assertOk()->assertSee('Diretoria do Núcleo')->assertSee('Coordenação Pedagógica')
            ->assertSee('Patrimônio')->assertSee('Marketing e Mídia')->assertSee('Sem responsáveis no quadro.')
            ->assertSee('Voltar ao núcleo')->assertSee($unitPage);
        $this->get($this->url('create', extra: ['area_filter' => ResponsibilityArea::Events->value]))
            ->assertOk()->assertSee('Nova designação')->assertSee('Cancelar e voltar');
        $this->getJson($this->url('index', extra: ['unit' => $neighbor->id, 'region' => $neighbor->region_id]))->assertNotFound();

        $people = collect(range(1, 5))->map(fn (int $number) => $this->professional('pessoa-'.$number, 'secretary')->user);
        $invalid = $this->payload(ResponsibilityArea::Directorate, [$people[0], $people[1]]);
        $this->postJson($this->url('store'), $invalid)->assertForbidden();
        $this->enter($this->regional, mfa: false);
        $first = $this->create(ResponsibilityArea::Directorate, [$people[0], $people[1]], payload: $invalid);
        $this->approve($first, ['unit_operations' => '1']);
        $this->approve($this->create(ResponsibilityArea::Directorate, [$people[2], $people[3]]));
        $this->approve($this->create(ResponsibilityArea::Events, [$people[0], $people[3]]));
        $this->approve($this->create(ResponsibilityArea::Events, [$people[4]]));
        $this->assertDatabaseCount('unit_responsibilities', 4);
        $this->assertDatabaseCount('unit_responsibility_members', 7);
        $this->assertSame(2, AccessAssignment::inEffect()->whereNotNull('unit_responsibility_member_id')->where('role', 'local_director')->count());
        $this->get($this->url('index', extra: ['area_filter' => ResponsibilityArea::Directorate->value, 'state' => 'active']))
            ->assertOk()->assertSee($people[0]->name.' e '.$people[1]->name)->assertSee($people[2]->name.' e '.$people[3]->name)
            ->assertDontSee($people[4]->name);
    }

    public function test_distinct_invites_support_pending_couple_multiple_functions_and_independent_revocation(): void
    {
        $this->enter($this->director);
        $first = ['name' => 'Colaboradora Fictícia Um', 'email' => 'equipe-um@example.invalid'];
        $second = ['name' => 'Colaborador Fictício Dois', 'email' => 'equipe-dois@example.invalid'];
        $secretariat = $this->create(ResponsibilityArea::Secretariat, [$first, $second]);
        $media = $this->create(ResponsibilityArea::Media, [$first]);
        $firstInvite = $secretariat->members()->firstOrFail()->invitation;
        $otherRole = $media->members()->sole()->invitation;
        $resend = $this->url('resend', $secretariat, ['position' => 1]);
        $key = ['request_key' => (string) Str::uuid()];
        $this->post($resend, $key)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($resend, $key)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertNotNull($firstInvite->link->fresh()->revoked_at);
        $this->assertNull($otherRole->link->fresh()->revoked_at);
        $this->assertDatabaseCount('staff_invitations', 4);

        $user = $this->accept($secretariat->members()->firstOrFail()->invitation);
        $this->get($this->url('show', $secretariat))->assertOk()->assertSee('Aguardando aceite');
        $this->post($this->url('approve', $secretariat), ['reference' => 'DEMO-SEM-SEGUNDO'])->assertSessionHasErrors('reference');
        $this->assertFalse(AccessAssignment::inEffect()->where('user_id', $user->id)->exists());
        $this->accept($otherRole, $user);
        $this->accept($secretariat->members()->where('position', 2)->sole()->invitation);
        $this->approve($secretariat, ['unit_operations' => '1']);
        $this->approve($media);

        $mediaContext = $media->members()->sole()->assignments()->sole();
        $secretariatContext = $secretariat->members()->where('user_id', $user->id)->sole()->assignments()->where('role', 'secretary')->sole();
        $this->enter($mediaContext);
        $this->get($this->url('index'))->assertOk()->assertSee($second['name'])->assertDontSee('Nova designação')->assertDontSee('Voltar ao núcleo');
        $this->get(route('home.work'))->assertOk()->assertSee('Minhas designações')->assertDontSee('Abrir agenda');
        $this->get(route('profiles.collaborators.show', $mediaContext->id))->assertOk()->assertSee('Designações no núcleo')
            ->assertSee('Secretaria')->assertSee('Marketing e Mídia');
        $this->postJson($this->url('approve', $secretariat), ['reference' => 'DEMO-AUTOAPROVACAO'])->assertForbidden();

        $this->enter($this->director);
        $this->get($this->url('end.confirm', $secretariat))->assertOk()->assertSee('Confirmar encerramento');
        $this->post($this->url('end', $secretariat), ['end_reason' => 'Mudança de equipe fictícia'])->assertRedirect()->assertSessionHasNoErrors();
        $this->get($this->url('history', $secretariat))->assertOk()->assertSee('Aprovação')->assertSee('Encerramento')->assertSee($second['name']);
        $this->get($this->url('create', extra: ['previous' => $secretariat->id]))->assertOk()->assertSee($user->name);
        $this->enter($secretariatContext);
        $this->getJson(route('home.work'))->assertForbidden();
        $this->enter($mediaContext);
        $this->get(route('home.work'))->assertOk()->assertSee('Minhas designações');
    }

    public function test_teachers_share_one_call_and_later_classroom_changes_stay_inside_the_level(): void
    {
        $classroom = Classroom::whereRelation('offering', 'code', 'DEMO-T10-CHAMADA')->sole();
        $parallel = $classroom->replicate();
        $parallel->fill(['code' => 'DEMO-PARALELA', 'name' => 'Turma Paralela Exemplo'])->save();
        $participants = [$this->professional('professor-a', 'secretary')->user, $this->professional('professor-b', 'secretary')->user];
        $this->enter($this->director);
        $otherLevel = Level::where('region_id', '<>', $this->unit->region_id)->firstOrFail();
        $this->post($this->url('store'), $this->payload(ResponsibilityArea::Teachers, $participants) + ['level_id' => $otherLevel->id])
            ->assertSessionHasErrors('level_id');
        $group = $this->create(ResponsibilityArea::Teachers, $participants, ['level_id' => $classroom->level_id, 'classrooms' => [$classroom->id]]);
        $this->approve($group);
        $anotherLevel = Level::where('region_id', $this->unit->region_id)->whereKeyNot($classroom->level_id)->firstOrFail();
        $this->postJson($this->url('store'), $this->payload(ResponsibilityArea::Teachers, [$participants[0]]) + ['level_id' => $classroom->level_id])
            ->assertUnprocessable()->assertJsonValidationErrors('members.0.user_id');
        $this->approve($this->create(ResponsibilityArea::Teachers, [$participants[0]], ['level_id' => $anotherLevel->id]));
        $anotherPair = [$this->professional('professor-c', 'secretary')->user, $this->professional('professor-d', 'secretary')->user];
        $waitingForClass = $this->create(ResponsibilityArea::Teachers, $anotherPair, ['level_id' => $classroom->level_id]);
        $this->approve($waitingForClass);
        $this->get($this->url('index', extra: ['level_filter' => $classroom->level_id]))->assertOk()
            ->assertSee($participants[0]->name.' e '.$participants[1]->name)->assertSee($anotherPair[0]->name.' e '.$anotherPair[1]->name);
        $this->assertSame(0, $waitingForClass->classrooms()->count());
        $coordinator = $this->professional('coordenador-exemplo', 'secretary')->user;
        $coordination = $this->create(ResponsibilityArea::Pedagogy, [$coordinator], ['classrooms' => [$classroom->id]]);
        $this->approve($coordination);
        $coordinationContext = $coordination->members()->sole()->assignments()->where('role', 'coordinator')->sole();
        $this->enter($coordinationContext);
        $this->get($this->url('index'))->assertOk()->assertSee($participants[0]->name.' e '.$participants[1]->name)
            ->assertDontSee($anotherPair[0]->name)->assertDontSee('Nova designação');
        $this->getJson($this->url('show', $waitingForClass))->assertNotFound();
        $grants = AccessAssignment::inEffect()->where('classroom_id', $classroom->id)->whereIn('user_id', collect($participants)->pluck('id'))->orderBy('id')->get();
        $this->assertCount(2, $grants);

        $event = CalendarEvent::where('public_id', AttendanceDemoSeeder::EVENT_KEY)->sole();
        $occurrence = $event->occurrences()->sole();
        $parameters = ['event' => $event->public_id, 'occurrence' => $occurrence->public_id, 'classroom' => $classroom->id, 'region' => $this->unit->region_id];
        $this->enter($grants[0]);
        $this->get(route('home.work'))->assertOk()->assertSee($event->title);
        $this->get(route('access.roster', $parallel->id))->assertNotFound();
        $this->post(route('calendar.attendance.store', $parameters))->assertRedirect()->assertSessionHasNoErrors();
        $list = $occurrence->attendanceLists()->sole();
        $rows = $list->marks()->get()->mapWithKeys(fn ($mark) => [$mark->id => ['status' => AttendanceStatus::Present->value, 'version' => $mark->version]])->all();
        $this->post(route('calendar.attendance.save', $parameters), ['rows' => $rows])->assertRedirect()->assertSessionHasNoErrors();
        $token = ['revision_token' => $list->revisionToken($list->marks()->get())];
        $this->enter($grants[1]);
        $this->get(route('home.work'))->assertOk()->assertSee($event->title)->assertSee('Em andamento');
        $this->post(route('calendar.attendance.close', $parameters), $token)->assertRedirect();
        $this->get(route('home.work'))->assertOk()->assertDontSee($event->title);
        $this->enter($grants[0]);
        $this->post(route('calendar.attendance.close', $parameters), $token)->assertRedirect();
        $this->get(route('home.work'))->assertOk()->assertDontSee($event->title);
        $this->assertSame($grants[1]->user_id, $list->fresh()->closed_by);
        $this->assertDatabaseCount('attendance_lists', 1);
        $this->assertDatabaseHas('audit_events', ['action' => AuditAction::AttendanceListClosed->value, 'actor_id' => $grants[1]->user_id]);

        $this->enter($this->director);
        $this->get($this->url('classrooms.edit', $group))->assertOk()->assertSee($parallel->name);
        $this->patch($this->url('classrooms.update', $group), ['classrooms' => [$parallel->id]])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(2, AccessAssignment::inEffect()->where('classroom_id', $parallel->id)->count());
        $this->enter($grants[0]);
        $this->getJson(route('home.work'))->assertForbidden();
    }

    public function test_couple_capacity_overlap_and_subsequent_composition_are_checked(): void
    {
        $first = $this->professional('pessoa-unica', 'secretary')->user;
        $second = $this->professional('segunda-pessoa', 'secretary')->user;
        $this->enter($this->director);
        $this->post($this->url('store'), $this->payload(ResponsibilityArea::Events, [$first, $first]))->assertSessionHasErrors('members.1.user_id');
        $fields = $this->payload(ResponsibilityArea::Events, [$first, $second]);
        $group = $this->create(ResponsibilityArea::Events, [$first, $second], payload: $fields);
        $this->create(ResponsibilityArea::Events, [$first, $second], payload: $fields);
        $this->assertDatabaseCount('unit_responsibilities', 1);
        $this->postJson($this->url('store'), $this->payload(ResponsibilityArea::Events, [$first]))
            ->assertUnprocessable()->assertJsonValidationErrors('members.0.user_id');
        $this->approve($group);
        $this->postJson($this->url('store'), $this->payload(ResponsibilityArea::Events, [$first]))
            ->assertUnprocessable()->assertJsonValidationErrors('members.0.user_id');
        $this->assertDatabaseCount('unit_responsibilities', 1);
        $this->post($this->url('end', $group), ['end_reason' => 'Continuidade individual fictícia'])->assertRedirect()->assertSessionHasNoErrors();
        $this->travel(1)->minutes();
        $continuation = $this->create(ResponsibilityArea::Events, [$first], [
            'previous_id' => $group->id, 'starts_at' => now()->setTimezone($this->unit->region->timezone)->format('Y-m-d\TH:i'),
        ]);
        $this->approve($continuation);
        $this->assertSame($group->id, $continuation->previous_id);
        $this->assertSame(1, AccessAssignment::inEffect()->where('role', 'unit_team')->count());
    }

    public function test_media_rejects_an_existing_designation_for_the_same_person_or_invited_email(): void
    {
        $this->enter($this->director);
        $member = $this->professional('pessoa-da-midia', 'secretary')->user;
        $otherAccount = $this->professional('outra-conta-da-midia', 'secretary')->user;
        $personId = User::where('demo_code', 'bruno')->sole()->person_id;
        $member->forceFill(['person_id' => $personId])->save();
        $otherAccount->forceFill(['person_id' => $personId])->save();

        $media = $this->create(ResponsibilityArea::Media, [['name' => $member->name, 'email' => $member->email]]);
        $this->postJson($this->url('store'), $this->payload(ResponsibilityArea::Media, [$otherAccount]))
            ->assertUnprocessable()->assertJsonValidationErrors('members.0.user_id');

        $newInvite = ['name' => 'Convite fictício de mídia', 'email' => 'convite-midia@example.invalid'];
        $otherMedia = $this->create(ResponsibilityArea::Media, [$newInvite]);
        $this->postJson($this->url('store'), $this->payload(ResponsibilityArea::Media, [['email' => strtoupper($newInvite['email'])] + $newInvite]))
            ->assertUnprocessable()->assertJsonValidationErrors('members.0.email');

        $this->accept($media->members()->sole()->invitation, $member);
        $this->approve($media);
        $this->postJson($this->url('store'), $this->payload(ResponsibilityArea::Media, [$otherAccount]))
            ->assertUnprocessable()->assertJsonValidationErrors('members.0.user_id')
            ->assertJsonFragment(['members.0.user_id' => ['Este integrante já tem uma designação de Marketing e Mídia neste núcleo para o período informado.']]);
        $this->accept($otherMedia->members()->sole()->invitation);
        $this->approve($otherMedia);
        $this->approve($this->create(ResponsibilityArea::Events, [$otherAccount]));

        $this->assertSame(2, UnitResponsibility::inEffect()->where('area', ResponsibilityArea::Media->value)->count());
        $this->assertDatabaseCount('unit_responsibilities', 3);
        $this->assertDatabaseCount('staff_invitations', 2);
    }

    public function test_other_units_and_family_cannot_find_or_change_responsibilities(): void
    {
        $this->enter($this->director);
        $member = $this->professional('equipe-reservada', 'secretary')->user;
        $record = $this->create(ResponsibilityArea::Assets, [$member]);
        $this->approve($record);
        $other = LocalUnit::where('code', 'PONTE')->sole();
        $this->enter($this->professional('direcao-da-ponte', 'local_director', $other));
        $this->get($this->url('index', extra: ['unit' => $other->id, 'search' => $member->name]))->assertOk()->assertDontSeeText($member->name);
        $this->getJson($this->url('show', $record, ['unit' => $other->id]))->assertNotFound();
        $this->postJson($this->url('end', $record), ['end_reason' => 'Encerramento fora do escopo'])->assertNotFound();

        $owner = User::where('demo_code', 'bruno')->sole();
        $link = GuardianLink::where('guardian_person_id', $owner->person_id)->firstOrFail();
        $this->actingAs($owner)->withSession([AccessControl::SESSION_KEY => (new AccessContext($owner->id, 'family', $link->id))->toArray()]);
        $this->getJson($this->url('index', extra: ['region' => null]))->assertForbidden();
    }

    public function test_professors_can_be_designated_to_a_sublevel_of_their_unit(): void
    {
        $member = $this->professional('professor-de-subnivel', 'secretary')->user;
        $this->enter($this->director);
        $parent = Level::forRegion($this->unit->region_id)->where('code', 'N4')->sole();
        $neighbor = LocalUnit::where('code', 'PONTE')->sole();
        $shared = [
            'region_id' => $parent->region_id, 'curriculum_edition_id' => $parent->curriculum_edition_id,
            'parent_level_id' => $parent->id, 'code' => '4.1', 'position' => 1, 'min_age' => 12, 'max_age' => 14,
        ];
        $local = Level::create(['local_unit_id' => $this->unit->id, 'name' => 'Subnível de ensaio'] + $shared);
        $outside = Level::create(['local_unit_id' => $neighbor->id, 'name' => 'Subnível do núcleo vizinho'] + $shared);
        $this->get($this->url('create'))->assertOk()->assertSee('4.1 · Subnível de ensaio')->assertDontSee($outside->name);
        $this->postJson($this->url('store'), $this->payload(ResponsibilityArea::Teachers, [$member]) + ['level_id' => $outside->id])
            ->assertUnprocessable()->assertJsonValidationErrors('level_id');

        $designation = $this->create(ResponsibilityArea::Teachers, [$member], ['level_id' => $local->id]);
        $this->approve($designation);
        $this->get($this->url('show', $designation))->assertOk()->assertSee('4.1 · Subnível de ensaio');
    }

    public function test_postgres_rejects_a_second_occupancy_and_an_incompatible_classroom(): void
    {
        $participant = $this->professional('integrante-sql', 'secretary')->user;
        $this->enter($this->director);
        $renewalStart = now($this->unit->region->timezone)->addMinutes(30)->format('Y-m-d\TH:i');
        $first = $this->create(ResponsibilityArea::Canteen, [$participant], ['ends_at' => $renewalStart]);
        $this->approve($first);
        $duplicate = $this->create(ResponsibilityArea::Canteen, [$participant], ['starts_at' => $renewalStart]);
        // Approved periods must still protect against duplicates saved before registration checked for them.
        $duplicate->update(['starts_at' => $first->starts_at]);
        $this->post($this->url('approve', $duplicate), ['reference' => 'DEMO-SOBREPOSICAO'])->assertSessionHasErrors('reference');
        try {
            DB::transaction(fn () => DB::update("UPDATE unit_responsibility_members SET duty_period = tstzrange(?, NULL, '[)')
                WHERE unit_responsibility_id = ?", [$first->starts_at->toIso8601String(), $duplicate->id]));
            $this->fail('O banco aceitou a sobreposição de uma designação da mesma pessoa.');
        } catch (QueryException $exception) {
            $this->assertSame('23P01', $exception->errorInfo[0]);
        }

        $classroom = Classroom::whereRelation('offering', 'code', 'DEMO-T10-CHAMADA')->sole();
        $differentLevel = Level::where('region_id', $this->unit->region_id)->whereKeyNot($classroom->level_id)->firstOrFail();
        $teacher = $this->create(ResponsibilityArea::Teachers, [$participant], ['level_id' => $differentLevel->id]);
        try {
            DB::transaction(fn () => $teacher->setClassrooms([$classroom->id]));
            $this->fail('O banco aceitou a lotação em uma turma de outro nível.');
        } catch (QueryException $exception) {
            $this->assertSame('23503', $exception->errorInfo[0]);
        }
    }

    private function professional(string $name, string $role, ?LocalUnit $unit = null): AccessAssignment
    {
        $unit ??= $this->unit;
        $user = User::create(['name' => 'Exemplo '.ucfirst($name), 'email' => $name.'@example.invalid', 'password' => Str::random(24)]);
        $user->forceFill(['is_active' => true, 'email_verified_at' => now(), 'mfa_confirmed_at' => now()])->save();
        $authority = User::where('demo_code', 'fabio')->sole();

        return AccessAssignment::create([
            'user_id' => $user->id, 'role' => $role, 'scope' => $role === 'regional_director' ? 'region' : 'unit',
            'region_id' => $unit->region_id, 'local_unit_id' => $role === 'regional_director' ? null : $unit->id,
            'starts_at' => now()->subDay(), 'status' => 'active', 'requested_by' => $authority->id, 'approved_by' => $authority->id,
            'approved_at' => now()->subDay(), 'decision_reference' => 'DEMO-RESPONSAVEIS', 'reason' => 'Atribuição fictícia de teste.',
        ]);
    }

    private function enter(AccessAssignment $assignment, bool $mfa = true): void
    {
        $user = $assignment->user;
        if (! $user->mfa_confirmed_at) {
            $user->forceFill(['mfa_confirmed_at' => now()])->save();
        }
        $this->actingAs($user)->withSession([
            AccountSession::KEY => ['user_id' => $user->id, 'version' => $user->auth_version, 'mfa' => $mfa, 'password_at' => now()->timestamp],
            AccessControl::SESSION_KEY => (new AccessContext($user->id, 'assignment', $assignment->id))->toArray(),
        ]);
    }

    private function url(string $action, ?UnitResponsibility $record = null, array $extra = []): string
    {
        return route('responsibilities.'.$action, $extra + array_filter([
            'unit' => $this->unit->id, 'region' => $this->unit->region_id, 'designation' => $record?->id,
        ]));
    }

    private function payload(ResponsibilityArea $area, array $members): array
    {
        return ['area' => $area->value, 'member_count' => count($members),
            'members' => array_map(fn ($member) => $member instanceof User ? ['user_id' => $member->id] : $member, $members),
            'starts_at' => now()->subHour()->setTimezone($this->unit->region->timezone)->format('Y-m-d\TH:i'), 'request_key' => (string) Str::uuid()];
    }

    private function create(ResponsibilityArea $area, array $members, array $extra = [], ?array $payload = null): UnitResponsibility
    {
        $fields = $extra + ($payload ?? $this->payload($area, $members));
        $this->post($this->url('store'), $fields)->assertRedirect()->assertSessionHasNoErrors();

        return UnitResponsibility::where('request_key', $fields['request_key'])->sole();
    }

    private function approve(UnitResponsibility $record, array $extra = []): void
    {
        $this->post($this->url('approve', $record), $extra + ['reference' => 'DEMO-NOMEACAO-EQUIPE'])->assertRedirect()->assertSessionHasNoErrors();
    }

    private function accept(StaffInvitation $invite, ?User $user = null): User
    {
        $mailbox = app(LocalAccountMailbox::class);
        app(StaffInvitations::class)->accept($user, $mailbox->token($invite->link), $this->unit->code, $user ? null : Str::random(24));
        $newUser = $invite->fresh()->assignment->user;
        if (! $newUser->hasVerifiedEmail()) {
            $verification = AccountLink::available()->where('purpose', LinkPurpose::Verification)->where('user_id', $newUser->id)->sole();
            app(AccountLinks::class)->verify($mailbox->token($verification));
        }

        return $newUser->fresh();
    }
}
