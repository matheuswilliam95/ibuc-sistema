<?php

namespace App\Http\Controllers;

use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Topics\NoPhoneNumber;
use App\Topics\TopicAccess;
use App\Topics\TopicActions;
use App\Topics\TopicPages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\View\View;

final class TopicConversationController extends Controller
{
    public function __construct(
        private readonly TopicAccess $access,
        private readonly TopicActions $actions,
        private readonly TopicPages $pages,
    ) {}

    public function index(Request $request): View
    {
        $data = $this->pages->data($request, 'Conversas privadas', TopicAccess::CONVERSE);
        $actor = $request->user();
        $context = $data['currentContext'];
        $filters = Arr::except($data['filters'], ['q']);
        $topicId = $request->validate(['topic' => ['nullable', 'uuid']])['topic'] ?? null;
        $item = $topicId ? $this->access->topics($actor, $context, TopicAccess::CONVERSE)->where('public_id', $topicId)->firstOrFail() : null;
        $conversations = $this->access->conversations($actor, $context)
            ->with(['topic.classroom.localUnit', 'topic.classroom.offering', 'topic.region:id,timezone'])
            ->when($context->kind === 'assignment', fn ($query) => $query->with(['guardianLink.dependent:id,name', 'familyUser:id,name']))
            ->when($item, fn ($query) => $query->where('topic_id', $item->id))
            ->when(isset($filters['classroom']), fn ($query) => $query->whereRelation('topic', 'classroom_id', $filters['classroom']))
            ->latest('last_message_at')->latest('id')->simplePaginate(18)
            ->appends(Arr::except($filters, ['page']) + array_filter(['topic' => $topicId]));

        return view('topics.conversations.index', array_replace($data, compact('item', 'conversations', 'filters')));
    }

    public function show(Request $request, string $topic, string $conversation): View
    {
        $data = $this->pages->data($request, 'Conversa privada', TopicAccess::CONVERSE);
        $loaded = $this->conversation($request, $data, $topic, $conversation);
        $thread = $loaded['thread'];
        $item = $loaded['item'];
        $canReply = $item->acceptsReplies() && ($data['currentContext']->kind === 'family' || $this->access->familyStillEligible($thread, $item));
        $messages = $thread->messages()->with('author:id,name')->latest('id')->simplePaginate(20, pageName: 'messages')
            ->appends($data['filters']);
        AuditTrail::record(AuditAction::TopicConversationViewed, $request->user()->id, $thread->id, $item->classroom, $data['currentContext']);

        return view('topics.conversations.show', $data + $loaded + compact('messages', 'canReply'));
    }

    public function create(Request $request, string $topic, ?string $conversation = null): View
    {
        $data = $this->pages->data($request, 'Escrever resposta privada', TopicAccess::CONVERSE);
        $loaded = $this->conversation($request, $data, $topic, $conversation);
        $item = $loaded['item'];
        abort_unless($item->acceptsReplies(), 409, 'As respostas deste tópico estão encerradas.');
        if ($data['currentContext']->kind === 'assignment') {
            abort_unless($this->access->familyStillEligible($loaded['thread'], $item), 409, 'O vínculo desta conversa com a turma encerrou.');
        }

        return view('topics.conversations.create', $data + $loaded);
    }

    public function store(Request $request, string $topic, ?string $conversation = null): RedirectResponse
    {
        $data = $this->pages->data($request, 'Escrever resposta privada', TopicAccess::CONVERSE);
        $fields = $request->validate(['message_body' => ['required', 'string', 'max:2000', new NoPhoneNumber], 'request_key' => ['required', 'uuid']],
            ['message_body.required' => 'Escreva a resposta para enviar.']);
        $thread = $this->actions->send($request->user(), $data['currentContext'], $topic, $conversation,
            ['body' => $fields['message_body'], 'request_key' => $fields['request_key']]);

        return redirect()->route('topics.conversations.show', ['topic' => $topic, 'conversation' => $thread->public_id] + $data['filters'])
            ->with('status', 'Resposta enviada em privado.');
    }

    private function conversation(Request $request, array $data, string $topic, ?string $conversation): array
    {
        $context = $data['currentContext'];
        abort_unless($conversation || $context->kind === 'family', 403);
        $item = $this->access->topics($request->user(), $context, TopicAccess::CONVERSE)->where('public_id', $topic)
            ->with(['classroom.localUnit', 'classroom.offering', 'region:id,timezone'])->firstOrFail();
        $thread = $conversation ? $this->access->conversations($request->user(), $context)->where('topic_id', $item->id)
            ->where('public_id', $conversation)->firstOrFail() : null;

        return compact('item', 'thread');
    }
}
