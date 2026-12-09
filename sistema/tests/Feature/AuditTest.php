<?php

namespace Tests\Feature;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Access\AssignmentManager;
use App\Audit\AuditAction;
use App\Audit\AuditResult;
use App\Audit\AuditTrail;
use App\Models\AccessAssignment;
use App\Models\Person;
use Database\Seeders\AccessDemoSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\PostgresTestCase;

class AuditTest extends PostgresTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-08T10:03:09.123456-03:00'));
        config(['structure.demo_enabled' => true, 'accounts.demo_enabled' => true]);
        $this->seed(AccessDemoSeeder::class);
    }

    private function assignment(string $account): AccessAssignment
    {
        return AccessAssignment::whereRelation('user', 'demo_code', $account)->sole();
    }

    private function context(AccessAssignment $assignment): AccessContext
    {
        return new AccessContext($assignment->user_id, 'assignment', $assignment->id);
    }

    public function test_revoke_records_the_valid_actor_resource_scope_and_instant_once(): void
    {
        $director = $this->assignment('dora');
        $teacher = $this->assignment('ana');
        $this->actingAs($director->user)->withSession([AccessControl::SESSION_KEY => $this->context($director)->toArray()]);
        $url = route('access.revoke', $teacher->id);
        $this->post($url)->assertRedirect();
        $this->post($url)->assertRedirect();

        $audit = DB::table('audit_events')->where('action', AuditAction::AssignmentRevoked->value)->sole();
        $this->assertSame($director->user_id, $audit->actor_id);
        $this->assertSame($director->id, $audit->context_id);
        $this->assertSame('assignment', $audit->context_kind);
        $this->assertSame($teacher->id, $audit->resource_id);
        $this->assertSame($teacher->region_id, $audit->region_id);
        $this->assertSame($teacher->local_unit_id, $audit->local_unit_id);
        $this->assertSame($teacher->classroom_id, $audit->classroom_id);
        $this->assertSame(AuditResult::Succeeded->value, $audit->result);
        $this->assertSame('2026-12-08T13:03:09.123456Z', Carbon::parse($audit->occurred_at)->toISOString());
        $this->assertSame('revoked', $teacher->refresh()->status);
    }

    public function test_a_denied_profile_read_logs_only_the_actors_own_scope(): void
    {
        $teacher = $this->assignment('ana');
        $this->actingAs($teacher->user)->withSession([AccessControl::SESSION_KEY => $this->context($teacher)->toArray()]);
        $outside = Person::where('reference', 'DEMO-T07-nina')->sole();
        $inside = Person::where('reference', 'DEMO-T07-lia')->sole();
        $this->get(route('profiles.students.show', ['person' => $outside->id]))->assertNotFound();
        $this->get(route('profiles.students.show', ['person' => $inside->id]))->assertOk();

        $scope = ['actor_id' => $teacher->user_id, 'context_id' => $teacher->id, 'region_id' => $teacher->region_id,
            'local_unit_id' => $teacher->local_unit_id, 'classroom_id' => $teacher->classroom_id, 'action' => AuditAction::StudentProfileViewed->value];
        $this->assertDatabaseHas('audit_events', $scope + ['result' => AuditResult::Denied->value, 'resource_id' => null]);
        $this->assertDatabaseHas('audit_events', $scope + ['result' => AuditResult::Succeeded->value, 'resource_id' => $inside->id]);
        $this->assertDatabaseMissing('audit_events', $scope + ['resource_id' => $outside->id]);
    }

    public function test_invalid_login_does_not_log_submitted_credentials_or_infer_an_actor(): void
    {
        $this->post(route('accounts.authenticate'), ['email' => 'ficticio@example.invalid', 'password' => 'senha ficticia rejeitada'])
            ->assertSessionHasErrors('email');
        $audit = DB::table('audit_events')->where('action', AuditAction::Login->value)->sole();
        $this->assertSame(AuditResult::Invalid->value, $audit->result);
        $this->assertNull($audit->actor_id);
        $this->assertNull($audit->resource_id);
        $this->assertNull($audit->context_id);
        $this->assertSame(['id', 'actor_id', 'context_kind', 'context_id', 'region_id', 'local_unit_id', 'classroom_id',
            'action', 'resource_id', 'result', 'occurred_at'], array_keys((array) $audit));
    }

    public function test_an_audit_insert_failure_rolls_back_the_revocation(): void
    {
        $teacher = $this->assignment('ana');
        $director = $this->assignment('dora');
        DB::statement("ALTER TABLE audit_events ADD CONSTRAINT test_reject_audit CHECK (action <> 'assignment.revoke')");
        try {
            app(AssignmentManager::class)->revoke($director->user, $this->context($director), $teacher->id);
            $this->fail('A revogação foi concluída sem trilha.');
        } catch (QueryException $exception) {
            $this->assertSame('23514', $exception->getCode());
        }
        $this->assertSame('active', $teacher->refresh()->status);
        $this->assertNull($teacher->revoked_at);
        $this->assertDatabaseMissing('audit_events', ['action' => AuditAction::AssignmentRevoked->value]);
    }

    public function test_postgres_prevents_editing_or_removing_records(): void
    {
        AuditTrail::record(AuditAction::Login, null, result: AuditResult::Denied);
        foreach (['UPDATE audit_events SET actor_id = 1', 'DELETE FROM audit_events', 'TRUNCATE audit_events'] as $sql) {
            try {
                DB::transaction(fn () => DB::statement($sql));
                $this->fail('O PostgreSQL permitiu alterar a trilha.');
            } catch (QueryException $exception) {
                $this->assertSame('55000', $exception->getCode());
            }
        }
        $this->assertDatabaseCount('audit_events', 1);
        $this->assertDatabaseHas('audit_events', ['actor_id' => null, 'action' => AuditAction::Login->value]);
    }
}
