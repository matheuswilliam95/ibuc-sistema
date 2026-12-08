<?php

namespace Tests\Feature;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Models\AccessAssignment;
use App\Models\CollaboratorProfile;
use App\Models\GuardianLink;
use App\Models\Person;
use App\Models\StudentProfile;
use App\Models\User;
use Database\Seeders\ProfilesDemoSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\PostgresTestCase;

class ProfileTest extends PostgresTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-08T12:00:00-03:00')->utc());
        config(['structure.demo_enabled' => true, 'accounts.demo_enabled' => true]);
        $this->seed(ProfilesDemoSeeder::class);
    }

    public function test_directory_routes_are_separate_and_require_the_active_scope(): void
    {
        $this->get('/perfis/alunos')->assertRedirect(route('access.demo'));
        $this->enter('eva');
        $this->get('/perfis/alunos?q=Lia')->assertOk()->assertSee('Lia Exemplo')->assertDontSee('Ana Exemplo')->assertDontSee('Vila Exemplo');
        $this->get('/perfis/colaboradores?q=Ana')->assertOk()->assertSee('Ana Exemplo')->assertDontSee('Lia Exemplo')->assertDontSee('(00) 00000-0003');
        $this->get('/perfis/alunos/'.$this->person('nina')->id)->assertNotFound();
        $this->get('/perfis/colaboradores/'.$this->assignment('fabio')->id)->assertNotFound();
        $this->get('/perfis/alunos?region=999999')->assertNotFound();
        $this->enter('fabio');
        $this->get('/perfis/alunos')->assertForbidden();
        $this->get('/perfis/colaboradores')->assertOk()->assertDontSee('Ana Exemplo');
    }

    public function test_basic_profile_and_classroom_roster_contain_only_operational_data(): void
    {
        $this->enter('ana');
        $lia = $this->person('lia');
        $this->get('/pessoas/'.$lia->id)->assertOk()->assertSee('Perfil do aluno')->assertSee('Sementes')
            ->assertDontSee('19/08/2021')->assertDontSee('Vila Exemplo')->assertDontSee('Bruno Exemplo')->assertDontSee('Telefone');
        $this->get('/perfis/alunos/'.$lia->id.'/editar')->assertForbidden();
        $this->patch('/perfis/alunos/'.$lia->id, ['birth_date' => '2020-01-01'])->assertForbidden();
        $this->get('/estrutura/turmas/'.$this->assignment('ana')->classroom_id.'/alunos')->assertOk()
            ->assertSee('Lia Exemplo')->assertDontSee('Vila Exemplo')->assertDontSee('00000-0001');
    }

    public function test_secretary_sees_two_guardians_and_the_family_sees_only_its_contact(): void
    {
        $lia = $this->person('lia');
        $this->enter('eva');
        $this->get('/perfis/alunos/'.$lia->id)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('19/08/2021')->assertSee('5 anos')->assertSee('Vila Exemplo')->assertSee('Bruno Exemplo')->assertSee('Célia Exemplo');
        $this->enter('bruno', 'lia');
        $this->get('/perfis/alunos/'.$lia->id)->assertOk()->assertSee('(00) 00000-0001')->assertDontSee('Célia Exemplo')->assertDontSee('(00) 00000-0002');
        $this->get('/perfis/colaboradores')->assertForbidden();
        $this->get('/perfis/alunos/'.$this->person('lucas')->id)->assertNotFound();
    }

    public function test_secretary_corrects_the_profile_with_one_responsible_and_private_storage(): void
    {
        $lia = $this->person('lia');
        $contact = GuardianLink::where('dependent_person_id', $lia->id)->whereRelation('guardian', 'reference', 'DEMO-T07-bruno')->firstOrFail();
        GuardianLink::where('dependent_person_id', $lia->id)->whereKeyNot($contact->id)->update(['ends_at' => now()]);
        $this->enter('eva');
        $target = '/perfis/alunos/'.$lia->id;
        $this->get($target.'/editar?q=Lia&page=1')->assertOk()->assertSee('Telefone de Bruno Exemplo')->assertDontSee('Célia Exemplo');
        $fields = ['birth_date' => '2020-12-08', 'city' => 'Cidade Fictícia', 'state' => 'MG', 'phones' => [$contact->id => '(00) 00000-0011']];
        $this->patch($target, $fields + ['religion' => 'EXEMPLO-RESTRITO', 'unit_id' => 99999])->assertRedirect();
        $this->get($target)->assertOk()->assertSee('6 anos')->assertSee('Cidade Fictícia')->assertSee('(00) 00000-0011')->assertDontSee('EXEMPLO-RESTRITO');
        $profile = StudentProfile::where('person_id', $lia->id)->sole();
        $this->assertNotSame('2020-12-08', DB::table('student_profiles')->where('id', $profile->id)->value('birth_date'));
        $this->assertNotSame('(00) 00000-0011', DB::table('student_guardian_contacts')->where('guardian_link_id', $contact->id)->value('phone'));
    }

    public function test_invalid_date_and_another_childs_contact_cannot_change_student_profile(): void
    {
        $lia = $this->person('lia');
        $external = GuardianLink::where('dependent_person_id', $this->person('lucas')->id)->firstOrFail();
        $this->enter('eva');
        $target = '/perfis/alunos/'.$lia->id;
        $this->patch($target, ['birth_date' => '2090-02-15'])->assertSessionHasErrors('birth_date');
        $this->patch($target, ['birth_date' => '2021-12-03', 'phones' => [$external->id => '(00) 00000-0011']])->assertSessionHasErrors('phones');
        $this->assertSame('2021-08-19', StudentProfile::where('person_id', $lia->id)->value('birth_date'));
    }

    public function test_collaborator_can_edit_contact_but_cannot_change_scope_or_function(): void
    {
        $assignment = $this->assignment('ana');
        $url = '/perfis/colaboradores/'.$assignment->id;
        $this->enter('ana');
        $this->get($url)->assertOk()->assertSee('Sementes')->assertSee('Núcleo Jardim')->assertSee('(00) 00000-0003');
        $this->patch($url, ['preferred_name' => 'Ana Fictícia', 'phone' => '(00) 00000-0009', 'role' => 'global_admin'])->assertRedirect();
        $this->assertSame('teacher', $assignment->fresh()->role);
        $this->assertSame('Ana Fictícia', CollaboratorProfile::where('access_assignment_id', $assignment->id)->firstOrFail()->preferred_name);
        $this->enter('dora');
        $this->get($url)->assertOk()->assertSee('Sementes')->assertDontSee('(00) 00000-0009');
        $this->get($url.'/editar')->assertForbidden();
        $this->enter('eva');
        $this->get($url)->assertOk()->assertSee('(00) 00000-0009');
    }

    public function test_revoked_assignment_hides_collaborator_and_denies_direct_edit(): void
    {
        $assignment = $this->assignment('ana');
        $this->enter('eva');
        $url = '/perfis/colaboradores/'.$assignment->id;
        $this->get($url)->assertOk();
        $assignment->update(['ends_at' => now()]);
        $this->get('/perfis/colaboradores')->assertOk()->assertDontSee('Ana Exemplo');
        $this->get($url)->assertNotFound();
        $this->patch($url, ['phone' => '(00) 00000-0004'])->assertNotFound();
    }

    private function person(string $code): Person
    {
        return Person::where('reference', 'DEMO-T07-'.$code)->firstOrFail();
    }

    private function assignment(string $code): AccessAssignment
    {
        return AccessAssignment::whereRelation('user', 'demo_code', $code)->firstOrFail();
    }

    private function enter(string $code, ?string $dependent = null): void
    {
        $user = User::where('demo_code', $code)->firstOrFail();
        $id = $dependent ? GuardianLink::where('guardian_person_id', $user->person_id)
            ->where('dependent_person_id', $this->person($dependent)->id)->firstOrFail()->id : $this->assignment($code)->id;
        $this->actingAs($user)->withSession([AccessControl::SESSION_KEY => (new AccessContext($user->id, $dependent ? 'family' : 'assignment', $id))->toArray()]);
    }
}
