<?php

namespace App\Http\Controllers;

use App\Access\AccessContext;
use App\Access\AccessControl;
use App\Announcements\Acknowledgements;
use App\Announcements\AudienceResolver;
use App\Announcements\Inbox;
use App\Attendance\AbsenceFollowups;
use App\Attendance\AttendanceAccess;
use App\Calendar\CalendarAccess;
use App\Calendar\CalendarScope;
use App\Materials\MaterialAccess;
use App\Materials\OrderStatus;
use App\Models\AccessAssignment;
use App\Models\GuardianLink;
use App\Models\User;
use App\Organization\ResponsibilityAccess;
use App\Organization\SecretaryDashboard;
use App\Profiles\ProfilePages;
use App\Representation\FamilyPower;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class CommunityHomeController extends Controller
{
    private const SUMMARY_LIMIT = 3;

    public function __construct(
        private readonly ProfilePages $pages,
        private readonly AccessControl $access,
        private readonly CalendarAccess $calendar,
        private readonly AttendanceAccess $attendance,
        private readonly MaterialAccess $materials,
        private readonly Acknowledgements $acknowledgements,
        private readonly Inbox $inbox,
    ) {}

    public function family(Request $request): View
    {
        $data = $this->pages->data($request, 'Minha família', 'family-home');
        $binding = $data['binding'];
        abort_unless($binding instanceof GuardianLink && $binding->allows(FamilyPower::View), 403);
        $actor = $request->user();
        $context = $data['currentContext'];
        $dependents = $this->access->viewableDependents($actor)->with('dependent:id,name')->orderBy('id')->get()->sortBy('dependent.name');
        $scopes = $this->calendar->scopes($actor, $context);
        $timezone = $scopes[array_key_first($scopes)]->timezone ?? CalendarScope::DEFAULT_TIMEZONE;
        $nextEvent = $this->calendar->occurrences($context, $scopes)->whereNull('cancellation_id')
            ->where('starts_at', '>=', now()->toIso8601String())->with(['event', 'revision'])->oldest('starts_at')->oldest('id')->first();
        $orders = $this->materials->orders($actor, $context, fulfillment: false)
            ->whereNotIn('status', [OrderStatus::Delivered->value, OrderStatus::Cancelled->value])
            ->orderByRaw('CASE WHEN status IN (?, ?) THEN 0 ELSE 1 END', [OrderStatus::Ready->value, OrderStatus::Partial->value])
            ->latest('id')->limit(self::SUMMARY_LIMIT)->get();
        $pendingAcknowledgements = $this->pendingAcknowledgements($actor, $context);

        return view('home.family', $data + compact('dependents', 'nextEvent', 'timezone', 'orders', 'pendingAcknowledgements'));
    }

    public function work(Request $request, SecretaryDashboard $secretary): View
    {
        $data = $this->pages->data($request, 'Meu trabalho', 'work-home');
        $binding = $data['binding'];
        abort_unless($binding instanceof AccessAssignment, 403);
        $actor = $request->user();
        $context = $data['currentContext'];
        $canDraft = $binding->classroom_id !== null && $this->attendance->canDraft($actor, $context);
        $calls = $canDraft ? $this->attendance->pendingOccurrences($actor, $context)->with(['event', 'revision'])
            ->latest('starts_at')->latest('id')->limit(self::SUMMARY_LIMIT)->get() : null;

        $canFulfill = $binding->scope === 'unit' && $this->access->permits($actor, $context, 'orders.fulfill');
        $deliveries = $canFulfill ? $this->materials->orders($actor, $context, fulfillment: true)
            ->whereIn('status', [OrderStatus::Ready->value, OrderStatus::Partial->value])
            ->with(['beneficiary:id,name', 'requester:id,name'])->oldest('id')->limit(self::SUMMARY_LIMIT)->get() : null;
        $pendingAcknowledgements = $this->pendingAcknowledgements($actor, $context);
        if ($binding->role === 'secretary' && ($unit = $binding->localUnit)) {
            return view('home.secretary', $data + [
                'unit' => $unit,
                'secretarySections' => $secretary->sections($actor, $context, $binding, $unit),
            ] + compact('deliveries', 'pendingAcknowledgements'));
        }

        $canFollowUp = $this->access->permits($actor, $context, AbsenceFollowups::MANAGE);
        $canTrackAcknowledgements = $this->access->permits($actor, $context, AudienceResolver::PUBLISH);
        $canReviewCalendar = $this->calendar->reviewUnit($actor, $context) !== null;
        $canManageOrganization = $this->access->permits($actor, $context, 'organization.manage');
        $canReadWorkCalendar = $this->access->permits($actor, $context, CalendarAccess::VIEW);
        $responsibilityUnit = $binding->localUnit;
        if ($responsibilityUnit && ! app(ResponsibilityAccess::class)->canView($binding, $responsibilityUnit)) {
            $responsibilityUnit = null;
        }

        return view('home.work', $data + compact('calls', 'deliveries', 'pendingAcknowledgements', 'canFollowUp',
            'canTrackAcknowledgements', 'canReviewCalendar', 'canManageOrganization', 'canReadWorkCalendar', 'responsibilityUnit'));
    }

    private function pendingAcknowledgements(User $actor, AccessContext $context): ?Collection
    {
        if (! $this->acknowledgements->canConfirm($actor, $context)) {
            return null;
        }

        return $this->inbox->pendingAcknowledgements($actor, $context)->with('version.announcement')
            ->latest('delivered_at')->latest('id')->limit(self::SUMMARY_LIMIT)->get();
    }
}
