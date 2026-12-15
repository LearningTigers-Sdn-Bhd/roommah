export type Account = { id: number; name: string };
export type Payment = {
    id: number;
    receiptNumber: string;
    receivedOn: string;
    method: string;
    reference: string | null;
    amount: string;
    unallocated: string;
    voided: boolean;
    statusLabel: string;
    allocations: {
        id: number;
        invoiceId: number;
        number: string;
        amount: string;
    }[];
};
export type OpenInvoice = {
    id: number;
    number: string;
    dueOn: string | null;
    balance: string;
};
export type Method = {
    id: number;
    name: string;
    type: string;
    requires_reference: boolean;
};
export type Slip = {
    id: number;
    amount: string;
    reference: string | null;
    status: string;
    status_label: string;
    sent_on: string;
    sent_by: string | null;
    invoice_number: string | null;
    invoice_id: number | null;
    reservation_id: number | null;
    bank: string | null;
    reject_reason: string | null;
};
export type Payments = {
    company: Account;
    payments: Payment[];
    methods: Method[];
    slips: Slip[];
    openInvoices: OpenInvoice[];
};
export type AgingRow = {
    companyId: number | null;
    companyName: string;
    current: string;
    days1to30: string;
    days31to60: string;
    days61to90: string;
    over90: string;
    credit: string;
    total: string;
};
export type Statement = {
    from: string;
    to: string;
    openingBalance: string;
    closingBalance: string;
    aging: AgingRow;
    lines: {
        date: string;
        kind: string;
        label: string;
        number: string;
        description: string;
        amount: string;
        balance: string;
    }[];
};
