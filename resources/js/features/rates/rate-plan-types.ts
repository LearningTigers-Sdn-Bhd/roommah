export type RatePlanItem = {
    id: number;
    name: string;
    description: string | null;
    pricingBasis: string;
    earlyDeparturePolicy: string;
    dayUseMinHours: number | null;
    dayUseMaxHours: number | null;
    dayUseFrom: string | null;
    dayUseUntil: string | null;
    minRooms: number | null;
    maxRooms: number | null;
    groupRatePlanId: number | null;
    usesChildPrices: boolean;
    family: string;
    pricingLabel: string;
    extraAdultAmount: string;
    extraChildAmount: string;
    singleSupplement: string;
    archived: boolean;
    status: string;
    isDerived: boolean;
    checkChildPrices: boolean;
    isComplimentary: boolean;
    roomTypeIds: number[];
    roomTypeNames: string[];
    arrivalWeekdays: string[];
};

export type EnumChoice = {
    value: string;
    label: string;
};

export type RatePlanRoomTypeChoice = {
    id: number;
    name: string;
    sellUnit: string;
    selected: boolean;
    eligible: boolean;
    reason?: string | null;
};

export type RatePlanPricingRoomType = {
    id: number;
    name: string;
    maxAdults: number;
    pricedUntil: string | null;
    endingSoon: boolean;
};

export type RatePlanChildPriceRow = {
    ageGroupId: number;
    ageGroupName: string;
    minAge: number;
    maxAge: number;
    pricing: string;
    value: string | null;
};

export type RatePlanStayDiscountRow = {
    id?: number;
    minNights: number;
    discountType: string;
    value: string;
    perRoom: boolean;
    fromNight: number;
};
