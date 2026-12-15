export const statuses = {
    pending: 'Pending',
    submitted: 'Submitted',
    valid: 'Valid',
    invalid: 'Invalid',
    cancelled: 'Cancelled',
};
export const scopes = {
    folio: 'Folio',
    city_ledger: 'City ledger',
    monthly: 'Monthly',
    credit_note: 'Credit or refund note',
};
export type Submission = {
    id: number;
    scope: keyof typeof scopes;
    type: '01' | '02' | '04';
    status: keyof typeof statuses;
    document_number: string;
    folio_id: number | null;
    lhdn_uuid: string | null;
    total_amount: string;
    tax_amount: string;
    failure_reason: string | null;
    sent_at: string | null;
    validated_at: string | null;
};
export type Detail = Submission & {
    ar_invoice_id: number | null;
    original_submission_id: number | null;
    cancelled_at: string | null;
    cancel_reason: string | null;
    last_checked_at: string | null;
};
