import type { Option } from '@/lib/options';
export type CompanyOptions = { types: Option[]; markets: Option[] };
export type CompanyRow = {
    id: number;
    name: string;
    type: string;
    typeLabel: string;
    marketLabel: string | null;
    creditLimit: string | null;
    paymentTermsDays: number | null;
    directBillEnabled: boolean;
    status: string;
    statusLabel: string;
    overLimit: boolean;
};
export type Company = Omit<CompanyRow, 'overLimit'> & {
    market: string | null;
    contactEmail: string | null;
    contactPhone: string | null;
    brn: string | null;
    tin: string | null;
    sstRegistrationNumber: string | null;
    billingAddressLine1: string | null;
    billingAddressLine2: string | null;
    billingCity: string | null;
    billingStateCode: string | null;
    billingPostalCode: string | null;
    billingCountryCode: string | null;
    paysCollectedTaxes: boolean;
    paymentScheduleEnabled: boolean;
    agentDepositPercent: number | null;
    agentDepositHours: number | null;
    agentFullPaymentDays: number | null;
    portalCancelCutoffDays: number | null;
    profileManagedByCompany: boolean;
    portalEmail: string | null;
};
export type CompanyDetail = CompanyOptions & {
    company: Company;
    portalStatus: string | null;
    invitationExpired: boolean;
    rates: {
        id: number;
        name: string;
        access: string;
        market: string;
        at_desk: boolean;
        in_portal: boolean;
        roomTypes: string[];
    }[];
    exposure: {
        openAr: string;
        openFolios: string;
        exposure: string;
        limit: string | null;
        headroom: string | null;
    };
};
