<?php

namespace App\Audit;

use App\Access\AccessControl;
use App\Access\DemoAccounts;
use App\Accounts\AccountSession;
use App\Topics\TopicChange;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class RejectedOperationAudit
{
    public static function record(Request $request, Response $response): void
    {
        $result = match ($response->getStatusCode()) {
            401, 403, 404 => AuditResult::Denied,
            409 => AuditResult::Conflict,
            422 => AuditResult::Invalid,
            default => ($response->exception ?? null) instanceof ValidationException ? AuditResult::Invalid : null,
        };
        if ($result === null || ($action = self::action($request)) === null) {
            return;
        }

        $actor = app(AccountSession::class)->user($request);
        $demo = $request->user();
        if (! $actor && $demo?->is_active && isset(DemoAccounts::NAMES[$demo->demo_code])) {
            $actor = $demo;
        }
        $context = $scope = null;
        if ($actor && $request->session()->has(AccessControl::SESSION_KEY)) {
            $access = app(AccessControl::class);
            try {
                $context = $access->current($actor);
                $scope = $access->resolve($actor, $context);
            } catch (HttpException $exception) {
                if ($exception->getStatusCode() !== 403) {
                    throw $exception;
                }
                $context = null;
            }
        }

        AuditTrail::record($action, $actor?->id, scope: $scope, context: $context, result: $result);
    }

    private static function action(Request $request): ?AuditAction
    {
        return match ($request->route()?->getName()) {
            'access.activate' => AuditAction::ContextActivated,
            'access.leadership.store' => AuditAction::AssignmentRequested,
            'access.leadership.approve' => AuditAction::AssignmentApproved,
            'access.revoke', 'access.revoke.regional' => AuditAction::AssignmentRevoked,
            'access.roster' => AuditAction::RosterViewed,
            'access.family' => AuditAction::FamilyContextViewed,
            'accounts.authenticate' => AuditAction::Login,
            'accounts.pilot.store' => AuditAction::PilotAccountCreated,
            'accounts.pilot.contexts.store' => AuditAction::AssignmentApproved,
            'accounts.pilot.contexts.revoke' => AuditAction::AssignmentRevoked,
            'accounts.credentials.email' => AuditAction::AccountEmailChangeRequested,
            'accounts.credentials.password' => AuditAction::AccountPasswordChanged,
            'accounts.invitations.store' => AuditAction::FamilyInvited,
            'accounts.accept' => AuditAction::FamilyInvitationAccepted,
            'accounts.staff.store' => AuditAction::StaffInvited,
            'accounts.staff.cancel' => AuditAction::StaffInvitationCancelled,
            'accounts.staff.approve' => AuditAction::AssignmentApproved,
            'accounts.accept-staff' => AuditAction::StaffInvitationAccepted,
            'accounts.accept-leadership' => AuditAction::LeadershipInvitationAccepted,
            'accounts.verify' => AuditAction::ContactVerified,
            'accounts.reset-password' => AuditAction::PasswordReset,
            'accounts.mfa.enable' => AuditAction::MfaEnabled,
            'accounts.mfa.verify' => AuditAction::MfaVerified,
            'accounts.mfa.use-recovery' => AuditAction::MfaRecoveryUsed,
            'representation.request.store' => AuditAction::RepresentationRequested,
            'representation.review.show', 'representation.review.contacts.create', 'representation.review.action.form' => AuditAction::RepresentationViewed,
            'representation.review.decide' => AuditAction::RepresentationDecided,
            'representation.review.contacts.store' => AuditAction::SupportContactAdded,
            'representation.review.action' => match ($request->route('operation')) {
                'contestar' => AuditAction::RepresentationDisputed,
                'resolver' => AuditAction::RepresentationDisputeResolved,
                'encerrar' => AuditAction::GuardianLinkRevoked,
                default => null,
            },
            'enrollment.family.store' => AuditAction::EnrollmentRequested,
            'enrollment.staff.decide' => AuditAction::EnrollmentDecided,
            'enrollment.staff.transfer' => AuditAction::EnrollmentTransferred,
            'enrollment.staff.start' => AuditAction::OfferingStarted,
            'enrollment.staff.signed-document' => AuditAction::EnrollmentSignedDocumentOpened,
            'waitlist.settings.update' => AuditAction::WaitlistConfigured,
            'waitlist.pause' => AuditAction::WaitlistPaused,
            'waitlist.entries.show', 'waitlist.entries.enroll.form', 'waitlist.entries.signature.form' => AuditAction::WaitlistEntryViewed,
            'waitlist.entries.prepare' => AuditAction::WaitlistEnrollmentPrepared,
            'waitlist.entries.sheet' => AuditAction::WaitlistEnrollmentSheetViewed,
            'waitlist.entries.enroll' => AuditAction::WaitlistEntryEnrolled,
            'waitlist.entries.contact' => AuditAction::WaitlistEntryContactUpdated,
            'waitlist.entries.consent.withdraw' => AuditAction::WaitlistConsentWithdrawn,
            'waitlist.entries.remove' => AuditAction::WaitlistEntryRemoved,
            'access.person', 'profiles.students.show', 'profiles.students.edit' => AuditAction::StudentProfileViewed,
            'profiles.students.update' => AuditAction::StudentProfileUpdated,
            'profiles.collaborators.show', 'profiles.collaborators.edit' => AuditAction::CollaboratorProfileViewed,
            'profiles.collaborators.update' => AuditAction::CollaboratorProfileUpdated,
            'library.store' => AuditAction::FileUploaded,
            'library.show', 'library.withdraw.form' => AuditAction::FileViewed,
            'library.download' => AuditAction::FileDownloaded,
            'library.withdraw' => AuditAction::FileWithdrawn,
            'announcements.publish' => AuditAction::AnnouncementPublished,
            'announcements.show' => AuditAction::AnnouncementOpened,
            'announcements.revise', 'announcements.revise.review' => AuditAction::AnnouncementRevised,
            'announcements.acknowledgements.confirm' => AuditAction::AcknowledgementConfirmed,
            'announcements.acknowledgements.remind' => AuditAction::AcknowledgementReminded,
            'announcements.acknowledgements.phone.store' => AuditAction::AcknowledgementPhoneRecorded,
            'topics.store' => AuditAction::TopicPublished,
            'topics.conversations.show', 'topics.conversations.reply' => AuditAction::TopicConversationViewed,
            'topics.conversations.send', 'topics.conversations.store' => AuditAction::TopicMessageSent,
            'topics.report.store', 'topics.report.message.store' => AuditAction::TopicReported,
            'topics.moderation.report' => AuditAction::TopicReportViewed,
            'topics.moderation.review' => AuditAction::TopicReportReviewed,
            'topics.moderation.change-topic' => is_string($request->input('change'))
                ? TopicChange::tryFrom($request->input('change'))?->auditAction() : null,
            'topics.moderation.restore-message' => AuditAction::TopicMessageRestored,
            'calendar.store' => AuditAction::CalendarEventSubmitted,
            'calendar.complements.store' => AuditAction::CalendarComplementSubmitted,
            'calendar.occurrences.update' => AuditAction::CalendarOccurrenceEditSubmitted,
            'calendar.occurrences.cancel.store' => AuditAction::CalendarOccurrenceCancelled,
            'calendar.registrations.store', 'calendar.registrations.delegated.store' => AuditAction::EventRegistrationSubmitted,
            'calendar.registrations.update' => AuditAction::EventRegistrationConfigured,
            'calendar.registrations.roster' => AuditAction::EventRegistrationRosterViewed,
            'calendar.attendance.store' => AuditAction::AttendanceListGenerated,
            'calendar.attendance.show', 'calendar.attendance.history' => AuditAction::AttendanceListViewed,
            'calendar.attendance.save' => AuditAction::AttendanceDraftSaved,
            'calendar.attendance.close' => AuditAction::AttendanceListClosed,
            'calendar.attendance.correct' => AuditAction::AttendanceMarkCorrected,
            'calendar.attendance.lesson.store' => AuditAction::AttendanceLessonRecorded,
            'calendar.followups.index', 'calendar.followups.show', 'calendar.followups.create' => AuditAction::AbsenceContactsViewed,
            'calendar.followups.store' => AuditAction::AbsenceContactAttempted,
            'calendar.staff.configure' => AuditAction::StaffRegistrationConfigured,
            'calendar.staff.invite', 'calendar.staff.register' => AuditAction::StaffParticipationRecorded,
            'calendar.staff.index', 'calendar.staff.attendance' => AuditAction::StaffRosterViewed,
            'calendar.staff.attendance.save' => AuditAction::StaffAttendanceRecorded,
            'calendar.minutes.index', 'calendar.minutes.show' => AuditAction::MeetingMinutesViewed,
            'calendar.minutes.store' => AuditAction::MeetingDecisionPublished,
            'calendar.minutes.revise' => AuditAction::MeetingDecisionRevised,
            'orders.fulfillment.catalog.store', 'orders.fulfillment.catalog.update' => AuditAction::MaterialCatalogUpdated,
            'orders.store' => AuditAction::MaterialOrderRequested,
            'orders.show', 'orders.fulfillment.show', 'orders.fulfillment.index' => AuditAction::MaterialOrderViewed,
            'orders.transition', 'orders.fulfillment.transition' => AuditAction::MaterialOrderUpdated,
            'orders.fulfillment.delivery.preview', 'orders.fulfillment.delivery.store' => AuditAction::MaterialDeliveryRecorded,
            'treasury.expenses.store', 'treasury.expenses.update' => AuditAction::TreasuryExpenseSaved,
            'treasury.expenses.pay' => AuditAction::TreasuryPaymentRecorded,
            'treasury.documents.store' => AuditAction::TreasuryDocumentSubmitted,
            'treasury.documents.review' => AuditAction::TreasuryDocumentReviewed,
            'treasury.documents.file' => AuditAction::TreasuryFileOpened,
            'treasury.export' => AuditAction::TreasuryExported,
            'calendar.pastoral.update' => AuditAction::CalendarPastoralConfigured,
            'calendar.pastoral.decide' => match ([$request->route('kind'), $request->input('decision')]) {
                ['evento', 'approve'] => AuditAction::CalendarEventApproved,
                ['evento', 'reject'] => AuditAction::CalendarEventRejected,
                ['orientacao', 'approve'] => AuditAction::CalendarComplementApproved,
                ['orientacao', 'reject'] => AuditAction::CalendarComplementRejected,
                ['alteracao', 'approve'] => AuditAction::CalendarOccurrenceEdited,
                ['alteracao', 'reject'] => AuditAction::CalendarOccurrenceEditRejected,
                default => null,
            },
            default => null,
        };
    }
}
