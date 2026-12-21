declare namespace App.Enums {
    namespace Housekeeping {
        export type HousekeepingBulkAction =
            | 'mark_clean'
            | 'mark_dirty'
            | 'mark_inspected'
            | 'assign'
            | 'set_priority'
            | 'clear_priority'
            | 'add_remark'
            | 'needs_maintenance';
        export type HousekeepingRefusal =
            | 'remark_too_long'
            | 'out_of_service'
            | 'invalid_transition'
            | 'inspection_required'
            | 'cleaning_in_progress'
            | 'no_open_cleaning'
            | 'invalid_cleaning_times'
            | 'overlapping_cleaning'
            | 'inactive_housekeeper'
            | 'foreign_housekeeper';
        export type HousekeepingStay =
            | 'turnover'
            | 'due_out'
            | 'arriving'
            | 'in_house'
            | 'checked_out'
            | 'vacant';
    }
    namespace GuestRequests {
        export type GuestRequestRefusal =
            | 'invalid_transition'
            | 'stay_not_in_house'
            | 'room_mismatch'
            | 'resolved_on_closed_date'
            | 'note_required'
            | 'no_open_date'
            | 'no_target'
            | 'assignee_not_allowed';
        export type GuestRequestSource =
            | 'in_person'
            | 'phone'
            | 'message'
            | 'concierge';
        export type GuestRequestStatus =
            | 'open'
            | 'in_progress'
            | 'resolved'
            | 'cancelled';
        export type GuestRequestType =
            | 'housekeeping'
            | 'maintenance'
            | 'complaint'
            | 'other';
    }
}
