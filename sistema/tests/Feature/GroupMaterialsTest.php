<?php

namespace Tests\Feature;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Announcements\AnnouncementKind;
use App\Audit\AuditAction;
use App\Library\LibraryDownloads;
use App\Models\AccessAssignment;
use App\Models\Announcement;
use App\Models\Classroom;
use App\Models\GuardianLink;
use App\Models\PrivateFile;
use App\Models\User;
use Database\Seeders\AccessDemoSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\PostgresTestCase;

class GroupMaterialsTest extends PostgresTestCase
{
    private const PDF = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Kids [] /Count 0 >>\nendobj\nxref\n0 3\n0000000000 65535 f \n0000000009 00000 n \n0000000058 00000 n \ntrailer\n<< /Size 3 /Root 1 0 R >>\nstartxref\n110\n%%EOF\n";

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/sNwAAAAASUVORK5CYII=';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-10T09:00:00-03:00'));
        config(['structure.demo_enabled' => true, 'accounts.demo_enabled' => true]);
        $this->seed(AccessDemoSeeder::class);
        Storage::fake('library');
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

    private function family(string $child): AccessContext
    {
        $parent = User::where('demo_code', 'bruno')->sole();
        $link = GuardianLink::where('guardian_person_id', $parent->person_id)
            ->whereRelation('dependent', 'reference', 'DEMO-T07-'.$child)->sole();
        $context = new AccessContext($parent->id, 'family', $link->id);
        $this->actingAs($parent)->withSession([AccessControl::SESSION_KEY => $context->toArray()]);

        return $context;
    }

    private function upload(string $scope, string $title, string $audience, bool $image = false): TestResponse
    {
        $file = $image ? UploadedFile::fake()->createWithContent('amostra.png', base64_decode(self::PNG))
            : UploadedFile::fake()->createWithContent('amostra.pdf', self::PDF);

        return $this->post(route('library.store'), ['scope' => $scope, 'title' => $title, 'audience' => $audience,
            'upload_key' => (string) Str::uuid(), 'file' => $file]);
    }

    private function material(string $scope, string $title, string $audience = 'community', bool $image = false): PrivateFile
    {
        $this->upload($scope, $title, $audience, $image)->assertSessionHasNoErrors()->assertRedirect();

        return PrivateFile::where('title', $title)->sole();
    }

    private function fields(array $attachments, array $overrides = []): array
    {
        return $overrides + ['kind' => 'guidance', 'title' => 'Roteiro do encontro fictício', 'body' => 'Traga o caderno verde na próxima aula.',
            'priority' => 'info', 'audience' => 'community', 'targets' => ['classroom:'.$this->assignment('ana')->classroom_id],
            'attachments' => array_map(fn (PrivateFile $file) => $file->public_id, $attachments)];
    }

    private function review(array $fields, ?Announcement $notice = null): TestResponse
    {
        $route = $notice ? route('announcements.revise.review', [$notice->public_id, $notice->currentVersion->number]) : route('announcements.review');
        $location = $this->post($route, $fields)->assertSessionHasNoErrors()->assertRedirect()->headers->get('Location');

        return $this->get($location)->assertOk();
    }

    private function confirm(TestResponse $preview): TestResponse
    {
        return $this->post(route('announcements.publish', $preview->viewData('draft')), ['reviewed_audience' => $preview->viewData('fingerprint')]);
    }

    private function detail(Announcement $notice, int $version = 1): TestResponse
    {
        return $this->get(route('announcements.show', [$notice->public_id, $version]));
    }

    public function test_acervo_inherits_regional_and_unit_pdfs_in_context_and_filters_the_audience(): void
    {
        $director = $this->assignment('renata');
        $teacher = $this->assignment('ana');
        $this->enter($director);
        $regional = $this->material('region:'.$director->region_id, 'Material geral fictício');
        $staff = $this->material('unit:'.$teacher->local_unit_id, 'Manual interno fictício', 'staff');
        $family = $this->material('classroom:'.$teacher->classroom_id, 'Cartilha familiar fictícia', 'families');
        $this->assertNull($regional->local_unit_id);
        $this->assertNull($staff->classroom_id);

        $this->enter($teacher);
        $this->get(route('library.index'))->assertOk()->assertSee($regional->title)->assertSee($staff->title)->assertDontSee($family->title);
        $this->get(route('library.show', $staff->public_id))->assertOk()->assertSee('Núcleo')->assertSee('Colaboradores');
        $this->post(route('library.withdraw', $regional->public_id))->assertNotFound();
        $this->upload('unit:'.$teacher->local_unit_id, 'Escopo inválido', 'staff')->assertNotFound();

        $this->family('lia');
        $this->get(route('library.index'))->assertOk()->assertSee($regional->title)->assertSee($family->title)->assertDontSee($staff->title);
        $this->get(route('library.show', $staff->public_id))->assertNotFound();
        $this->get(route('library.index', ['q' => 'interno']))->assertViewHas('materials', fn ($results) => $results->isEmpty());

        $this->family('lucas');
        $this->get(route('library.index'))->assertOk()->assertSee($regional->title)->assertDontSee($family->title);
        $this->get(route('library.show', $family->public_id))->assertNotFound();
        $this->enter($director);
        $outside = Classroom::where('region_id', '<>', $director->region_id)->firstOrFail();
        $this->upload('region:'.$outside->region_id, 'Outra regional', 'community')->assertNotFound();
        $outsideContext = $director->replicate()->fill(['region_id' => $outside->region_id]);
        $outsideContext->save();
        $this->enter($outsideContext);
        $this->get(route('library.index'))->assertOk()->assertDontSee($regional->title);
        $this->get(route('library.show', $regional->public_id))->assertNotFound();
        $this->enter($this->assignment('fabio'));
        $this->get(route('library.show', $regional->public_id))->assertForbidden();
    }

    public function test_guidance_search_and_download_use_the_same_active_family_context(): void
    {
        GuardianLink::whereRelation('dependent', 'reference', 'DEMO-T07-lia')->update(['can_confirm' => true]);
        $teacher = $this->assignment('ana');
        $this->enter($teacher);
        $pdf = $this->material('classroom:'.$teacher->classroom_id, 'Leitura de preparação', 'families');
        $preview = $this->review($this->fields([$pdf], ['audience' => 'families', 'requires_acknowledgement' => true]));
        $preview->assertSee('Orientação')->assertSee($pdf->title);
        $this->assertDatabaseCount('announcement_version_files', 0);
        $this->confirm($preview)->assertRedirect();
        $this->confirm($preview)->assertRedirect();
        $notice = Announcement::sole();
        $this->assertSame(AnnouncementKind::Guidance, $notice->currentVersion->kind);
        $this->assertDatabaseCount('announcement_version_files', 1);
        $this->get(route('announcements.published.show', $notice->public_id))->assertOk()->assertSee($pdf->title);
        $this->detail($notice)->assertNotFound();

        $lia = $this->family('lia');
        $this->get(route('announcements.index', ['kind' => 'guidance', 'q' => 'preparação']))->assertOk()->assertSee($notice->currentVersion->title);
        $this->get(route('announcements.index', ['q' => 'caderno verde']))->assertOk()->assertSee($notice->currentVersion->title);
        $this->get(route('announcements.index', ['kind' => 'notice']))->assertOk()->assertDontSee($notice->currentVersion->title);
        $detail = $this->detail($notice)->assertOk()->assertSee($pdf->title)->assertSee('Estou ciente');
        $url = $detail->viewData('attachments')->sole()['url'];
        $download = $this->get($url)->assertOk()->assertDownload('leitura-de-preparacao.pdf')
            ->assertHeader('Content-Type', 'application/pdf')->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Content-Security-Policy', "sandbox; default-src 'none'")->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame(self::PDF, $download->streamedContent());
        $this->assertDatabaseHas('audit_events', ['action' => AuditAction::FileDownloaded->value, 'actor_id' => $lia->userId,
            'resource_id' => $pdf->id, 'classroom_id' => $teacher->classroom_id]);

        $this->family('lucas');
        $this->get(route('announcements.index', ['q' => 'preparação']))->assertOk()->assertDontSee($notice->currentVersion->title);
        $this->detail($notice)->assertNotFound();
        $this->get($url)->assertForbidden();
        $this->family('lia');
        $this->travel(6)->minutes();
        $this->get($url)->assertForbidden();
        $freshUrl = $this->detail($notice)->assertOk()->viewData('attachments')->sole()['url'];
        GuardianLink::findOrFail($lia->id)->update(['can_view' => false, 'can_enroll' => true]);
        $this->get($freshUrl)->assertForbidden();
    }

    public function test_an_attachment_cannot_expand_the_source_scope_or_audience_or_publish_images(): void
    {
        $director = $this->assignment('renata');
        $teacher = $this->assignment('ana');
        $this->enter($director);
        $classroom = 'classroom:'.$teacher->classroom_id;
        $regional = 'region:'.$director->region_id;
        $roomFile = $this->material($classroom, 'Exercício restrito');
        $staffFile = $this->material($regional, 'Manual dos colaboradores', 'staff');
        $image = $this->material($classroom, 'Amostra geométrica', image: true);
        $this->upload($regional, 'Imagem regional inválida', 'community', image: true)->assertSessionHasErrors('file');
        $this->get(route('announcements.create'))->assertOk()->assertSee($roomFile->title)->assertDontSee($image->title);

        $this->post(route('announcements.review'), $this->fields([$roomFile], ['targets' => [$classroom, $regional]]))->assertSessionHasErrors('attachments');
        $this->post(route('announcements.review'), $this->fields([$staffFile]))->assertSessionHasErrors('attachments');
        $this->post(route('announcements.review'), $this->fields([$image]))->assertSessionHasErrors('attachments');
        $this->post(route('announcements.review'), $this->fields([], ['attachments' => [(string) Str::uuid()]]))->assertSessionHasErrors('attachments');
        $this->assertDatabaseCount('announcement_versions', 0);
    }

    public function test_withdrawal_after_preview_returns_to_the_draft_and_blocks_publication(): void
    {
        $teacher = $this->assignment('ana');
        $this->enter($teacher);
        $pdf = $this->material('classroom:'.$teacher->classroom_id, 'Versão para retirar');
        $fields = $this->fields([$pdf]);
        $preview = $this->review($fields);
        $this->post(route('library.withdraw', $pdf->public_id))->assertRedirect();
        $response = $this->confirm($preview)->assertRedirect(route('announcements.create', ['edit' => $preview->viewData('draft'), 'region' => $teacher->region_id]))
            ->assertSessionHasErrors('attachments');
        $this->get($response->headers->get('Location'))->assertOk()->assertSee($fields['title'])->assertDontSee($pdf->title);
        $this->assertDatabaseCount('announcement_versions', 0);
    }

    public function test_withdrawal_removes_an_attachment_from_search_detail_and_issued_links(): void
    {
        $teacher = $this->assignment('ana');
        $this->enter($teacher);
        $pdf = $this->material('classroom:'.$teacher->classroom_id, 'Tema descontinuado');
        $this->confirm($this->review($this->fields([$pdf], ['kind' => 'notice'])))->assertRedirect();
        $notice = Announcement::sole();
        $this->family('lia');
        $url = $this->detail($notice)->assertOk()->viewData('attachments')->sole()['url'];
        $libraryUrl = $this->get(route('library.show', $pdf->public_id))->assertOk()->viewData('download');

        $this->enter($teacher);
        $this->post(route('library.withdraw', $pdf->public_id))->assertRedirect();
        $this->family('lia');
        $this->get(route('announcements.index', ['q' => 'descontinuado']))->assertOk()->assertDontSee($notice->currentVersion->title);
        $this->detail($notice)->assertOk()->assertSee($notice->currentVersion->title)->assertDontSee($pdf->title);
        $this->get(route('library.index', ['q' => 'descontinuado']))->assertViewHas('materials', fn ($results) => $results->isEmpty());
        $this->get($url)->assertNotFound();
        $this->get($libraryUrl)->assertNotFound();
        $this->assertDatabaseCount('announcement_version_files', 1);
    }

    public function test_revision_can_change_only_the_attachments_and_ends_old_announcement_links(): void
    {
        $teacher = $this->assignment('ana');
        $this->enter($teacher);
        $scope = 'classroom:'.$teacher->classroom_id;
        $original = $this->material($scope, 'Material inicial');
        $replacement = $this->material($scope, 'Material revisado');
        $this->confirm($this->review($this->fields([$original])))->assertRedirect();
        $notice = Announcement::sole();
        $this->family('lia');
        $oldUrl = $this->detail($notice)->assertOk()->viewData('attachments')->sole()['url'];

        $this->enter($teacher);
        $this->get(route('announcements.revise', $notice->public_id))->assertOk()->assertViewHas('fields', fn ($fields) => $fields['attachments'] === [$original->public_id]);
        $this->confirm($this->review($this->fields([$replacement]), $notice))->assertRedirect();
        $this->assertDatabaseCount('announcement_versions', 2);
        $this->assertDatabaseCount('announcement_version_files', 2);

        $this->family('lia');
        $this->detail($notice)->assertOk()->assertSee('Versão anterior')->assertDontSee($original->title);
        $this->get($oldUrl)->assertNotFound();
        $this->get(route('library.show', $original->public_id))->assertOk();
        $newUrl = $this->detail($notice, 2)->assertOk()->assertSee($replacement->title)->viewData('attachments')->sole()['url'];
        $file = $this->get($newUrl)->assertOk()->assertDownload('material-revisado.pdf');
        $this->assertSame(self::PDF, $file->streamedContent());
    }

    public function test_the_attachment_route_requires_both_a_current_delivery_and_a_version_attachment(): void
    {
        $director = $this->assignment('renata');
        $teacher = $this->assignment('ana');
        $this->enter($director);
        $scope = 'region:'.$director->region_id;
        $attached = $this->material($scope, 'Guia regional');
        $unattached = $this->material($scope, 'Outro guia regional');
        $this->enter($teacher);
        $this->confirm($this->review($this->fields([$attached])))->assertRedirect();
        $notice = Announcement::sole();
        $parameters = ['announcement' => $notice->public_id, 'version' => 1];
        $signer = app(LibraryDownloads::class);

        $lucas = $this->family('lucas');
        $bruno = User::findOrFail($lucas->userId);
        $this->get(route('library.show', $attached->public_id))->assertOk();
        $this->get($signer->url('announcements.attachment', $parameters + ['file' => $attached->public_id], $bruno, $lucas))->assertNotFound();

        $lia = $this->family('lia');
        $this->get($signer->url('announcements.attachment', $parameters + ['file' => $unattached->public_id], $bruno, $lia))->assertNotFound();
        $this->get(route('announcements.attachment', $parameters + ['file' => $attached->public_id]))->assertForbidden();
        $this->detail($notice)->assertOk()->assertSee($attached->title)->assertDontSee($unattached->title);
    }
}
