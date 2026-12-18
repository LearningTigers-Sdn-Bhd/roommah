export type StayViewWindow = {
    from: string;
    to: string;
    today: string;
    business_date: string;
    dates: string[];
};

export type StayViewRoom = {
    row_key: string;
    room_id: number;
    bed_id: number | null;
    number: string;
    bed_label: string | null;
    room_type_id: number;
    room_type_name: string;
    sell_unit: string;
    room_group_id: number | null;
    room_group_name: string | null;
    housekeeping_status: string;
    do_not_disturb: boolean;
};

export type StayViewSegment = {
    row_key: string;
    first_night: string;
    last_night: string;
};

export type StayViewStay = {
    unit_id: number;
    reservation_id: number;
    reference: string;
    group_name: string | null;
    unit_count: number;
    room_type_id: number;
    sell_unit: string;
    status: string;
    arrival_date: string;
    departure_date: string;
    adults: number;
    children: number;
    guest_name: string | null;
    nationality_code: string | null;
    arrival_time: string | null;
    departure_time: string | null;
    source: { id: number; name: string; type: string } | null;
    booked_on: string | null;
    balance_due: boolean | null;
    can_drag: boolean;
    segments: StayViewSegment[];
};

export type StayViewBlock = {
    id: number;
    row_key?: string;
    room_id?: number;
    bed_id?: number | null;
    starts_on: string;
    ends_on: string;
    reason?: string;
    reason_label?: string;
};

export type DashboardTodoItem = {
    kind: string;
    reservation_id?: number;
    reference?: string;
    group_name?: string | null;
    unit_ids?: number[];
    unit_count?: number;
    guest_name?: string | null;
    room_type_name?: string;
    active_count?: number;
    action: string;
    url: string;
};
