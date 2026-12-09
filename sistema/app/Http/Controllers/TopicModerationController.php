<?php

namespace App\Http\Controllers;

use App\Audit\AuditAction;
use App\Audit\AuditTrail;
use App\Topics\NoPhoneNumber;
use App\Topics\ReportReason;
use App\Topics\TopicAccess;
use App\Topics\TopicActions;
use App\Topics\TopicChange;
use App\Topics\TopicPages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class TopicModerationController extends Controller
{
    public function __construct(
        private readonly TopicAccess $access,
        private readonly TopicActions $actions,
        private readonly TopicPages $pages,
    ) {}

    public function reportForm(Request $request, string $topic, ?string $conversation = null, ?int $message = null): View
    {
        $data = $this->pages->data($request, 'Denunciar conteúdo');
        $actor = $request->user();
        $context = $data['currentContext'];
        $item = $this->access->topics($actor, $context)->where('public_id', $topic)->firstOrFail();
        $thread = $target = null;
        if ($message !== null) {
            $thread = $this->access->conversations($actor, $context)->where('topic_id', $item->id)
                ->where('public_id', $conversation)->firstOrFail();
            $target = $thread->messages()->whereNull('hidden_at')->findOrFail($message);
            AuditTrail::record(AuditAction::TopicConversationViewed, $actor->id, $thread->id, $item->classroom, $context);
        }

        return view('topics.moderation.report', $data + compact('item', 'thread', 'target'));
    }

    public function report(Request $request, string $topic, ?string $conversation = null, ?int $message = null): RedirectResponse
    {
        $data = $this->pages->data($request, 'Denunciar conteúdo');
        $fields = $request->validate(['reason' => ['required', Rule::enum(ReportReason::class)],
            'report_details' => ['nullable', 'string', 'max:500', new NoPhoneNumber]], ['reason.required' => 'Escolha o motivo da denúncia.']);
        $this->actions->report($request->user(), $data['currentContext'], $topic, $conversation, $message,
            ['reason' => $fields['reason'], 'details' => $fields['report_details'] ?? null]);
        $destination = $conversation ? 'topics.conversations.show' : 'topics.show';

        return redirect()->route($destination, array_filter(compact('topic', 'conversation')) + $data['filters'])
            ->with('status', 'Denúncia registrada para a moderação.');
    }

    public function index(Request $request): View
    {
        $data = $this->pages->data($request, 'Moderação de tópicos', TopicAccess::MODERATE);
        $filters = $data['filters'];
        $filters['status'] = $request->validate(['status' => ['nullable', Rule::in(['pending', 'reviewed'])]])['status'] ?? 'pending';
        $reports = $this->access->reports($request->user(), $data['currentContext'])
            ->with(['topic.classroom.localUnit', 'topic.classroom.offering', 'topic.region:id,timezone'])
            ->when(isset($filters['classroom']), fn ($query) => $query->whereRelation('topic', 'classroom_id', $filters['classroom']))
            ->when($filters['status'] === 'pending', fn ($query) => $query->whereNull('reviewed_at'), fn ($query) => $query->whereNotNull('reviewed_at'))
            ->latest('id')->simplePaginate(18)->appends(Arr::except($filters, ['page']));

        return view('topics.moderation.index', array_replace($data, ['reports' => $reports, 'filters' => $filters,
            'classrooms' => $data['classroomOptions']->get()]));
    }

    public function showReport(Request $request, string $report): View
    {
        $data = $this->pages->data($request, 'Analisar denúncia', TopicAccess::MODERATE);
        $case = $this->access->reports($request->user(), $data['currentContext'])->where('public_id', $report)
            ->with(['topic.classroom.localUnit', 'topic.classroom.offering', 'topic.region:id,timezone', 'message'])->firstOrFail();
        AuditTrail::record(AuditAction::TopicReportViewed, $request->user()->id, $case->id, $case->topic->classroom, $data['currentContext']);

        return view('topics.moderation.review', $data + compact('case') + ['statusFilter' => $this->statusFilter($request)]);
    }

    public function review(Request $request, string $report): RedirectResponse
    {
        $data = $this->pages->data($request, 'Analisar denúncia', TopicAccess::MODERATE);
        $status = $this->statusFilter($request);
        $fields = $request->validate(['decision' => ['required', Rule::in(['keep', 'hide'])]]);
        $this->actions->reviewReport($request->user(), $data['currentContext'], $report, $fields['decision']);

        return redirect()->route('topics.moderation.report', compact('report', 'status') + $data['filters'])
            ->with('status', 'Decisão da moderação registrada.');
    }

    public function restoreMessage(Request $request, string $report): RedirectResponse
    {
        $data = $this->pages->data($request, 'Restaurar mensagem', TopicAccess::MODERATE);
        $status = $this->statusFilter($request);
        $this->actions->restoreMessage($request->user(), $data['currentContext'], $report);

        return redirect()->route('topics.moderation.report', compact('report', 'status') + $data['filters'])
            ->with('status', 'Mensagem restaurada na conversa privada.');
    }

    public function hidden(Request $request): View
    {
        $data = $this->pages->data($request, 'Tópicos ocultos', TopicAccess::MODERATE);
        $filters = $data['filters'];
        $topics = $this->access->topics($request->user(), $data['currentContext'], TopicAccess::MODERATE)
            ->with(['classroom.localUnit', 'classroom.offering'])->whereNotNull('hidden_at')
            ->when(isset($filters['classroom']), fn ($query) => $query->where('classroom_id', $filters['classroom']))
            ->latest('hidden_at')->latest('id')->simplePaginate(18)->appends(Arr::except($filters, ['page']));

        return view('topics.moderation.hidden', $data + ['topics' => $topics, 'classrooms' => $data['classroomOptions']->get()]);
    }

    public function topic(Request $request, string $topic): View
    {
        $data = $this->pages->data($request, 'Moderar tópico', TopicAccess::MODERATE);
        $item = $this->access->topics($request->user(), $data['currentContext'], TopicAccess::MODERATE)
            ->where('public_id', $topic)->with(['classroom.localUnit', 'classroom.offering'])->firstOrFail();

        return view('topics.moderation.topic', $data + compact('item'));
    }

    public function changeTopic(Request $request, string $topic): RedirectResponse
    {
        $data = $this->pages->data($request, 'Moderar tópico', TopicAccess::MODERATE);
        $fields = $request->validate(['change' => ['required', Rule::enum(TopicChange::class)]]);
        $this->actions->changeTopic($request->user(), $data['currentContext'], $topic, TopicChange::from($fields['change']));

        return redirect()->route('topics.moderation.topic', compact('topic') + $data['filters'])->with('status', 'Situação do tópico atualizada.');
    }

    private function statusFilter(Request $request): string
    {
        return $request->validate(['status' => ['nullable', Rule::in(['pending', 'reviewed'])]])['status'] ?? 'pending';
    }
}
