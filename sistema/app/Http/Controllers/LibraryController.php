<?php

namespace App\Http\Controllers;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Library\LibraryAccess;
use App\Library\LibraryFiles;
use App\Library\LibraryFormat;
use App\Models\User;
use App\Profiles\ProfilePages;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class LibraryController extends Controller
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly LibraryAccess $library,
        private readonly LibraryFiles $files,
        private readonly ProfilePages $pages,
    ) {}

    public function index(Request $request): View
    {
        $data = $this->page($request, 'Acervo privado');
        $context = $data['currentContext'];
        $actor = $request->user();
        $classrooms = $this->classroomOptions($actor, $context);
        $query = $this->library->files($actor, $context)->with('classroom.localUnit:id,name');
        if (isset($data['filters']['classroom'])) {
            abort_unless($classrooms->contains('id', (int) $data['filters']['classroom']), 404);
            $query->where('classroom_id', $data['filters']['classroom']);
        }
        if (isset($data['filters']['q'])) {
            $query->where('title', 'ilike', ProfilePages::namePattern($data['filters']['q']));
        }
        $materials = $query->latest('id')->simplePaginate(18)->appends(Arr::except($data['filters'], ['page']));
        $canUpload = $this->library->allows($data['binding'], LibraryAccess::UPLOAD) && $classrooms->isNotEmpty();

        return view('library.index', $data + compact('classrooms', 'materials', 'canUpload'));
    }

    public function create(Request $request): View
    {
        $data = $this->page($request, 'Adicionar arquivo');
        $classrooms = $this->classroomOptions($request->user(), $data['currentContext'], LibraryAccess::UPLOAD);
        $uploadKey = (string) Str::uuid();

        return view('library.create', $data + compact('classrooms', 'uploadKey'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->page($request, 'Adicionar arquivo');
        abort_unless($this->library->allows($data['binding'], LibraryAccess::UPLOAD), 403);
        $fields = $request->validate([
            'classroom_id' => ['required', 'integer', 'min:1'],
            'title' => ['required', 'string', 'max:120'],
            'file' => ['bail', 'required', 'file', 'max:'.LibraryFormat::MAX_KIB],
            'upload_key' => ['required', 'uuid'],
        ], [
            'file.required' => 'Selecione o arquivo que será enviado.',
            'file.file' => 'O envio não foi concluído. Selecione um arquivo válido.',
            'file.max' => 'O arquivo deve ter até 10 MB.',
            'classroom_id.required' => 'Selecione a turma que vai receber o arquivo.',
            'title.required' => 'Informe o título do material.',
        ]);
        $material = $this->files->upload($request->user(), $data['currentContext'], (int) $fields['classroom_id'], $fields['title'], $fields['upload_key'], $fields['file']);

        return redirect()->route('library.show', ['file' => $material->public_id] + $data['filters'])->with('status', 'Arquivo disponível para a turma.');
    }

    public function show(Request $request, string $file): View
    {
        $data = $this->page($request, 'Detalhes do arquivo');
        $actor = $request->user();
        $context = $data['currentContext'];
        $material = $this->library->files($actor, $context)->where('public_id', $file)->with(['author:id,name', 'classroom.localUnit.region'])->firstOrFail();
        $canWithdraw = $this->library->allows($data['binding'], LibraryAccess::WITHDRAW)
            && $this->library->files($actor, $context, LibraryAccess::WITHDRAW)->whereKey($material->id)->exists();
        $download = URL::temporarySignedRoute('library.download', now()->addMinutes(5), ['file' => $material->public_id, 'context' => $this->downloadBinding($actor, $context)]);
        AuditTrail::record(AuditAction::FileViewed, $actor->id, $material->id, $material->classroom, $context);

        return view('library.show', $data + compact('material', 'canWithdraw', 'download'));
    }

    public function withdrawForm(Request $request, string $file): View
    {
        $data = $this->page($request, 'Retirar arquivo do acervo');
        $material = $this->library->files($request->user(), $data['currentContext'], LibraryAccess::WITHDRAW)->available()
            ->where('public_id', $file)->with('classroom.localUnit')->firstOrFail();

        return view('library.withdraw', $data + compact('material'));
    }

    public function withdraw(Request $request, string $file): RedirectResponse
    {
        $data = $this->page($request, 'Retirar arquivo do acervo');
        $this->files->withdraw($request->user(), $data['currentContext'], $file);

        return redirect()->route('library.index', $data['filters'])->with('status', 'Arquivo retirado do acervo. Os links anteriores foram bloqueados.');
    }

    public function download(Request $request, string $file): StreamedResponse
    {
        $actor = $request->user();
        abort_unless($actor, 403);
        $context = $this->access->current($actor);
        $binding = $request->query('context');
        abort_unless(is_string($binding) && hash_equals($this->downloadBinding($actor, $context), $binding), 403);
        [$material, $stream] = $this->files->open($actor, $context, $file);

        return response()->streamDownload(static function () use ($stream) {
            try {
                fpassthru($stream);
            } finally {
                fclose($stream);
            }
        }, $material->downloadName(), [
            'Content-Type' => $material->format->mime(),
            'Content-Length' => (string) $material->size_bytes,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "sandbox; default-src 'none'",
        ]);
    }

    private function downloadBinding(User $actor, AccessContext $context): string
    {
        return hash('sha256', $context->key().':'.$actor->auth_version);
    }

    private function page(Request $request, string $title): array
    {
        $data = $this->pages->data($request, $title, 'library');
        $data['filters'] += array_filter($request->validate(['classroom' => ['nullable', 'integer', 'min:1']]));

        return $data;
    }

    private function classroomOptions(User $actor, AccessContext $context, string $ability = LibraryAccess::VIEW): Collection
    {
        return $this->library->classrooms($actor, $context, $ability)->with('localUnit:id,name')
            ->orderBy('name')->orderBy('id')->get(['id', 'name', 'local_unit_id']);
    }
}
