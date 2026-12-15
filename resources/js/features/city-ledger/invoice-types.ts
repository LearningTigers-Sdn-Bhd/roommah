export type DocumentRow = {
    id: number;
    number: string;
    type: 'invoice' | 'credit_note';
    typeLabel: string;
    companyId: number;
    companyName: string;
    issuedOn: string;
    dueOn: string | null;
    amount: string;
    balance: string | null;
    status: string;
    statusLabel: string;
    overdue: boolean;
};
export type Invoice = DocumentRow & {
    folioId: number | null;
    folioNumber: string | null;
    reservationId: number | null;
    originalId: number | null;
    eventId: number | null;
    credited: string;
    reason: string | null;
    lines: { description: string; amount: string }[];
    creditNotes: {
        id: number;
        number: string;
        issuedOn: string;
        amount: string;
        reason: string | null;
        status: string;
    }[];
    allocations: {
        receipt: string;
        receivedOn: string;
        amount: string;
        id: number;
        paymentId: number;
    }[];
    blockedBy: string[];
    canVoid: boolean;
    canReopen: boolean;
    canCreditNote: boolean;
};
export type InvoiceProps = {
    invoice: Invoice;
    canCreditNote: boolean;
    canVoidInvoice: boolean;
    canVoidCreditNote: boolean;
    canReverseAllocations: boolean;
    openCreditDialog: boolean;
};
