<?php

namespace App\Http\Controllers;

use App\Access\AccessContext;
use App\Announcements\Audience;
use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Library\LibraryAccess;
use App\Library\LibraryDownloads;
use App\Library\LibraryFiles;
use App\Library\LibraryFormat;
use App\Models\User;
use App\Profiles\ProfilePages;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class LibraryController extends Controller
{
    public function __construct(
        private readonly LibraryAccess $library,
        private readonly LibraryFiles $files,
        private readonly LibraryDownloads $downloads,
        private readonly ProfilePages $pages,
    ) {}

    public function index(Request $request): View
    {
        $data = $this->page($request, 'Acervo privado');
        $context = $data['currentContext'];
        $actor = $request->user();
        $classrooms = $this->classroomOptions($actor, $context);
        $query = $this->library->files($actor, $context)->with(['classroom:id,name', 'localUnit:id,name', 'region:id,name']);
        if (isset($data['filters']['classroom'])) {
            abort_unless($classrooms->contains('id', (int) $data['filters']['classroom']), 404);
            $query->where('classroom_id', $data['filters']['classroom']);
        }
        if (isset($data['filters']['q'])) {
            $query->where('title', 'ilike', ProfilePages::namePattern($data['filters']['q']));
        }
        $materials = $query->latest('id')->simplePaginate(18)->appends(Arr::except($data['filters'], ['page']));
        $canUpload = $this->library->allows($data['binding'], LibraryAccess::UPLOAD);

        return view('library.index', $data + compact('classrooms', 'materials', 'canUpload'));
    }

    public function create(Request $request): View
    {
        $data = $this->page($request, 'Adicionar arquivo');
        $destinations = $this->library->destinations($request->user(), $data['currentContext']);
        $uploadKey = (string) Str::uuid();

        return view('library.create', $data + compact('destinations', 'uploadKey'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->page($request, 'Adicionar arquivo');
        abort_unless($this->library->allows($data['binding'], LibraryAccess::UPLOAD), 403);
        $fields = $request->validate([
            'scope' => ['required_without:classroom_id', 'nullable', 'string', 'regex:/\A(region|unit|classroom):[1-9][0-9]{0,18}\z/'],
            'classroom_id' => ['prohibits:scope', 'nullable', 'integer', 'min:1'],
            'audience' => ['sometimes', 'required', Rule::enum(Audience::class)],
            'title' => ['required', 'string', 'max:120'],
            'file' => ['bail', 'required', 'file', 'max:'.LibraryFormat::MAX_KIB],
            'upload_key' => ['required', 'uuid'],
        ], [
            'file.required' => 'Selecione o arquivo que será enviado.',
            'file.file' => 'O envio não foi concluído. Selecione um arquivo válido.',
            'file.max' => 'O arquivo deve ter até 10 MB.',
            'scope.required_without' => 'Selecione o grupo que vai receber o arquivo.',
            'title.required' => 'Informe o título do material.',
        ]);
        $scope = $fields['scope'] ?? (int) $fields['classroom_id'];
        $audience = Audience::from($fields['audience'] ?? Audience::Community->value);
        $material = $this->files->upload($request->user(), $data['currentContext'], $scope, $fields['title'], $fields['upload_key'], $fields['file'], $audience);

        return redirect()->route('library.show', ['file' => $material->public_id] + $data['filters'])->with('status', 'Arquivo disponível para o público selecionado.');
    }

    public function show(Request $request, string $file): View
    {
        $data = $this->page($request, 'Detalhes do arquivo');
        $actor = $request->user();
        $context = $data['currentContext'];
        $material = $this->library->files($actor, $context)->where('public_id', $file)->with(['author:id,name', 'classroom', 'localUnit', 'region'])->firstOrFail();
        $canWithdraw = $this->library->allows($data['binding'], LibraryAccess::WITHDRAW)
            && $this->library->files($actor, $context, LibraryAccess::WITHDRAW)->whereKey($material->id)->exists();
        $download = $this->downloads->url('library.download', ['file' => $material->public_id], $actor, $context);
        AuditTrail::record(AuditAction::FileViewed, $actor->id, $material->id, $material->origin(), $context);

        return view('library.show', $data + compact('material', 'canWithdraw', 'download'));
    }

    public function withdrawForm(Request $request, string $file): View
    {
        $data = $this->page($request, 'Retirar arquivo do acervo');
        $material = $this->library->files($request->user(), $data['currentContext'], LibraryAccess::WITHDRAW)->available()
            ->where('public_id', $file)->with(['classroom', 'localUnit', 'region'])->firstOrFail();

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
        $context = $this->downloads->context($request);

        return $this->downloads->response(...$this->files->open($request->user(), $context, $file));
    }

    private function page(Request $request, string $title): array
    {
        $data = $this->pages->data($request, $title, 'library');
        $data['filters'] += array_filter($request->validate(['classroom' => ['nullable', 'integer', 'min:1']]));

        return $data;
    }

    private function classroomOptions(User $actor, AccessContext $context): Collection
    {
        return $this->library->classrooms($actor, $context)->with('localUnit:id,name')
            ->orderBy('name')->orderBy('id')->get(['id', 'name', 'local_unit_id']);
    }
}
