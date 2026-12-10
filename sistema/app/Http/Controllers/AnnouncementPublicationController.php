<?php

namespace App\Http\Controllers;

use App\Access\AccessContext;
use App\Announcements\AnnouncementKind;
use App\Announcements\Attachments;
use App\Announcements\Audience;
use App\Announcements\AudienceResolver;
use App\Announcements\Outbox;
use App\Announcements\Priority;
use App\Announcements\Publication;
use App\Models\Announcement;
use App\Profiles\ProfilePages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

final class AnnouncementPublicationController extends Controller
{
    private const DRAFT = 'ibuc.announcement_draft';

    public function __construct(
        private readonly AudienceResolver $audience,
        private readonly Attachments $attachments,
        private readonly Publication $publication,
        private readonly Outbox $outbox,
        private readonly ProfilePages $pages,
    ) {}

    public function create(Request $request): View
    {
        $data = $this->page($request, 'Novo aviso');
        $options = $this->audience->options($request->user(), $data['currentContext']);
        $draftId = $request->query('edit');
        $saved = is_string($draftId) ? $this->draft($request, $data['currentContext'], $draftId) : [];
        abort_if(isset($saved['revision']), 404);
        $fields = $saved['fields'] ?? ['kind' => $data['filters']['kind'] ?? AnnouncementKind::Notice->value];
        if (($fields['kind'] ?? null) === AnnouncementKind::Guidance->value) {
            $data['structurePageTitle'] = 'Nova orientação';
        }
        $pdfOptions = $this->attachments->options($request->user(), $data['currentContext']);

        return view('announcements.create', $data + compact('options', 'fields', 'pdfOptions'));
    }

    public function revise(Request $request, string $announcement): View
    {
        $data = $this->page($request, 'Revisar aviso');
        $notice = $this->owned($request, $data['currentContext'], $announcement);
        abort_unless($notice->calendar_cancellation_id === null, 404);
        $base = $notice->currentVersion;
        $revision = ['announcement' => $notice->public_id, 'number' => $base->number];
        $draftId = $request->query('edit');
        $saved = is_string($draftId) ? $this->draft($request, $data['currentContext'], $draftId) : null;
        abort_if($saved && ($saved['revision'] ?? null) !== $revision, 409, 'O aviso já tem uma versão mais recente.');
        $fields = $saved['fields'] ?? [
            'title' => $base->title, 'body' => $base->body, 'priority' => $base->priority->value,
            'audience' => $base->audience->value, 'targets' => $base->targets()->pluck('scope_key')->all(),
            'requires_acknowledgement' => $base->requires_acknowledgement,
            'kind' => $base->kind->value, 'attachments' => $base->attachments()->pluck('private_files.public_id')->all(),
        ];
        $keepAcknowledgement = $base->requires_acknowledgement;
        $options = $this->audience->options($request->user(), $data['currentContext']);
        $pdfOptions = $this->attachments->options($request->user(), $data['currentContext']);

        return view('announcements.create', $data + compact('options', 'fields', 'revision', 'keepAcknowledgement', 'pdfOptions'));
    }

    public function review(Request $request, ?string $announcement = null, ?int $version = null): RedirectResponse
    {
        $data = $this->page($request, $announcement ? 'Revisar aviso' : 'Novo aviso');
        $fields = $request->validate([
            'title' => ['required', 'string', 'max:140'], 'body' => ['required', 'string', 'max:4000'],
            'priority' => ['required', Rule::enum(Priority::class)], 'audience' => ['required', Rule::enum(Audience::class)],
            'kind' => ['sometimes', 'required', Rule::enum(AnnouncementKind::class)],
            'targets' => ['required', 'array', 'list', 'min:1', 'max:300'],
            'targets.*' => ['required', 'string', 'distinct', 'regex:/\A(region|unit|classroom):[1-9][0-9]{0,18}\z/'],
            'attachments' => ['sometimes', 'array', 'list', 'max:'.Attachments::MAX_FILES],
            'attachments.*' => ['required', 'uuid', 'distinct:ignore_case'],
            'requires_acknowledgement' => ['sometimes', 'boolean'],
        ], [
            'title.required' => 'Informe o título do aviso.',
            'body.required' => 'Escreva a mensagem do aviso.',
            'targets.required' => 'Selecione pelo menos um público.',
            'attachments.max' => 'Selecione até '.Attachments::MAX_FILES.' PDFs.',
            'attachments.*.uuid' => 'Selecione os PDFs na lista do acervo.',
            'attachments.*.distinct' => 'Selecione cada PDF uma vez.',
        ]);
        $context = $data['currentContext'];
        $actor = $request->user();
        $targets = $this->audience->selected($actor, $context, $fields['targets']);
        $fields['attachments'] = array_map(strtolower(...), $fields['attachments'] ?? []);
        $this->attachments->selected($actor, $context, $fields['attachments'], Audience::from($fields['audience']), $targets);
        $fields['requires_acknowledgement'] = $request->boolean('requires_acknowledgement');
        $revision = null;
        if ($announcement) {
            $notice = $this->owned($request, $context, $announcement);
            abort_unless($notice->calendar_cancellation_id === null, 404);
            $base = $notice->currentVersion;
            abort_unless($base->number === $version, 409, 'O aviso já tem uma versão mais recente.');
            $revision = ['announcement' => $announcement, 'number' => $version];
            $fields['requires_acknowledgement'] = $base->requires_acknowledgement || $fields['requires_acknowledgement'];
            $this->publication->materialChange($base, $fields);
        }
        $draft = (string) Str::uuid();
        $request->session()->put(self::DRAFT, ['id' => $draft, 'context' => $context->key(), 'fields' => $fields,
            'filters' => $data['filters'], 'revision' => $revision]);

        return redirect()->route('announcements.preview', ['draft' => $draft]);
    }

    public function preview(Request $request, string $draft): View|RedirectResponse
    {
        $data = $this->page($request, 'Prévia do aviso');
        $saved = $this->draft($request, $data['currentContext'], $draft);
        $fields = $saved['fields'];
        try {
            $preview = $this->publication->preview($request->user(), $data['currentContext'], $fields);
        } catch (ValidationException $exception) {
            return redirect($this->editUrl($draft, $saved))->withErrors($exception->errors());
        }
        $request->session()->put(self::DRAFT.'.fingerprint', $preview['fingerprint']);
        $data['filters'] = $saved['filters'];

        return view('announcements.preview', $data + [
            'draft' => $draft, 'fields' => $fields, 'targets' => $preview['targets'],
            'total' => count($preview['recipients']), 'fingerprint' => $preview['fingerprint'],
            'obligationTotal' => count($preview['obligations']), 'revision' => $saved['revision'] ?? null,
            'attachments' => $preview['attachments'], 'editRoute' => $this->editUrl($draft, $saved),
        ]);
    }

    public function publish(Request $request, string $draft): RedirectResponse
    {
        $data = $this->page($request, 'Publicar aviso');
        $context = $data['currentContext'];
        $actor = $request->user();
        $existing = $this->publication->published($actor, $context, $draft);
        if ($existing) {
            return redirect()->route('announcements.published.show', ['announcement' => $existing->public_id]);
        }

        $saved = $this->draft($request, $context, $draft);
        $reviewed = $request->input('reviewed_audience');
        if (! is_string($reviewed) || ! hash_equals($saved['fingerprint'] ?? '', $reviewed) || ! isset($saved['fingerprint'])) {
            return redirect()->route('announcements.preview', ['draft' => $draft])->with('audience_changed', true);
        }
        $revision = $saved['revision'] ?? null;
        try {
            $notice = $this->publication->publish($actor, $context, $draft, $saved['fields'], $reviewed, $revision);
        } catch (ValidationException $exception) {
            return redirect($this->editUrl($draft, $saved))->withErrors($exception->errors());
        }
        if ($notice === null) {
            return redirect()->route('announcements.preview', ['draft' => $draft])->with('audience_changed', true);
        }

        if ($request->session()->get(self::DRAFT.'.id') === $draft) {
            $request->session()->forget(self::DRAFT);
        }
        $this->outbox->deliver($notice->versions()->where('publication_key', $draft)->firstOrFail()->id);

        return redirect()->route('announcements.published.show', ['announcement' => $notice->public_id] + ($revision ? $saved['filters'] : []))
            ->with('status', $revision ? 'Nova versão publicada.' : 'Publicação enviada ao mural.');
    }

    public function published(Request $request): View
    {
        $data = $this->page($request, 'Minhas publicações');
        $announcements = Announcement::publishedBy($request->user()->id, $data['currentContext']->id)->outsideMinutes()
            ->with('currentVersion')->latest('id')->simplePaginate(18);

        return view('announcements.published', $data + compact('announcements'));
    }

    public function publicationDetails(Request $request, string $announcement): View
    {
        $data = $this->page($request, 'Publicação do aviso');
        $notice = $this->owned($request, $data['currentContext'], $announcement);
        $validated = $request->validate(['version' => ['nullable', 'integer', 'min:1']]);
        $versions = $notice->versions()->latest('number')->get(['id', 'number']);
        $current = $versions->first()->number;
        $version = $notice->versions()->where('number', $validated['version'] ?? $current)->with(['targets', 'dispatch'])->firstOrFail();
        $total = $version->deliveries()->count();
        $delivered = $version->deliveries()->whereNotNull('delivered_at')->count();
        $suppressed = $version->deliveries()->whereNotNull('suppressed_at')->count();

        $obligations = $version->obligations()->count();
        $confirmed = $version->obligations()->whereHas('receipts')->count();
        $attachments = $version->number === $current
            ? $this->attachments->visible($request->user(), $data['currentContext'], $version) : collect();

        return view('announcements.publication-details', $data + compact('notice', 'version', 'versions', 'current',
            'total', 'delivered', 'suppressed', 'obligations', 'confirmed', 'attachments'));
    }

    private function owned(Request $request, AccessContext $context, string $id): Announcement
    {
        return Announcement::publishedBy($request->user()->id, $context->id)->outsideMinutes()->where('public_id', $id)->with('region')->firstOrFail();
    }

    private function draft(Request $request, AccessContext $context, string $id): array
    {
        $saved = $request->session()->get(self::DRAFT);
        abort_unless(is_array($saved) && ($saved['id'] ?? null) === $id && ($saved['context'] ?? null) === $context->key(), 404);

        return $saved;
    }

    private function editUrl(string $draft, array $saved): string
    {
        $parameters = ['edit' => $draft] + $saved['filters'];

        return isset($saved['revision'])
            ? route('announcements.revise', ['announcement' => $saved['revision']['announcement']] + $parameters)
            : route('announcements.create', $parameters);
    }

    private function page(Request $request, string $title): array
    {
        $data = $this->pages->data($request, $title, 'announcements');
        $this->audience->publisher($request->user(), $data['currentContext']);
        $priority = $request->query('priority');
        if (is_string($priority) && Priority::tryFrom($priority)) {
            $data['filters']['priority'] = $priority;
        }
        $kind = $request->query('kind');
        if (is_string($kind) && AnnouncementKind::tryFrom($kind)) {
            $data['filters']['kind'] = $kind;
        }

        return $data;
    }
}
