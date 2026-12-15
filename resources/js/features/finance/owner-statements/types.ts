import type { Option } from '@/lib/options';
type Figures = { revenue: string; costs: string; ownerAmount: string };
export type Month = Figures & {
    month: string;
    current: boolean;
    nights: number;
    net: string;
};
export type Summary = Figures & {
    unitOwnerId: number;
    ownerName: string;
    units: string[];
    operatorAmount: string;
    status: string;
    paymentStatus: string | null;
    revision: number | null;
    issuedAt: string | null;
};
export type Directory = {
    month: string;
    months: (Option & { inProgress: boolean })[];
    rows: Summary[];
    totalRevenue: string;
    totalCosts: string;
    totalOwnerAmount: string;
    totalOperatorAmount: string;
    unconfirmedNights: number;
    costCount: number;
};
type Line = {
    roomNumber: string;
    roomTypeName: string;
    ownedFrom: string;
    ownedTo: string;
    nights: number;
    revenue: string;
    costs: { name: string; category: string; amount: string }[];
    costsTotal: string;
    net: string;
    sharePercent: string;
    ownerAmount: string;
};
type Payment = {
    status: string;
    amount: string | null;
    paidOn: string | null;
    method: string | null;
    reference: string | null;
    note: string | null;
    bankName: string | null;
    accountNumberMasked: string | null;
    recordedAt: string;
};
export type Detail = {
    ownerId: number;
    statement: Figures & {
        month: string;
        propertyName: string;
        ownerName: string;
        revenueBase: string;
        net: string;
        lines: Line[];
    };
    operatorAmount: string;
    status: string;
    isDraft: boolean;
    differences: Figures | null;
    selectedRevision: number | null;
    latestRevision: number | null;
    revisions: {
        revision: number;
        status: string;
        issuedAt: string;
        issuedBy: string | null;
        voidedAt: string | null;
        voidReason: string | null;
    }[];
    payment: Payment | null;
    payments: Payment[];
};
export type StatementProps = {
    detail: Detail;
    bank: {
        bankName: string;
        accountName: string;
        accountNumberMasked: string;
    } | null;
    paymentStatuses: Option[];
    paymentMethods: Option[];
    canManage: boolean;
};
