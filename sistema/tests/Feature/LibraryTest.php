<?php

namespace Tests\Feature;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Audit\AuditAction;
use App\Library\LibraryFormat;
use App\Models\AccessAssignment;
use App\Models\Classroom;
use App\Models\GuardianLink;
use App\Models\PrivateFile;
use App\Models\User;
use Database\Seeders\AccessDemoSeeder;
use DOMDocument;
use DOMXPath;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\PostgresTestCase;

class LibraryTest extends PostgresTestCase
{
    private const PDF = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Kids [] /Count 0 >>\nendobj\nxref\n0 3\n0000000000 65535 f \n0000000009 00000 n \n0000000058 00000 n \ntrailer\n<< /Size 3 /Root 1 0 R >>\nstartxref\n110\n%%EOF\n";

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+/sNwAAAAASUVORK5CYII=';

    private const JPEG = '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/2wBDAQkJCQwLDBgNDRgyIRwhMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjL/wAARCAACAAIDASIAAhEBAxEB/8QAFQABAQAAAAAAAAAAAAAAAAAAAAT/xAAUEAEAAAAAAAAAAAAAAAAAAAAA/8QAFQEBAQAAAAAAAAAAAAAAAAAABAb/xAAUEQEAAAAAAAAAAAAAAAAAAAAA/9oADAMBAAIRAxEAPwCoARPP/9k=';

    private array $uploads = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-08T10:00:00-03:00'));
        config(['structure.demo_enabled' => true]);
        $this->seed(AccessDemoSeeder::class);
        Storage::fake('library');
    }

    protected function tearDown(): void
    {
        foreach ($this->uploads as $stream) {
            fclose($stream);
        }
        parent::tearDown();
    }

    private function assignment(string $code): AccessAssignment
    {
        return AccessAssignment::whereRelation('user', 'demo_code', $code)->sole();
    }

    private function enter(AccessAssignment $assignment): void
    {
        $context = new AccessContext($assignment->user_id, 'assignment', $assignment->id);
        $this->actingAs($assignment->user)->withSession([AccessControl::SESSION_KEY => $context->toArray()]);
    }

    private function enterFamily(string $child): GuardianLink
    {
        $parent = User::where('demo_code', 'bruno')->sole();
        $link = GuardianLink::where('guardian_person_id', $parent->person_id)->whereRelation('dependent', 'reference', 'DEMO-T07-'.$child)->sole();
        $context = new AccessContext($parent->id, 'family', $link->id);
        $this->actingAs($parent)->withSession([AccessControl::SESSION_KEY => $context->toArray()]);

        return $link;
    }

    private function attachment(string $name = 'exemplo.pdf', string $bytes = self::PDF, string $claimedMime = 'application/pdf'): UploadedFile
    {
        $stream = tmpfile();
        fwrite($stream, $bytes);
        $this->uploads[] = $stream;

        return new UploadedFile(stream_get_meta_data($stream)['uri'], $name, $claimedMime, UPLOAD_ERR_OK, true);
    }

    private function send(Classroom $classroom, string $title, ?string $uploadKey = null, ?UploadedFile $file = null): TestResponse
    {
        return $this->post(route('library.store'), ['classroom_id' => $classroom->id, 'title' => $title,
            'upload_key' => $uploadKey ?? (string) Str::uuid(), 'file' => $file ?? $this->attachment()]);
    }

    private function createMaterial(Classroom $classroom, string $title): PrivateFile
    {
        $this->send($classroom, $title)->assertSessionHasNoErrors()->assertRedirect();

        return PrivateFile::where('title', $title)->sole();
    }

    private function downloadLink(PrivateFile $material): string
    {
        $html = $this->get(route('library.show', $material->public_id))->assertOk()->getContent();
        $this->assertSame(1, preg_match('/href="([^"]+\/baixar\?[^"]+)"/', $html, $matches));

        return html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8');
    }

    public function test_upload_has_its_own_screen_and_persists_private_attachment_with_author_and_audit(): void
    {
        $teacher = $this->assignment('ana');
        $classroom = $teacher->classroom;
        $this->enter($teacher);
        $filters = ['region' => $teacher->region_id, 'classroom' => $classroom->id, 'q' => 'Leitura', 'page' => 1];
        $this->get(route('library.index', $filters))->assertOk()->assertSee('Adicionar arquivo')
            ->assertDontSee('enctype="multipart/form-data"', false)->assertSee('aria-current="page"', false);
        $form = $this->get(route('library.create', $filters))->assertOk()->assertSee('enctype="multipart/form-data"', false);
        $dom = new DOMDocument;
        @$dom->loadHTML($form->getContent());
        $cancel = (new DOMXPath($dom))->query('//a[contains(., "Cancelar e voltar")]')->item(0);
        $this->assertNotNull($cancel);
        parse_str(parse_url($cancel->getAttribute('href'), PHP_URL_QUERY), $cancelFilters);
        $this->assertEquals($filters, $cancelFilters);

        $material = $this->createMaterial($classroom, 'Leitura fictícia');
        $this->assertSame($teacher->user_id, $material->uploaded_by);
        $this->assertSame($classroom->region_id, $material->region_id);
        $this->assertSame($classroom->id, $material->classroom_id);
        $this->assertSame(hash('sha256', self::PDF), $material->sha256);
        $this->assertSame(self::PDF, Storage::disk('library')->get($material->storageKey()));
        $this->assertSame('private', config('filesystems.disks.library.visibility'));
        $this->assertFalse(config('filesystems.disks.library.serve'));
        Storage::disk('public')->assertMissing($material->storageKey());
        Storage::disk('local')->assertMissing($material->storageKey());

        $this->get(route('library.show', $material->public_id))->assertOk()->assertSee('Ana Exemplo')->assertDontSee('exemplo.pdf');
        $response = $this->get($this->downloadLink($material))->assertOk()->assertDownload('leitura-ficticia.pdf')
            ->assertHeader('Content-Type', 'application/pdf')->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Referrer-Policy', 'no-referrer')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame(self::PDF, $response->streamedContent());
        $this->get('/storage/'.$material->storageKey())->assertForbidden();
        foreach ([AuditAction::FileUploaded, AuditAction::FileDownloaded] as $action) {
            $this->assertDatabaseHas('audit_events', ['action' => $action->value, 'actor_id' => $teacher->user_id,
                'resource_id' => $material->id, 'classroom_id' => $classroom->id, 'result' => 'succeeded']);
        }
    }

    public function test_copied_link_is_refused_for_another_user_even_in_the_same_classroom(): void
    {
        $teacher = $this->assignment('ana');
        $this->enter($teacher);
        $material = $this->createMaterial($teacher->classroom, 'Apostila privada');
        $original = $this->downloadLink($material);

        $assistant = $this->assignment('gabi');
        $this->enter($assistant);
        $this->get($original)->assertForbidden()->assertHeader('Cache-Control', 'no-store, private');
        $this->get($this->downloadLink($material))->assertOk()->assertDownload();
        $this->get(route('library.create'))->assertForbidden();
        $this->assertDatabaseHas('audit_events', ['action' => AuditAction::FileDownloaded->value, 'actor_id' => $assistant->user_id,
            'resource_id' => null, 'result' => 'denied']);
    }

    public function test_revoked_teacher_cannot_reuse_a_signed_link_with_the_old_context(): void
    {
        $teacher = $this->assignment('ana');
        $this->enter($teacher);
        $material = $this->createMaterial($teacher->classroom, 'Material de sexta');
        $original = $this->downloadLink($material);

        $director = $this->assignment('dora');
        $this->enter($director);
        $this->post(route('access.revoke', $teacher->id))->assertRedirect();
        $this->enter($teacher);
        $this->get($original)->assertForbidden();

        $this->enter($director);
        $this->get($original)->assertForbidden();
        $this->get($this->downloadLink($material))->assertOk()->assertDownload();
    }

    public function test_signed_route_rejects_missing_changed_or_expired_signature(): void
    {
        $teacher = $this->assignment('ana');
        $this->enter($teacher);
        $material = $this->createMaterial($teacher->classroom, 'Jogo de perguntas');
        $original = $this->downloadLink($material);
        $this->get(route('library.download', $material->public_id))->assertForbidden();
        $this->get($original.'&extra=1')->assertForbidden();

        $this->travel(6)->minutes();
        $this->get($original)->assertForbidden();
        $this->get($this->downloadLink($material))->assertOk()->assertDownload();
    }

    public function test_search_direct_url_and_upload_use_the_same_classroom_scope(): void
    {
        $regional = $this->assignment('renata');
        $teacher = $this->assignment('ana');
        $classroom = $teacher->classroom;
        $neighbor = Classroom::where('region_id', $regional->region_id)->where('name', 'Caminhos')->sole();
        $homonym = Classroom::where('region_id', '<>', $regional->region_id)->where('name', $classroom->name)->sole();
        $this->enter($regional);
        $own = $this->createMaterial($classroom, 'Apostila Jardim');
        $other = $this->createMaterial($neighbor, 'Apostila Ponte');

        $this->enter($teacher);
        $this->get(route('library.index', ['q' => 'Apostila']))->assertOk()->assertSee($own->title)->assertDontSee($other->title);
        $this->get(route('library.index', ['classroom' => $neighbor->id]))->assertNotFound();
        $this->get(route('library.show', $other->public_id))->assertNotFound();
        $this->send($neighbor, 'Outro núcleo')->assertNotFound();
        $this->send($homonym, 'Outra regional')->assertNotFound();
        $this->assertDatabaseCount('private_files', 2);

        $secretary = $this->assignment('eva');
        $this->enter($secretary);
        $this->get(route('library.index'))->assertOk()->assertSee($own->title)->assertDontSee($other->title);
        $this->get(route('library.show', $other->public_id))->assertNotFound();
        $this->send($classroom, 'Envio da secretaria')->assertForbidden();
        $this->enter($this->assignment('fabio'));
        $this->get(route('library.index'))->assertForbidden();
    }

    public function test_family_only_sees_the_active_childs_classroom_and_loses_access_when_view_power_ends(): void
    {
        $teacher = $this->assignment('ana');
        $this->enter($teacher);
        $material = $this->createMaterial($teacher->classroom, 'Leitura do dependente');

        $liaContext = $this->enterFamily('lia');
        $link = $this->downloadLink($material);
        $this->get($link)->assertOk()->assertDownload();
        $this->get(route('library.create'))->assertForbidden();
        $this->enterFamily('lucas');
        $this->get(route('library.index'))->assertOk()->assertDontSee($material->title);
        $this->get($link)->assertForbidden();
        $this->get(route('library.show', $material->public_id))->assertNotFound();

        $this->enterFamily('lia');
        $liaContext->update(['can_view' => false, 'can_enroll' => true]);
        $this->get($link)->assertForbidden();
        $this->get(route('library.index'))->assertForbidden();
    }

    public function test_withdrawal_hides_metadata_and_blocks_links_without_recording_twice(): void
    {
        $regional = $this->assignment('renata');
        $teacher = $this->assignment('ana');
        $this->enter($regional);
        $material = $this->createMaterial($teacher->classroom, 'Leitura da coordenação');
        $this->enter($teacher);
        $link = $this->downloadLink($material);
        $confirm = route('library.withdraw.form', $material->public_id);
        $withdraw = route('library.withdraw', $material->public_id);
        $this->get($confirm)->assertNotFound();
        $this->post($withdraw)->assertNotFound();

        $this->enter($regional);
        $this->get($confirm)->assertOk()->assertSee('Confirmar retirada');
        $this->post($withdraw)->assertRedirect(route('library.index', ['region' => $regional->region_id]));
        $this->post($withdraw)->assertRedirect();
        $this->assertNotNull($material->refresh()->withdrawn_at);
        $this->assertSame($regional->user_id, $material->withdrawn_by);
        Storage::disk('library')->assertExists($material->storageKey());
        $this->assertSame(1, DB::table('audit_events')->where('action', AuditAction::FileWithdrawn->value)->where('result', 'succeeded')->count());

        $this->enter($teacher);
        $this->get($link)->assertNotFound();
        $this->get(route('library.show', $material->public_id))->assertNotFound();
        $this->get(route('library.index'))->assertOk()->assertDontSee($material->title);
    }

    public function test_upload_checks_detected_content_extension_and_size_and_accepts_supported_images(): void
    {
        $teacher = $this->assignment('ana');
        $this->enter($teacher);
        $classroom = $teacher->classroom;
        foreach ([
            $this->attachment('falso.pdf', 'Conteúdo fictício de texto.'),
            $this->attachment('extensao-errada.jpg', self::PDF, 'image/jpeg'),
            $this->attachment('incompleto.pdf', "%PDF-1.4\n"),
            UploadedFile::fake()->create('grande.pdf', LibraryFormat::MAX_KIB + 1, 'application/pdf'),
        ] as $invalid) {
            $this->send($classroom, 'Envio inválido', file: $invalid)->assertSessionHasErrors('file');
        }
        $this->assertDatabaseCount('private_files', 0);
        $this->assertSame([], Storage::disk('library')->allFiles());

        foreach ([
            [LibraryFormat::Png, 'amostra.PNG', self::PNG],
            [LibraryFormat::Jpeg, 'amostra.jpeg', self::JPEG],
        ] as [$format, $filename, $encoded]) {
            $title = 'Ilustração fictícia '.$format->value;
            $this->send($classroom, $title, file: $this->attachment($filename, base64_decode($encoded), $format->mime()))
                ->assertSessionHasNoErrors()->assertRedirect();
            $material = PrivateFile::where('title', $title)->sole();
            $this->assertSame($format, $material->format);
            $this->get($this->downloadLink($material))->assertOk()->assertDownload($material->downloadName())
                ->assertHeader('Content-Type', $format->mime());
        }
    }

    public function test_repeated_upload_keeps_one_resource_and_reused_key_with_different_content_conflicts(): void
    {
        $teacher = $this->assignment('ana');
        $this->enter($teacher);
        $key = (string) Str::uuid();
        $this->send($teacher->classroom, 'Mesmo envio', $key)->assertRedirect();
        $material = PrivateFile::sole();
        $this->send($teacher->classroom, 'Mesmo envio', $key)->assertRedirect(route('library.show', [
            'file' => $material->public_id, 'region' => $teacher->region_id,
        ]));
        $this->send($teacher->classroom, 'Envio diferente', $key)->assertConflict();
        $this->assertDatabaseCount('private_files', 1);
        $this->assertSame([$material->storageKey()], Storage::disk('library')->allFiles());
        $this->assertSame(1, DB::table('audit_events')->where('action', AuditAction::FileUploaded->value)->where('result', 'succeeded')->count());
    }

    public function test_an_audit_failure_rolls_back_metadata_and_removes_the_uploaded_object(): void
    {
        $teacher = $this->assignment('ana');
        $this->enter($teacher);
        DB::statement("ALTER TABLE audit_events ADD CONSTRAINT test_refuse_upload_audit CHECK (action <> 'library.upload')");
        $this->withoutExceptionHandling();
        try {
            $this->send($teacher->classroom, 'Envio interrompido');
            $this->fail('O envio foi concluído sem o evento de auditoria.');
        } catch (QueryException $exception) {
            $this->assertSame('23514', $exception->getCode());
        }
        $this->assertDatabaseCount('private_files', 0);
        $this->assertSame([], Storage::disk('library')->allFiles());
    }

    public function test_storage_failure_returns_a_form_error_and_rolls_back_the_upload(): void
    {
        $teacher = $this->assignment('ana');
        $this->enter($teacher);
        $disk = Storage::disk('library');
        $disk->put('materials', 'Obstáculo fictício à criação da pasta.');
        $this->send($teacher->classroom, 'Falha de armazenamento')->assertSessionHasErrors('file');
        $this->assertDatabaseCount('private_files', 0);
        $this->assertSame(['materials'], $disk->allFiles());
        $this->assertDatabaseMissing('audit_events', ['action' => AuditAction::FileUploaded->value, 'result' => 'succeeded']);
    }

    public function test_database_blocks_incompatible_classroom_scope(): void
    {
        $teacher = $this->assignment('ana');
        $this->enter($teacher);
        $material = $this->createMaterial($teacher->classroom, 'Escopo consistente');
        $outside = Classroom::where('region_id', '<>', $teacher->region_id)->where('name', $teacher->classroom->name)->sole();
        $this->expectException(QueryException::class);
        $this->expectExceptionCode('23503');
        DB::table('private_files')->where('id', $material->id)->update(['region_id' => $outside->region_id]);
    }
}
