declare namespace App.Data.Reservations {
    export type ReservationActivityData = {
        id: number;
        event: string;
        description: string;
        causerName: string | null;
        createdAt: string;
    };
    export type ReservationGuestRowData = {
        guestId: number | null;
        name: string | null;
        phone: string | null;
        email: string | null;
        nationalityCode: string | null;
        unitId: number | null;
        unitLabel: string | null;
        unitStatus: string | null;
        isPrimary: boolean;
        isBooker: boolean;
        roles: string[];
    };
    export type ReservationListFiltersData = {
        tab: string;
        rule: App.Enums.Reservations.ReservationViewRule;
        stayMode: string;
        from: string | null;
        to: string | null;
        showsEveryone: boolean;
        sort: string;
        status: App.Enums.Reservations.ReservationStatus | null;
        excludeCancelled: boolean;
        bookingSourceId: number | null;
        companyId: number | null;
        salesPersonId: number | null;
        marketSegmentId: number | null;
        remarkKind: App.Enums.Reservations.RemarkKind | null;
        search: string | null;
    };
    export type ReservationListItemData = {
        id: number;
        reference: string;
        shortCode: string;
        status: string;
        groupName: string | null;
        bookerName: string | null;
        bookerPhone: string | null;
        bookerEmail: string | null;
        firstArrival: string | null;
        lastDeparture: string | null;
        unitCount: number;
        adults: number;
        children: number;
        bookingSourceName: string | null;
        companyName: string | null;
        salesPersonName: string | null;
        marketSegmentName: string | null;
        roomTotal: string;
        charged: string;
        paid: string;
        billed: string;
        balance: string;
        remarks: Record<string, string>;
    };
    export type ReservationListPageData = {
        items: App.Data.Reservations.ReservationListItemData[];
        pagination: {
            current_page: number;
            last_page: number;
            per_page: number;
            total: number;
        };
        filters: App.Data.Reservations.ReservationListFiltersData;
        openView: App.Data.Reservations.ReservationViewData;
        views: App.Data.Reservations.ReservationViewData[];
        bookingSources: {
            id: number;
            name: string;
            type: string;
        }[];
        statuses: {
            value: string;
            label: string;
        }[];
        businessDate: string;
        currency: string;
        canManageReservations: boolean;
        canManageViews: boolean;
        canViewGuests: boolean;
    };
    export type ReservationPageData = {
        id: number;
        reference: string;
        shortCode: string;
        status: string;
        billingMode: string;
        collectedTaxesPayer: string | null;
        groupName: string | null;
        externalReference: string | null;
        notes: string | null;
        currency: string;
        bookingSource: {
            id: number;
            name: string;
            type: string;
        } | null;
        company: {
            id: number;
            name: string;
        } | null;
        salesPerson: {
            id: number;
            name: string;
        } | null;
        marketSegment: {
            id: number;
            name: string;
        } | null;
        creatorName: string | null;
        booker: {
            id: number;
            name: string;
            email: string | null;
            phone: string | null;
            nationality_code: string | null;
        } | null;
        remarks: Record<string, string>;
        staySummary: {
            first_arrival: string | null;
            last_departure: string | null;
            unit_count: number;
            room_nights: number;
            stay_type: string;
        };
        money: {
            room_total: string;
            charged: string;
            scheduled_total: string;
            projected_total: string;
            paid: string;
            billed: string;
            balance: string;
            projected_balance: string;
            projection_incomplete: boolean;
            projection_problems: {
                code: string;
                message: string;
                unit_id: number | null;
                source_key: string | null;
            }[];
        };
        units: App.Data.Reservations.ReservationUnitDetailData[];
        guests: App.Data.Reservations.ReservationGuestRowData[];
        activities: App.Data.Reservations.ReservationActivityData[];
        permissions: {
            can_manage: boolean;
            can_change_price: boolean;
            can_view_guests: boolean;
            can_override_restrictions: boolean;
        };
        editOptions: {
            roomTypes: {
                id: number;
                name: string;
                sell_unit: string;
                max_adults: number;
                max_children: number;
            }[];
            ratePlans: {
                id: number;
                name: string;
                pricing_basis: string;
                room_type_ids: number[];
                min_rooms: number | null;
                max_rooms: number | null;
                company_access: string;
                company_at_desk: boolean;
                company_market: string;
                desk_company_ids: (number | string)[];
            }[];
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
            companies: {
                id: number;
                name: string;
                market: string | null;
            }[];
        } | null;
        confirmationLetters: {
            locale: string;
            body: string;
            custom: boolean;
            show_recipient: boolean;
            show_prices: boolean;
            show_cancellation_policy: boolean;
            show_payment_details: boolean;
        }[];
        paymentSchedule: {
            deposit_percent: number;
            paid: string;
            left: string;
            stages: {
                label: string;
                amount: string;
                due_at: string;
                status: string;
            }[];
        } | null;
    };
    export type ReservationUnitAddOnData = {
        id: number;
        chargeItemId: number;
        chargeItemName: string;
        serviceDate: string | null;
        quantity: number;
        unitAmount: string;
        lineTotal: string;
        isPosted: boolean;
    };
    export type ReservationUnitDetailData = {
        id: number;
        roomTypeId: number;
        roomTypeName: string;
        sellUnit: string;
        ratePlanId: number;
        ratePlanName: string;
        arrivalDate: string;
        departureDate: string;
        arrivalTime: string;
        departureTime: string;
        stayType: string;
        adults: number;
        children: number;
        childAges: number[];
        status: string;
        assignedLabel: string | null;
        primaryGuestName: string | null;
        unitTotal: string;
        nights: App.Data.Reservations.ReservationUnitNightData[];
        addOns: App.Data.Reservations.ReservationUnitAddOnData[];
        dayUse: {
            room_id: number;
            room_number: string | null;
            date: string;
            starts_at: string;
            ends_at: string;
            hours: number;
            amount: string;
        } | null;
    };
    export type ReservationUnitNightData = {
        id: number;
        date: string;
        roomId: number | null;
        roomNumber: string | null;
        bedId: number | null;
        bedLabel: string | null;
        baseAmount: string;
        extraAmount: string;
        supplementAmount: string;
        discountAmount: string;
        overrideAmount: string | null;
        amount: string;
        isPosted: boolean;
    };
    export type ReservationViewData = {
        key: string;
        id: number | null;
        builtinKey: string | null;
        name: string;
        icon: string;
        position: number;
        isHidden: boolean;
        rule: string;
        dateOffsetDays: number | null;
        dateSpanDays: number | null;
        showsEveryone: boolean;
        sort: string;
        status: string | null;
        bookingSourceId: number | null;
        companyId: number | null;
        salesPersonId: number | null;
        marketSegmentId: number | null;
        remarkKind: string | null;
        count: number;
    };
}
