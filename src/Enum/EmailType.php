<?php declare(strict_types=1);

namespace App\Enum;

enum EmailType: string
{
    case VerificationRequest = 'verification_request';
    case Welcome = 'welcome';
    case PasswordResetRequest = 'password_reset_request';
    case NotificationRsvpAggregated = 'notification_rsvp_aggregated';
    case NotificationMessage = 'notification_message';
    case NotificationEventCanceled = 'notification_event_canceled';
    case Announcement = 'announcement';
    case SupportNotification = 'support_notification';
    case SupportResponse = 'support_response';
    case SupportEmailVerify = 'support_email_verify';
    case SupportInvitation = 'support_invitation';
    case AdminNotification = 'admin_notification';
    case EventReminder = 'event_reminder';
    case UpcomingEvents = 'upcoming_events';
    case EventComment = 'event_comment';
    case SeriesRescheduled = 'series_rescheduled';
    case ItemReportReceipt = 'item_report_receipt';
    case ItemReportDecision = 'item_report_decision';
    case ModerationWarning = 'moderation_warning';
    case MemberRestricted = 'member_restricted';
    case ModerationAction = 'moderation_action';
    case ModerationDecision = 'moderation_decision';
    case AccountDeletion = 'account_deletion';
    case TopicReply = 'topic_reply';
    case EventAnnouncement = 'event_announcement';
    case EventCommentDigest = 'event_comment_digest';
}
