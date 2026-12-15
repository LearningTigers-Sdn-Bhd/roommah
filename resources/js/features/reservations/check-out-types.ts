export type CheckOutPaymentMethod = {
    id: number;
    name: string;
    type: string;
    requires_reference: boolean;
};

export type CheckOutRowData = {
    unit_id: number;
    label: string;
    guest_name: string | null;
    status: string;
    group: string;
    kind: string;
    ticked: boolean;
    selectable: boolean;
    note: string | null;
    departure_date: string;
    checked_out_date: string | null;
    balance: string;
    collect_amount: string;
    refund_amount: string;
    move_amount: string;
    refund_on_move: string;
    choices: string[];
    default_choice: string | null;
    default_method_id: number | null;
    incoming_scheduled: string[];
    folio_closed: boolean;
    closed_folio_id: number | null;
    can_reopen_folio: boolean;
    can_move_scheduled: boolean;
    pending_lines: {
        id: number;
        description: string;
        amount: string;
        date: string | null;
    }[];
    pending_total: string;
};

export type CheckOutPreviewData = {
    rows: CheckOutRowData[];
    already_out: string[];
    already_cancelled: string[];
    master: {
        folio_id: number;
        label: string;
        balance: string;
        payer_label: string;
        company_name: string | null;
        can_settle_to_city_ledger: boolean;
    } | null;
    summary: {
        collect_total: string;
        refund_total: string;
        move_total: string;
        check_out_count: number;
        settle_count: number;
        projected_master_balance: string | null;
        one_payment_total: string | null;
    };
    payment_methods: CheckOutPaymentMethod[];
    error: string | null;
    audit_pending: { message?: string } | null;
    open_folios: {
        folio_id: number;
        type: string;
        label: string;
        balance: string;
        company_name: string | null;
        can_record_payment: boolean;
    }[];
};

export type CheckOutResultData = {
    checked_out_unit_ids: number[];
    payment_ids: number[];
    collected_total: string;
    refunded_total?: string;
};

export type CheckOutRowSelection = {
    selected: boolean;
    choice: string;
    paymentMethodId: string;
    reference: string;
    idempotencyKey: string;
};
