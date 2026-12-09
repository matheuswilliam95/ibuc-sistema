<?php

namespace App\Http\Controllers;

use App\Access\AccessControl;
use App\Profiles\ProfilePages;
use App\Topics\NoPhoneNumber;
use App\Topics\TopicAccess;
use App\Topics\TopicActions;
use App\Topics\TopicPages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\View\View;

final class ClassroomTopicController extends Controller
{
    public function __construct(
        private readonly AccessControl $permissions,
        private readonly TopicAccess $access,
        private readonly TopicActions $actions,
        private readonly TopicPages $pages,
    ) {}

    public function index(Request $request): View
    {
        $data = $this->pages->data($request, 'Tópicos de turma');
        $actor = $request->user();
        $context = $data['currentContext'];
        $filters = $data['filters'];
        $topics = $this->access->topics($actor, $context)->with(['classroom.localUnit', 'classroom.offering', 'region:id,timezone'])
            ->when(isset($filters['classroom']), fn ($query) => $query->where('classroom_id', $filters['classroom']))
            ->when(isset($filters['q']), fn ($query) => $query->where('title', 'ilike', ProfilePages::namePattern($filters['q'])))
            ->latest('id')->simplePaginate(18)->appends(Arr::except($filters, ['page']));

        return view('topics.index', $data + ['topics' => $topics, 'classrooms' => $data['classroomOptions']->get(),
            'canPublish' => $this->permissions->permits($actor, $context, TopicAccess::PUBLISH),
            'canConverse' => $this->permissions->permits($actor, $context, TopicAccess::CONVERSE),
            'canModerate' => $this->permissions->permits($actor, $context, TopicAccess::MODERATE)]);
    }

    public function create(Request $request): View
    {
        $data = $this->pages->data($request, 'Novo tópico', TopicAccess::PUBLISH);

        return view('topics.create', $data + ['classrooms' => $data['classroomOptions']->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->pages->data($request, 'Novo tópico', TopicAccess::PUBLISH);
        $fields = $request->validate([
            'classroom_id' => ['required', 'integer', 'min:1'], 'request_key' => ['required', 'uuid'],
            'topic_title' => ['required', 'string', 'max:140', new NoPhoneNumber],
            'topic_body' => ['required', 'string', 'max:4000', new NoPhoneNumber],
        ], ['classroom_id.required' => 'Escolha a turma.', 'topic_title.required' => 'Informe o título do tópico.',
            'topic_body.required' => 'Escreva o texto do tópico.']);
        $item = $this->actions->publish($request->user(), $data['currentContext'], [
            'classroom_id' => (int) $fields['classroom_id'], 'request_key' => $fields['request_key'],
            'title' => $fields['topic_title'], 'body' => $fields['topic_body'],
        ]);

        return redirect()->route('topics.show', ['topic' => $item->public_id] + $data['filters'])->with('status', 'Tópico publicado para a turma.');
    }

    public function show(Request $request, string $topic): View
    {
        $data = $this->pages->data($request, 'Tópico da turma');
        $actor = $request->user();
        $context = $data['currentContext'];
        $item = $this->access->topics($actor, $context)->where('public_id', $topic)
            ->with(['classroom.localUnit', 'classroom.offering', 'author:id,name', 'region:id,timezone'])->firstOrFail();
        $canConverse = $this->permissions->permits($actor, $context, TopicAccess::CONVERSE);
        $conversation = $context->kind === 'family' && $canConverse
            ? $this->access->conversations($actor, $context)->where('topic_id', $item->id)->first() : null;

        return view('topics.show', $data + compact('item', 'canConverse', 'conversation')
            + ['canModerate' => $this->permissions->permits($actor, $context, TopicAccess::MODERATE)]);
    }
}
