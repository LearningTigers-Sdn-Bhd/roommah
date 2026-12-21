export type AuditRun = {
    id: number;
    business_date: string;
    attempt: number;
    status: string;
    actor_name: string | null;
    trigger: string;
    force_reason: string | null;
    started_at: string;
    completed_at: string | null;
    steps: {
        step: string;
        status: string | null;
        processed_count: number;
        failed_count: number;
        message: string | null;
    }[];
    exceptions: {
        id: number;
        type: string;
        message: string;
        resolved_at: string | null;
        resolution_reason: string | null;
    }[];
};
export type Issue = {
    label: string;
    detail: string;
    allowed_actions: string[];
    reservation_unit_id: number | null;
    exception_id: number | null;
    folio_id: number | null;
    audit_date: string | null;
    amount: string | null;
    facility_booking_id: number | null;
    no_show_fee: string | null;
};
export type AuditPanel = {
    business_date: { id: number; date: string; status: string } | null;
    local_time: string;
    status: string;
    blocker_count: number;
    warning_count: number;
    next_scheduled_close: string | null;
    groups: {
        label: string;
        severity: string;
        reservation_id: number;
        advice: string | null;
        entries: Issue[];
    }[];
    audit: AuditRun | null;
    previous_result: AuditRun | null;
    can_run: boolean;
    can_force: boolean;
    can_resume: boolean;
    bookings: Record<number, { guest: string | null; reference: string }>;
    guests: Record<number, string>;
    events: {
        exception_id: number;
        event_id: number;
        event: string;
        detail: string;
    }[];
    payment_methods: {
        id: number;
        name: string;
        requires_reference: boolean;
    }[];
};
