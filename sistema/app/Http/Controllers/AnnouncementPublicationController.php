<?php

namespace App\Http\Controllers;

use App\Access\AccessContext;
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
use Illuminate\View\View;

final class AnnouncementPublicationController extends Controller
{
    private const DRAFT = 'ibuc.announcement_draft';

    public function __construct(
        private readonly AudienceResolver $audience,
        private readonly Publication $publication,
        private readonly Outbox $outbox,
        private readonly ProfilePages $pages,
    ) {}

    public function create(Request $request): View
    {
        $data = $this->page($request, 'Novo aviso');
        $options = $this->audience->options($request->user(), $data['currentContext']);
        $draftId = $request->query('edit');
        $fields = is_string($draftId) ? $this->draft($request, $data['currentContext'], $draftId)['fields'] : [];

        return view('announcements.create', $data + compact('options', 'fields'));
    }

    public function review(Request $request): RedirectResponse
    {
        $data = $this->page($request, 'Novo aviso');
        $fields = $request->validate([
            'title' => ['required', 'string', 'max:140'], 'body' => ['required', 'string', 'max:4000'],
            'priority' => ['required', Rule::enum(Priority::class)], 'audience' => ['required', Rule::enum(Audience::class)],
            'targets' => ['required', 'array', 'list', 'min:1', 'max:300'],
            'targets.*' => ['required', 'string', 'distinct', 'regex:/\A(region|unit|classroom):[1-9][0-9]{0,18}\z/'],
        ], [
            'title.required' => 'Informe o título do aviso.',
            'body.required' => 'Escreva a mensagem do aviso.',
            'targets.required' => 'Selecione pelo menos um público.',
        ]);
        $context = $data['currentContext'];
        $this->audience->selected($request->user(), $context, $fields['targets']);
        $draft = (string) Str::uuid();
        $request->session()->put(self::DRAFT, ['id' => $draft, 'context' => $context->key(), 'fields' => $fields, 'filters' => $data['filters']]);

        return redirect()->route('announcements.preview', ['draft' => $draft]);
    }

    public function preview(Request $request, string $draft): View
    {
        $data = $this->page($request, 'Prévia do aviso');
        $saved = $this->draft($request, $data['currentContext'], $draft);
        $fields = $saved['fields'];
        $preview = $this->publication->preview($request->user(), $data['currentContext'], $fields);
        $request->session()->put(self::DRAFT.'.fingerprint', $preview['fingerprint']);
        $data['filters'] = $saved['filters'];

        return view('announcements.preview', $data + [
            'draft' => $draft, 'fields' => $fields, 'targets' => $preview['targets'],
            'total' => count($preview['recipients']), 'fingerprint' => $preview['fingerprint'],
        ]);
    }

    public function publish(Request $request, string $draft): RedirectResponse
    {
        $data = $this->page($request, 'Publicar aviso');
        $context = $data['currentContext'];
        $actor = $request->user();
        $existing = Announcement::publishedBy($actor->id, $context->id)->where('public_id', $draft)->first();
        if ($existing) {
            return redirect()->route('announcements.published.show', ['announcement' => $existing->public_id]);
        }

        $saved = $this->draft($request, $context, $draft);
        $reviewed = $request->input('reviewed_audience');
        if (! is_string($reviewed) || ! hash_equals($saved['fingerprint'] ?? '', $reviewed) || ! isset($saved['fingerprint'])) {
            return redirect()->route('announcements.preview', ['draft' => $draft])->with('audience_changed', true);
        }
        $notice = $this->publication->publish($actor, $context, $draft, $saved['fields'], $reviewed);
        if ($notice === null) {
            return redirect()->route('announcements.preview', ['draft' => $draft])->with('audience_changed', true);
        }

        if ($request->session()->get(self::DRAFT.'.id') === $draft) {
            $request->session()->forget(self::DRAFT);
        }
        $this->outbox->deliver($notice->currentVersion->id);

        return redirect()->route('announcements.published.show', ['announcement' => $notice->public_id])->with('status', 'Aviso publicado.');
    }

    public function published(Request $request): View
    {
        $data = $this->page($request, 'Meus avisos publicados');
        $announcements = Announcement::publishedBy($request->user()->id, $data['currentContext']->id)
            ->with('currentVersion')->latest('id')->simplePaginate(18);

        return view('announcements.published', $data + compact('announcements'));
    }

    public function publicationDetails(Request $request, string $announcement): View
    {
        $data = $this->page($request, 'Publicação do aviso');
        $notice = Announcement::publishedBy($request->user()->id, $data['currentContext']->id)
            ->where('public_id', $announcement)->with(['region', 'currentVersion.targets', 'currentVersion.dispatch'])->firstOrFail();
        $version = $notice->currentVersion;
        $total = $version->deliveries()->count();
        $delivered = $version->deliveries()->whereNotNull('delivered_at')->count();
        $suppressed = $version->deliveries()->whereNotNull('suppressed_at')->count();

        return view('announcements.publication-details', $data + compact('notice', 'version', 'total', 'delivered', 'suppressed'));
    }

    private function draft(Request $request, AccessContext $context, string $id): array
    {
        $saved = $request->session()->get(self::DRAFT);
        abort_unless(is_array($saved) && ($saved['id'] ?? null) === $id && ($saved['context'] ?? null) === $context->key(), 404);

        return $saved;
    }

    private function page(Request $request, string $title): array
    {
        $data = $this->pages->data($request, $title, 'announcements');
        $this->audience->publisher($request->user(), $data['currentContext']);
        $priority = $request->query('priority');
        if (is_string($priority) && Priority::tryFrom($priority)) {
            $data['filters']['priority'] = $priority;
        }

        return $data;
    }
}
