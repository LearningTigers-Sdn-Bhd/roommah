export type BookingSourceOption = {
    id: number;
    name: string;
    type: string;
    requires_external_reference: boolean;
    requires_company: boolean;
    is_walk_in: boolean;
};

export type BookingRoomTypeOption = {
    id: number;
    name: string;
    sell_unit: string;
    max_adults: number;
    max_children: number;
};

export type BookingRatePlanOption = {
    id: number;
    name: string;
    pricing_basis: string;
    room_type_ids: number[];
    min_rooms: number | null;
    max_rooms: number | null;
};

export type BookingFormProps = {
    today: string;
    checkInTime: string;
    checkOutTime: string;
    currency: string;
    sources: BookingSourceOption[];
    addUnitOptions: {
        roomTypes: BookingRoomTypeOption[];
        ratePlans: BookingRatePlanOption[];
    };
    chargeItems: {
        id: number;
        name: string;
        charging_unit: string;
        default_amount: string | null;
        allow_override: boolean;
    }[];
    discounts: {
        id: number;
        name: string;
        type: string;
        value: string | null;
    }[];
    billingModes: { value: string; label: string }[];
    collectedTaxesPayers: { value: string; label: string }[];
    companies: { id: number; name: string; market: string | null }[];
    salesPeople: { id: number; name: string }[];
    marketSegments: { id: number; name: string }[];
    canChangePrice: boolean;
    canOverrideRestrictions: boolean;
    canManageGuests: boolean;
    canAddIdentity: boolean;
    countries: { code: string; name: string }[];
    defaultNationalityCode: string;
};

export type BookingLineDraft = {
    key: string;
    room_type_id: string;
    rate_plan_id: string;
    adults: string;
    child_ages: string;
    beds: string;
    override_total: string;
    override_reason: string;
    restriction_override_reason: string;
};

export type BookingQuoteResult = {
    nights: { date: string; amount: string }[];
    unitTotal: string;
    lineTotal: string;
    addOnsTotal: string;
    isOverridden: boolean;
    beds: number;
    violations: string[];
    available: number;
    errors: Record<string, string>;
};
