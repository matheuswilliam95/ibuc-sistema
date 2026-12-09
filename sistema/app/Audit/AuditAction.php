<?php

namespace App\Audit;

enum AuditAction: string
{
    case ContextActivated = 'access.activate_context';
    case ContextRejected = 'access.context_rejected';
    case AssignmentRequested = 'assignment.request';
    case AssignmentApproved = 'assignment.approve';
    case AssignmentRevoked = 'assignment.revoke';
    case FamilyInvited = 'family.invite';
    case FamilyInvitationAccepted = 'family.accept_invitation';
    case StaffInvited = 'staff.invite';
    case StaffInvitationAccepted = 'staff.accept_invitation';
    case StaffInvitationCancelled = 'staff.cancel_invitation';
    case Login = 'account.login';
    case ContactVerified = 'account.verify_contact';
    case PasswordReset = 'account.reset_password';
    case MfaEnabled = 'account.enable_mfa';
    case MfaVerified = 'account.verify_mfa';
    case MfaRecoveryUsed = 'account.use_mfa_recovery';
    case RepresentationRequested = 'representation.request';
    case RepresentationDecided = 'representation.decide';
    case RepresentationViewed = 'representation.view';
    case RepresentationDisputed = 'representation.dispute';
    case RepresentationDisputeResolved = 'representation.resolve_dispute';
    case GuardianLinkRevoked = 'representation.revoke_link';
    case SupportContactAdded = 'representation.add_contact';
    case EnrollmentRequested = 'enrollment.request';
    case EnrollmentDecided = 'enrollment.decide';
    case EnrollmentTransferred = 'enrollment.transfer';
    case OfferingStarted = 'enrollment.start_offering';
    case StudentProfileViewed = 'student_profile.view';
    case StudentProfileUpdated = 'student_profile.update';
    case CollaboratorProfileViewed = 'collaborator_profile.view';
    case CollaboratorProfileUpdated = 'collaborator_profile.update';
    case RosterViewed = 'classroom.view_roster';
    case FamilyContextViewed = 'family.view_dependent';
    case FileUploaded = 'library.upload';
    case FileViewed = 'library.view';
    case FileDownloaded = 'library.download';
    case FileWithdrawn = 'library.withdraw';
    case AnnouncementPublished = 'announcement.publish';
    case AnnouncementOpened = 'announcement.open';
    case AnnouncementRevised = 'announcement.revise';
    case AcknowledgementConfirmed = 'acknowledgement.confirm';
    case AcknowledgementReminded = 'acknowledgement.remind';
    case AcknowledgementPhoneRecorded = 'acknowledgement.record_phone';
    case TopicPublished = 'topic.publish';
    case TopicConversationViewed = 'topic.view_conversation';
    case TopicMessageSent = 'topic.send_message';
    case TopicReported = 'topic.report';
    case TopicReportViewed = 'topic.view_report';
    case TopicReportReviewed = 'topic.review_report';
    case TopicClosed = 'topic.close';
    case TopicReopened = 'topic.reopen';
    case TopicHidden = 'topic.hide';
    case TopicRestored = 'topic.restore';
    case TopicMessageRestored = 'topic.restore_message';
    case CalendarEventSubmitted = 'calendar.submit_event';
    case CalendarComplementSubmitted = 'calendar.submit_complement';
    case CalendarPastoralConfigured = 'calendar.configure_pastoral';
    case CalendarEventApproved = 'calendar.approve_event';
    case CalendarEventRejected = 'calendar.reject_event';
    case CalendarComplementApproved = 'calendar.approve_complement';
    case CalendarComplementRejected = 'calendar.reject_complement';
}
