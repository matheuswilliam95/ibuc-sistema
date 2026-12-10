<?php

namespace App\Http\Controllers;

use App\Access\AccessControl;
use App\Announcements\Acknowledgements;
use App\Announcements\AnnouncementKind;
use App\Announcements\AudienceResolver;
use App\Announcements\Inbox;
use App\Announcements\Priority;
use App\Library\LibraryAccess;
use App\Library\LibraryDownloads;
use App\Library\LibraryFiles;
use App\Models\Announcement;
use App\Models\AnnouncementVersion;
use App\Profiles\ProfilePages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class AnnouncementController extends Controller
{
    public function __construct(
        private readonly AccessControl $access,
        private readonly Inbox $inbox,
        private readonly ProfilePages $pages,
        private readonly Acknowledgements $acknowledgements,
        private readonly LibraryAccess $library,
        private readonly LibraryFiles $files,
        private readonly LibraryDownloads $downloads,
    ) {}

    public function index(Request $request): View
    {
        $data = $this->pages->data($request, 'Mural de avisos', 'announcements');
        $filters = $request->validate(['priority' => ['nullable', Rule::enum(Priority::class)], 'kind' => ['nullable', Rule::enum(AnnouncementKind::class)]]);
        $data['filters'] += array_filter($filters);
        $query = $this->inbox->visible($request->user(), $data['currentContext'])->with('version.announcement');
        if (isset($data['filters']['q'])) {
            $pattern = ProfilePages::namePattern($data['filters']['q']);
            $pdfs = $this->library->pdfs($request->user(), $data['currentContext'])->select('private_files.id');
            $query->whereHas('version', fn ($version) => $version->where(fn ($match) => $match->where('title', 'ilike', $pattern)
                ->orWhere(fn ($guidance) => $guidance->where('kind', AnnouncementKind::Guidance->value)->where('body', 'ilike', $pattern))
                ->orWhereHas('attachments', fn ($files) => $files->whereIn('private_files.id', $pdfs)->where('private_files.title', 'ilike', $pattern))));
        }
        if (isset($data['filters']['priority'])) {
            $query->whereRelation('version', 'priority', $data['filters']['priority']);
        }
        if (isset($data['filters']['kind'])) {
            $query->whereRelation('version', 'kind', $data['filters']['kind']);
        }
        $deliveries = $query->latest('delivered_at')->latest('id')->simplePaginate(18)->appends(Arr::except($data['filters'], ['page']));

        return view('announcements.index', $data + ['deliveries' => $deliveries,
            'canPublish' => $this->access->permits($request->user(), $data['currentContext'], AudienceResolver::PUBLISH)]);
    }

    public function notifications(Request $request): View
    {
        $data = $this->pages->data($request, 'Notificações', 'announcements');
        $context = $data['currentContext'];
        $canConfirm = $this->acknowledgements->canConfirm($request->user(), $context);
        $deliveries = $this->inbox->visible($request->user(), $context)->with('version.announcement')
            ->when($canConfirm, fn ($query) => $query->withExists(['participants as has_pending_reminder' => fn ($participants) => $participants
                ->forContext($context)->whereHas('obligation', fn ($obligation) => $obligation->whereDoesntHave('receipts'))
                ->whereHas('reminders')])->orderByDesc('has_pending_reminder'))
            ->orderByRaw('opened_at IS NOT NULL')->latest('delivered_at')->latest('id')->simplePaginate(18);

        return view('announcements.notifications', $data + compact('deliveries'));
    }

    public function count(Request $request): JsonResponse
    {
        $actor = $request->user();
        $context = $this->access->current($actor);
        $binding = $request->query('context');
        abort_unless(is_string($binding) && hash_equals(hash('sha256', $context->key()), $binding), 403);

        return response()->json(['unread' => $this->inbox->unread($actor, $context)]);
    }

    public function show(Request $request, string $announcement, int $version): View
    {
        $data = $this->pages->data($request, 'Aviso', 'announcements');
        $actor = $request->user();
        $context = $data['currentContext'];
        $delivery = $this->inbox->open($actor, $context, $announcement, $version);
        $data['structurePageTitle'] = $delivery->version->kind->label();
        $participant = $delivery->participants()->forContext($context)
            ->with(['obligation.dependent', 'obligation.staff', 'obligation.confirmation'])->first();
        $current = AnnouncementVersion::current()->whereKey($delivery->version_id)->exists();
        $attachments = $current ? $this->library->attachedPdfs($actor, $context, $delivery->version)
            ->orderBy('title')->get()->map(fn ($file) => [
                'title' => $file->title, 'size' => $file->size_bytes,
                'url' => $this->downloads->url('announcements.attachment', ['announcement' => $announcement,
                    'version' => $version, 'file' => $file->public_id], $actor, $context),
            ]) : collect();
        $ownReceipt = $participant?->obligation->receipts()->where('actor_id', $actor->id)->first();
        $canConfirm = $participant && $current && $this->acknowledgements->canConfirm($actor, $context);
        $reminder = $canConfirm && ! $participant->obligation->confirmation ? $participant->reminders()->latest('id')->first() : null;
        $returnRoute = $request->query('from') === 'notifications' ? 'announcements.notifications' : 'announcements.index';
        if ($priority = Priority::tryFrom(is_string($request->query('priority')) ? $request->query('priority') : '')) {
            $data['filters']['priority'] = $priority->value;
        }
        $kind = $request->query('kind');
        if (is_string($kind) && AnnouncementKind::tryFrom($kind)) {
            $data['filters']['kind'] = $kind;
        }

        return view('announcements.show', $data + ['version' => $delivery->version, 'returnRoute' => $returnRoute]
            + compact('participant', 'current', 'ownReceipt', 'canConfirm', 'reminder', 'attachments'));
    }

    public function attachment(Request $request, string $announcement, int $version, string $file): StreamedResponse
    {
        $context = $this->downloads->context($request);
        $actor = $request->user();

        return DB::transaction(function () use ($actor, $context, $announcement, $version, $file) {
            $notice = Announcement::where('public_id', $announcement)->sharedLock()->firstOrFail();
            $delivery = $this->inbox->visible($actor, $context)->whereHas('version', fn ($query) => $query
                ->where('announcement_id', $notice->id)->where('number', $version))->with('version')->firstOrFail();

            return $this->downloads->response(...$this->files->open($actor, $context, $file, $delivery->version));
        });
    }
}
