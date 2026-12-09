<?php

namespace Tests\Feature;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Accounts\AccountSession;
use App\Calendar\RegistrationStatus;
use App\Models\AccessAssignment;
use App\Models\CalendarEvent;
use App\Models\CalendarOccurrence;
use App\Models\EventRegistration;
use App\Models\EventRegistrationDelegation;
use App\Models\GuardianLink;
use App\Models\User;
use Database\Seeders\AccessDemoSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Process\Process;
use Tests\PostgresTestCase;

class EventRegistrationTest extends PostgresTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-09T09:00:00-03:00'));
        config(['structure.demo_enabled' => true, 'accounts.demo_enabled' => true]);
        $this->seed(AccessDemoSeeder::class);
        GuardianLink::whereRelation('guardian', 'reference', 'like', 'DEMO-T07-%')->update(['can_enroll' => true]);
    }

    private function staff(string $code): AccessAssignment
    {
        $assignment = AccessAssignment::whereRelation('user', 'demo_code', $code)->sole();
        $this->enter($assignment->user, 'assignment', $assignment->id);

        return $assignment;
    }

    private function family(string $child, string $guardian = 'bruno'): GuardianLink
    {
        $actor = User::where('demo_code', $guardian)->sole();
        $link = GuardianLink::where('guardian_person_id', $actor->person_id)
            ->whereRelation('dependent', 'reference', 'DEMO-T07-'.$child)->sole();
        $this->enter($actor, 'family', $link->id);

        return $link;
    }

    private function enter(User $actor, string $kind, int $id): void
    {
        $this->actingAs($actor)->withSession([AccessControl::SESSION_KEY => (new AccessContext($actor->id, $kind, $id))->toArray()]);
    }

    private function event(string $author = 'renata', array $overrides = []): CalendarEvent
    {
        $assignment = $this->staff($author);
        $scope = match ($assignment->scope) {
            'global' => 'global',
            'classroom' => 'classroom:'.$assignment->classroom_id,
            default => 'region:'.$assignment->region_id,
        };
        $fields = $overrides + ['request_key' => (string) Str::uuid(), 'origin_scope' => $scope,
            'title' => 'Inscrições do encontro fictício', 'audience' => 'community', 'mandatory' => '0', 'timezone' => 'America/Sao_Paulo',
            'starts_at' => '2026-12-15T09:00', 'ends_at' => '2026-12-15T10:00'];
        $this->post(route('calendar.store'), $fields)->assertRedirect()->assertSessionHasNoErrors();

        return CalendarEvent::where('public_id', $fields['request_key'])->sole();
    }

    private function configure(CalendarOccurrence $date, array $overrides = []): void
    {
        $this->post($this->url($date, 'update'), $this->windowFields($date, $overrides))->assertRedirect()->assertSessionHasNoErrors();
    }

    private function windowFields(CalendarOccurrence $date, array $overrides = []): array
    {
        return $overrides + ['capacity' => 1, 'opens_at' => '2026-12-08T09:00',
            'closes_at' => $date->starts_at->setTimezone($date->event->timezone)->format('Y-m-d\TH:i')];
    }

    private function parameters(CalendarOccurrence $date): array
    {
        return ['event' => $date->event->public_id, 'occurrence' => $date->public_id];
    }

    private function url(CalendarOccurrence $date, string $action, array $filters = []): string
    {
        return route('calendar.registrations.'.$action, $this->parameters($date) + $filters);
    }

    private function register(CalendarOccurrence $date, array $overrides = []): TestResponse
    {
        $context = session(AccessControl::SESSION_KEY);
        $key = implode(':', [$context['user_id'], $context['kind'], $context['id']]);

        return $this->post($this->url($date, 'store'), $overrides + ['occurrence_version' => 0, 'registration_context' => hash('sha256', $key)]);
    }

    public function test_family_form_reuses_the_selected_dependent_and_keeps_one_registration_per_date(): void
    {
        $event = $this->event(overrides: ['frequency' => 'weekly', 'occurrence_count' => 2]);
        [$first, $second] = $event->occurrences()->orderBy('position')->get()->all();
        $this->configure($first);
        $this->configure($second);
        $link = $this->family('lia');
        $this->get(route('calendar.occurrences.show', $this->parameters($first)))->assertOk()->assertSee('Fazer inscrição')
            ->assertSee($this->url($first, 'create'));
        $this->get($this->url($first, 'create'))->assertOk()->assertSee('Lia Exemplo')->assertSee('Confirme o participante e a data');
        $shownContext = hash('sha256', session(AccessControl::SESSION_KEY.'.user_id').':family:'.$link->id);
        $this->family('lucas');
        $this->register($first, ['registration_context' => $shownContext])->assertStatus(409);
        $this->assertDatabaseCount('event_registrations', 0);
        $this->family('lia');
        $this->register($first, ['dependent_person_id' => 99999, 'status' => 'waiting'])
            ->assertRedirect(route('calendar.registrations.index'));
        $this->register($first)->assertRedirect();
        $entry = $first->registrations()->sole();
        $this->assertSame($link->dependent_person_id, $entry->dependent_person_id);
        $this->assertSame($link->id, $entry->guardian_link_id);
        $this->assertSame(RegistrationStatus::Confirmed, $entry->status);
        $this->assertNull($entry->delegation_id);
        $this->register($second)->assertRedirect();
        $this->assertDatabaseCount('event_registrations', 2);
        $this->get(route('calendar.registrations.index'))->assertOk()->assertSee('15/12/2026 às 09:00')->assertSee('22/12/2026 às 09:00');
        $this->family('lucas');
        $this->get(route('calendar.registrations.index'))->assertOk()->assertDontSee($event->title);
    }

    public function test_configuration_and_submission_respect_the_opening_and_exclusive_closing_times(): void
    {
        $date = $this->event()->occurrences()->sole();
        $this->post($this->url($date, 'update'), $this->windowFields($date, ['closes_at' => '2026-12-16T09:00']))
            ->assertSessionHasErrors('closes_at');
        $this->configure($date, ['opens_at' => '2026-12-09T10:00', 'closes_at' => '2026-12-09T11:00']);
        $this->family('lia');
        $this->get($this->url($date, 'create'))->assertOk()->assertSee('Inscrições fora do período')->assertDontSee('Confirmar inscrição');
        $this->register($date)->assertStatus(409);
        $this->travelTo(Carbon::parse('2026-12-09T10:00:00-03:00'));
        $this->register($date)->assertRedirect()->assertSessionHasNoErrors();
        $this->family('lucas');
        $this->travelTo(Carbon::parse('2026-12-09T11:00:00-03:00'));
        $this->register($date)->assertStatus(409);
        $this->assertDatabaseCount('event_registrations', 1);
    }

    public function test_scope_controls_configuration_eligible_classrooms_and_actual_representation(): void
    {
        $date = $this->event('ana')->occurrences()->sole();
        $this->configure($date);
        $this->staff('renata');
        $this->post($this->url($date, 'update'), $this->windowFields($date))->assertNotFound();
        $outside = $this->family('lucas');
        $outsideClassroom = $outside->dependent->classroomIdsAt(now())->value('classroom_id');
        $this->get($this->url($date, 'create'))->assertNotFound();
        $inside = $this->family('lia');
        $this->register($date, ['classroom_id' => $outsideClassroom])->assertNotFound();
        $inside->update(['can_enroll' => false]);
        $this->get($this->url($date, 'create'))->assertForbidden();
        $this->register($date)->assertForbidden();
        $this->get(route('calendar.registrations.index'))->assertOk();
        $this->assertDatabaseCount('event_registrations', 0);
    }

    public function test_waiting_is_per_occurrence_and_opening_a_vacancy_promotes_the_oldest_waiter(): void
    {
        $date = $this->event()->occurrences()->sole();
        $this->configure($date);
        $this->family('lia');
        $this->register($date)->assertRedirect();
        $lucas = $this->family('lucas');
        $this->register($date)->assertRedirect()->assertSessionHas('status', 'Na lista de espera.');
        $second = $this->family('lucas', 'ana');
        $this->register($date)->assertRedirect()->assertSessionHas('status', 'Na lista de espera.');
        $entry = $date->registrations()->where('dependent_person_id', $second->dependent_person_id)->sole();
        $this->assertSame($lucas->id, $entry->guardian_link_id);
        $this->assertNull($entry->confirmed_at);
        $this->staff('renata');
        $this->get($this->url($date, 'roster', ['from' => 'publication']))->assertOk()->assertSee('Lia Exemplo')->assertSee('Lucas Exemplo');
        $this->configure($date, ['capacity' => 2]);
        $this->assertSame(RegistrationStatus::Confirmed, $entry->fresh()->status);
        $this->assertNotNull($entry->fresh()->confirmed_at);
        $this->post($this->url($date, 'update'), $this->windowFields($date))->assertSessionHasErrors('capacity');
        $this->assertSame(2, $date->fresh()->registrationWindow->capacity);
        $this->assertDatabaseCount('event_registrations', 2);
    }

    public function test_cancelled_occurrence_closes_existing_confirmations_and_queue_and_preserves_the_next_date(): void
    {
        $event = $this->event(overrides: ['frequency' => 'weekly', 'occurrence_count' => 2]);
        [$first, $next] = $event->occurrences()->orderBy('position')->get()->all();
        $this->configure($first);
        $this->configure($next);
        $this->family('lia');
        $this->register($first)->assertRedirect();
        $this->family('lucas');
        $this->register($first)->assertRedirect();
        $this->register($next)->assertRedirect();
        $this->staff('renata');
        $this->post(route('calendar.occurrences.cancel.store', $this->parameters($first)), [
            'request_key' => (string) Str::uuid(), 'revision' => 0, 'reason' => 'Mudança fictícia de disponibilidade.',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(2, $first->registrations()->where('status', RegistrationStatus::Cancelled)->whereNotNull('cancelled_at')->count());
        $this->assertSame(1, $first->registrations()->whereNotNull('confirmed_at')->count());
        $this->assertSame(RegistrationStatus::Confirmed, $next->registrations()->sole()->status);
        $this->get($this->url($first, 'roster'))->assertOk()->assertSee('Ocorrência cancelada');
        $this->family('lia');
        $this->get(route('calendar.registrations.index'))->assertOk()->assertSee('Cancelada pelo evento');
        $this->register($next)->assertRedirect()->assertSessionHas('status', 'Na lista de espera.');
    }

    public function test_rescheduling_requires_reopening_the_form_and_caps_the_registration_deadline_at_the_new_start(): void
    {
        $date = $this->event()->occurrences()->sole();
        $this->configure($date);
        $this->post(route('calendar.occurrences.update', $this->parameters($date)), [
            'request_key' => (string) Str::uuid(), 'revision' => 0, 'scope' => 'one', 'title' => 'Data antecipada',
            'starts_at' => '2026-12-10T09:00', 'ends_at' => '2026-12-10T10:00',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->family('lia');
        $current = $date->fresh();
        $this->register($date)->assertStatus(409);
        $this->get($this->url($date, 'create'))->assertOk()->assertSee('10/12/2026 às 09:00');
        $this->travelTo(Carbon::parse('2026-12-10T09:00:00-03:00'));
        $this->register($date, ['occurrence_version' => $current->revision_id])->assertStatus(409);
        $this->assertDatabaseCount('event_registrations', 0);
    }

    public function test_global_roster_has_only_totals_and_other_staff_only_see_their_current_scope(): void
    {
        $date = $this->event('fabio')->occurrences()->sole();
        $this->configure($date);
        foreach (['lia', 'lucas'] as $dependent) {
            $this->family($dependent);
            $this->register($date)->assertRedirect();
        }
        $this->staff('fabio');
        $summary = $this->get($this->url($date, 'roster'))->assertOk()->assertDontSee('Lia Exemplo')->assertDontSee('Lucas Exemplo');
        $this->assertSame(1, $summary->viewData('counts')->get('confirmed'));
        $this->assertNull($summary->viewData('registrations'));
        $this->staff('ana');
        $teacher = $this->get($this->url($date, 'roster'))->assertOk()->assertSee('Lia Exemplo')->assertDontSee('Lucas Exemplo');
        $this->assertNull($teacher->viewData('counts')->get('waiting'));
        $this->family('lia');
        $this->get($this->url($date, 'roster'))->assertForbidden();
    }

    public function test_self_registration_requires_an_enabled_current_delegation_for_the_same_person_and_date(): void
    {
        $event = $this->event(overrides: ['frequency' => 'weekly', 'occurrence_count' => 2]);
        [$date, $sibling] = $event->occurrences()->orderBy('position')->get()->all();
        $this->configure($date);
        $this->configure($sibling);
        $link = $this->family('lia');
        $delegate = User::factory()->create();
        $delegate->forceFill(['person_id' => $link->dependent_person_id, 'is_active' => true])->save();
        $delegate->refresh();
        $grant = EventRegistrationDelegation::create([
            'public_id' => (string) Str::uuid(), 'occurrence_id' => $date->id, 'guardian_link_id' => $link->id,
            'dependent_person_id' => $link->dependent_person_id, 'delegate_user_id' => $delegate->id,
            'starts_at' => now()->subDay(), 'ends_at' => now()->addHour(),
        ]);
        $this->actingAs($delegate)->withSession([AccessControl::SESSION_KEY => null, AccountSession::KEY => [
            'user_id' => $delegate->id, 'version' => $delegate->auth_version, 'password_at' => now()->timestamp, 'mfa' => false,
        ]]);
        $parameters = ['delegation' => $grant->public_id];
        $form = ['occurrence_version' => 0];
        $this->post($this->url($date, 'delegated.store', $parameters), $form)->assertForbidden();
        config(['calendar.delegated_registration_enabled' => true]);
        $this->post($this->url($date, 'delegated.store', ['delegation' => (string) Str::uuid()]), $form)->assertForbidden();
        $this->post($this->url($sibling, 'delegated.store', $parameters), $form)->assertForbidden();
        $link->update(['can_enroll' => false]);
        $this->post($this->url($date, 'delegated.store', $parameters), $form)->assertForbidden();
        $link->update(['can_enroll' => true]);
        $this->get($this->url($date, 'delegated.create', $parameters))->assertOk()->assertSee('Lia Exemplo');
        $this->post($this->url($date, 'delegated.store', $parameters), $form)->assertRedirect()->assertSessionHasNoErrors();
        $signed = EventRegistration::sole();
        $this->assertSame($delegate->id, $signed->submitted_by);
        $this->assertSame($grant->id, $signed->delegation_id);
        $this->assertSame($link->dependent_person_id, $signed->dependent_person_id);
        $this->travel(2)->hours();
        $this->post($this->url($date, 'delegated.store', $parameters), $form)->assertForbidden();
    }

    public function test_two_transactions_competing_for_the_last_seat_get_one_confirmation_and_one_waiter(): void
    {
        $schema = 't20_race_'.Str::lower(Str::random(12));
        $original = DB::getDefaultConnection();
        config(['database.connections.registration_race' => array_replace(config("database.connections.$original"), ['search_path' => $schema])]);
        $database = DB::connection('registration_race');
        $database->statement('CREATE SCHEMA "'.$schema.'"');
        $workers = [];

        try {
            DB::setDefaultConnection('registration_race');
            $this->artisan('migrate', ['--database' => 'registration_race', '--force' => true])->assertExitCode(0);
            $this->seed(AccessDemoSeeder::class);
            GuardianLink::whereRelation('guardian', 'reference', 'DEMO-T07-bruno')->update(['can_enroll' => true]);
            $date = $this->event()->occurrences()->sole();
            $this->configure($date);
            $actor = User::where('demo_code', 'bruno')->sole();
            $links = GuardianLink::where('guardian_person_id', $actor->person_id)->orderBy('id')->get();
            $this->assertCount(2, $links);

            $database->beginTransaction();
            CalendarEvent::whereKey($date->event_id)->lockForUpdate()->firstOrFail();
            foreach ($links as $i => $link) {
                $workers[] = $worker = new Process([PHP_BINARY, base_path('tests/Support/register-event-seat.php'),
                    $schema, $date->event->public_id, $date->public_id, (string) $actor->id, (string) $link->id, $schema.'_'.$i],
                    base_path(), timeout: 55);
                $worker->start();
            }

            $until = microtime(true) + 35;
            do {
                $database->selectOne('SELECT pg_stat_clear_snapshot()');
                $waiting = $database->selectOne("SELECT count(*) AS total FROM pg_stat_activity
                    WHERE application_name IN (?, ?) AND wait_event_type = 'Lock'
                    AND query LIKE '%calendar_events%for update%'", [$schema.'_0', $schema.'_1'])->total;
                if ($waiting === 2 || ! $workers[0]->isRunning() || ! $workers[1]->isRunning()) {
                    break;
                }
                usleep(100_000);
            } while (microtime(true) < $until);
            $this->assertSame(2, $waiting, 'As duas conexões devem disputar o bloqueio da mesma data.');
            $database->commit();

            $statuses = [];
            foreach ($workers as $worker) {
                $this->assertSame(0, $worker->wait(), $worker->getErrorOutput().$worker->getOutput());
                $statuses[] = trim($worker->getOutput());
            }
            $this->assertEqualsCanonicalizing(['confirmed', 'waiting'], $statuses);
            $this->assertEqualsCanonicalizing(['confirmed', 'waiting'], $date->registrations()->toBase()->pluck('status')->all());
        } finally {
            if ($database->transactionLevel() > 0) {
                $database->rollBack();
            }
            foreach ($workers as $worker) {
                $worker->stop(1);
            }
            DB::setDefaultConnection($original);
            $database->statement('DROP SCHEMA "'.$schema.'" CASCADE');
            DB::purge('registration_race');
        }
    }
}
