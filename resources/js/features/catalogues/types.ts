export type EnumChoice = {
    value: string;
    label: string;
};

export type TaxOption = {
    id: number;
    name: string;
    enabled: boolean;
};

export type TransactionCodeOption = {
    id: number;
    code: string;
    name: string;
    category: string;
    category_label: string;
};

export type ChargeItemOption = {
    id: number;
    name: string;
    code: string;
};

export type PropertyAgeGroup = {
    id: number;
    label: string;
    min_age: number;
    max_age: number;
    counts_as_adult: boolean;
};

export type TransactionCodeVersion = {
    id: number;
    code: string;
    name: string;
    effective_from: string;
    changed_by_name: string | null;
    original: boolean;
};

export type ChargeItemChildPrice = {
    property_age_group_id: number;
    age_group_label: string;
    pricing: 'free' | 'percent' | 'fixed';
    value: string | null;
};

export type ChargeItemRecord = {
    id: number;
    transaction_code_id: number;
    name: string;
    code: string;
    category: string;
    category_label: string;
    description: string | null;
    default_amount: string | null;
    charging_unit: string;
    charging_unit_label: string;
    allow_override: boolean;
    auto_add: boolean;
    auto_add_channels: boolean;
    housekeeping_item: boolean;
    needs_child_price_review: boolean;
    position: number;
    active: boolean;
    child_prices: ChargeItemChildPrice[];
    code_versions: TransactionCodeVersion[];
    tax_ids: number[];
};

export type DiscountRecord = {
    id: number;
    name: string;
    code: string;
    type: 'percent' | 'fixed';
    type_label: string;
    value: string | null;
    allow_override: boolean;
    scope: string;
    scope_label: string;
    selected_transaction_code_ids: number[];
    selected_transaction_codes: string[];
    position: number;
    active: boolean;
    code_versions: TransactionCodeVersion[];
};

export type PaymentMethodRecord = {
    id: number;
    name: string;
    code: string;
    type: string;
    type_label: string;
    surcharge_type: 'none' | 'percent' | 'fixed';
    surcharge_value: string | null;
    surcharge_charge_item_id: number | null;
    surcharge_charge_item_name: string | null;
    requires_reference: boolean;
    position: number;
    active: boolean;
    code_versions: TransactionCodeVersion[];
};

export type BankAccountRecord = {
    id: number;
    bank_name: string;
    account_name: string;
    account_number: string;
    swift_code: string | null;
    position: number;
    active: boolean;
};

export type TransactionCodeRecord = {
    id: number;
    system_key: string | null;
    code: string;
    name: string;
    kind: string;
    kind_label: string;
    category: string;
    category_label: string;
    is_system: boolean;
    active: boolean;
    versions: TransactionCodeVersion[];
};

export type RoomRevenuePreviewLine = {
    taxId: number;
    name: string;
    inclusive: boolean;
    localAmount: string | null;
    foreignAmount: string | null;
};

export type RoomRevenuePreview = {
    sampleAmount: string;
    refusal: string | null;
    localNet: string | null;
    foreignNet: string | null;
    lines: RoomRevenuePreviewLine[];
    localTotal: string | null;
    foreignTotal: string | null;
};

export type RoomRevenuePolicyStep = {
    daysBefore: number;
    amount: string | null;
    percent: string | null;
};

export type RoomRevenuePolicy = {
    chargeMode: 'free' | 'fixed_amount' | 'percentage';
    amount: string | null;
    percent: string | null;
    percentBasis: string | null;
    appliesTo: string;
    steps: RoomRevenuePolicyStep[];
    ownTaxes: boolean;
    taxIds: number[];
    textEn: string;
    textMs: string;
};

export type RoomRevenuePolicyPreviewLine = {
    label: string;
    free: boolean;
    net: string | null;
    localTotal: string | null;
    foreignTotal: string | null;
    steps: string[];
    taxBreakdown: RoomRevenuePreview | null;
};

export type RoomRevenuePolicyPreview = {
    sampleNight: string;
    sampleNights: number;
    lines: RoomRevenuePolicyPreviewLine[];
};
