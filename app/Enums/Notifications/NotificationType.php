<?php

declare(strict_types=1);

namespace App\Enums\Notifications;

use App\Enums\Staff\PermissionEnum;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum NotificationType: string
{
    case StaffJoined = 'staff_joined';
    case SupportMoneyCorrection = 'support_money_correction';
    case GoLiveRejected = 'go_live_rejected';
    case OnboardingReminder = 'onboarding_reminder';
    case PropertyWentLive = 'property_went_live';
    case NightAuditCompleted = 'night_audit_completed';
    case NightAuditExceptions = 'night_audit_exceptions';
    case NightAuditFailed = 'night_audit_failed';
    case ChannelBookingReceived = 'channel_booking_received';
    case ChannelBookingCancelled = 'channel_booking_cancelled';
    case OnlineBookingReceived = 'online_booking_received';
    case OnlineBookingCancelled = 'online_booking_cancelled';
    case OnlinePaymentNeedsAttention = 'online_payment_needs_attention';
    case OnlineRefundNeedsAttention = 'online_refund_needs_attention';
    case AiChatEscalated = 'ai_chat_escalated';
    case GuestRequestReceived = 'guest_request_received';
    case RoomAssigned = 'room_assigned';
    case RoomNeedsMaintenance = 'room_needs_maintenance';

    /**
     * @return list<NotificationChannel>
     */
    public function channels(): array
    {
        return match ($this) {
            self::NightAuditCompleted, self::NightAuditExceptions, self::NightAuditFailed,
            self::StaffJoined,
            self::SupportMoneyCorrection,
            self::GoLiveRejected,
            self::OnboardingReminder,
            self::PropertyWentLive,
            self::ChannelBookingReceived,
            self::ChannelBookingCancelled => [NotificationChannel::Database, NotificationChannel::Mail],
            self::OnlineBookingReceived,
            self::OnlineBookingCancelled,
            self::OnlinePaymentNeedsAttention,
            self::OnlineRefundNeedsAttention => [NotificationChannel::Database, NotificationChannel::Mail],
            self::AiChatEscalated, self::GuestRequestReceived, self::RoomAssigned, self::RoomNeedsMaintenance => [NotificationChannel::Database],
        };
    }

    public function supportsChannel(NotificationChannel $channel): bool
    {
        return in_array($channel, $this->channels(), true);
    }

    public function defaultEnabled(NotificationChannel $channel): bool
    {
        return $this->supportsChannel($channel);
    }

    public function canOptOut(NotificationChannel $channel): bool
    {
        if (! $this->supportsChannel($channel)) {
            return false;
        }

        return match ($this) {
            self::NightAuditCompleted, self::NightAuditExceptions, self::NightAuditFailed, self::StaffJoined,
            self::ChannelBookingReceived, self::ChannelBookingCancelled,
            self::OnlineBookingReceived, self::OnlineBookingCancelled, self::OnboardingReminder,
            self::GuestRequestReceived, self::RoomAssigned, self::RoomNeedsMaintenance => true,
            self::GoLiveRejected => $channel === NotificationChannel::Mail,
            self::PropertyWentLive, self::SupportMoneyCorrection, self::OnlinePaymentNeedsAttention, self::OnlineRefundNeedsAttention, self::AiChatEscalated => false,
        };
    }

    public function recipientPermission(): ?PermissionEnum
    {
        return match ($this) {
            self::NightAuditCompleted, self::NightAuditExceptions => PermissionEnum::NightAuditReceiveReport,
            self::NightAuditFailed => PermissionEnum::NightAuditRun,
            self::StaffJoined => PermissionEnum::StaffManage,
            self::ChannelBookingReceived, self::ChannelBookingCancelled => PermissionEnum::ReservationsManage,
            self::PropertyWentLive, self::SupportMoneyCorrection, self::GoLiveRejected, self::OnboardingReminder => null,
            self::OnlineBookingReceived, self::OnlineBookingCancelled => PermissionEnum::ReservationsManage,
            self::OnlinePaymentNeedsAttention, self::OnlineRefundNeedsAttention => PermissionEnum::PaymentRefund,
            self::AiChatEscalated => PermissionEnum::FrontDeskView,
            self::GuestRequestReceived => PermissionEnum::GuestRequestsView,
            self::RoomAssigned => PermissionEnum::HousekeepingView,
            self::RoomNeedsMaintenance => PermissionEnum::RoomsBlock,
        };
    }

    public function ownersOnly(): bool
    {
        return match ($this) {
            self::PropertyWentLive, self::SupportMoneyCorrection, self::GoLiveRejected, self::OnboardingReminder => true,
            self::NightAuditCompleted, self::NightAuditExceptions, self::NightAuditFailed, self::StaffJoined,
            self::ChannelBookingReceived, self::ChannelBookingCancelled,
            self::OnlineBookingReceived, self::OnlineBookingCancelled,
            self::OnlinePaymentNeedsAttention, self::OnlineRefundNeedsAttention, self::AiChatEscalated,
            self::GuestRequestReceived, self::RoomAssigned, self::RoomNeedsMaintenance => false,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::NightAuditCompleted => __('Night audit completed'),
            self::NightAuditExceptions => __('Night audit exceptions'),
            self::NightAuditFailed => __('Night audit failed'),
            self::StaffJoined => __('Staff member joined'),
            self::SupportMoneyCorrection => __('Money correction by support'),
            self::GoLiveRejected => __('Property setup needs changes'),
            self::OnboardingReminder => __('Onboarding reminder'),
            self::PropertyWentLive => __('Property went live'),
            self::ChannelBookingReceived => __('Channel booking received'),
            self::ChannelBookingCancelled => __('Channel booking cancelled'),
            self::OnlineBookingReceived => __('Online booking received'),
            self::OnlineBookingCancelled => __('Online booking cancelled'),
            self::OnlinePaymentNeedsAttention => __('Online payment needs attention'),
            self::OnlineRefundNeedsAttention => __('Online refund needs attention'),
            self::AiChatEscalated => __('Guest chat needs attention'),
            self::GuestRequestReceived => __('New guest request'),
            self::RoomAssigned => __('Rooms assigned to you'),
            self::RoomNeedsMaintenance => __('Room needs maintenance'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::NightAuditCompleted => __('Daily totals after a successful close.'),
            self::NightAuditExceptions => __('Daily totals and unresolved issues after close.'),
            self::NightAuditFailed => __('The failed step and how to resume the audit.'),
            self::StaffJoined => __('Sent to staff who can manage staff when someone accepts an invitation.'),
            self::SupportMoneyCorrection => __('Sent to property Owners when support refunds, voids or credits money.'),
            self::GoLiveRejected => __('Sent to the property Owner when a go-live review requests changes.'),
            self::OnboardingReminder => __('Reminds property Owners to finish setup.'),
            self::PropertyWentLive => __('Sent to property Owners when the property goes live.'),
            self::ChannelBookingReceived => __('Sent to staff who manage reservations when an OTA booking arrives.'),
            self::ChannelBookingCancelled => __('Sent to staff who manage reservations when an OTA booking is cancelled.'),
            self::OnlineBookingReceived => __('A guest paid and a booking was made on the booking website.'),
            self::OnlineBookingCancelled => __('A guest cancelled a booking made on the booking website.'),
            self::OnlinePaymentNeedsAttention => __('A guest paid online and no booking could be made, or a payment matched nothing.'),
            self::OnlineRefundNeedsAttention => __('A refund through Curlec failed or needs a person.'),
            self::AiChatEscalated => __('A guest asked to speak to the front desk.'),
            self::GuestRequestReceived => __('A guest sent a request from their stay page.'),
            self::RoomAssigned => __('Sent to the housekeeper when someone else gives them rooms.'),
            self::RoomNeedsMaintenance => __('Sent to staff who can block rooms when a room is flagged.'),
        };
    }

    public function group(): string
    {
        return match ($this) {
            self::NightAuditCompleted, self::NightAuditExceptions, self::NightAuditFailed => __('Night audit'),
            self::ChannelBookingReceived, self::ChannelBookingCancelled => __('Reservations'),
            self::StaffJoined,
            self::SupportMoneyCorrection, self::OnboardingReminder, self::GoLiveRejected, self::PropertyWentLive => __('Account and setup'),
            self::OnlineBookingReceived,
            self::OnlineBookingCancelled,
            self::OnlinePaymentNeedsAttention,
            self::OnlineRefundNeedsAttention => __('Booking website'),
            self::AiChatEscalated, self::GuestRequestReceived => __('Front desk'),
            self::RoomAssigned, self::RoomNeedsMaintenance => __('Housekeeping'),
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::NightAuditCompleted => 'check-circle',
            self::NightAuditExceptions, self::NightAuditFailed => 'alert-triangle',
            self::StaffJoined => 'user-plus',
            self::SupportMoneyCorrection => 'shield',
            self::GoLiveRejected => 'alert-triangle',
            self::OnboardingReminder => 'clock',
            self::PropertyWentLive => 'check-circle',
            self::ChannelBookingReceived => 'calendar-plus',
            self::ChannelBookingCancelled => 'calendar-x',
            self::OnlineBookingReceived => 'calendar-check',
            self::OnlineBookingCancelled => 'calendar-x',
            self::OnlinePaymentNeedsAttention,
            self::OnlineRefundNeedsAttention => 'alert-triangle',
            self::AiChatEscalated => 'message-circle',
            self::GuestRequestReceived => 'message-circle',
            self::RoomAssigned => 'user-plus',
            self::RoomNeedsMaintenance => 'alert-triangle',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::NightAuditCompleted,
            self::NightAuditExceptions,
            self::NightAuditFailed,
            self::StaffJoined,
            self::SupportMoneyCorrection,
            self::GoLiveRejected,
            self::OnboardingReminder,
            self::PropertyWentLive,
            self::ChannelBookingReceived,
            self::ChannelBookingCancelled => 'neutral',
            self::OnlineBookingReceived,
            self::OnlineBookingCancelled, self::AiChatEscalated,
            self::GuestRequestReceived, self::RoomAssigned, self::RoomNeedsMaintenance => 'neutral',
            self::OnlinePaymentNeedsAttention,
            self::OnlineRefundNeedsAttention => 'danger',
        };
    }
}
