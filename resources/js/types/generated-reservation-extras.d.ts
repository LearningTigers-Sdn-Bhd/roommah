declare namespace App.Data.Facilities {
    export type FacilityBoatData = {
        id: number;
        name: string;
        seats: number | null;
        active: boolean;
    };
    export type FacilityData = {
        id: number;
        name: string;
        description: string | null;
        kind: App.Enums.Facilities.FacilityKind;
        bookedBy: App.Enums.Facilities.FacilityBookedBy;
        capacity: number;
        rateBasis: App.Enums.Facilities.FacilityRateBasis;
        defaultAmount: string | null;
        privateAmount: string | null;
        code: string;
        active: boolean;
        needsGuide: boolean;
        needsBoat: boolean;
        taxIds: number[];
        sessionStarts: string[];
    };
    export type FacilityGuideData = {
        id: number;
        name: string;
        phone: string | null;
        active: boolean;
    };
    export type FacilitySessionData = {
        id: number;
        startsAt: string;
        endsAt: string;
    };
}
declare namespace App.Enums.Facilities {
    export type FacilityBookedBy = 'item' | 'person';
    export type FacilityBookingStatus = 'tentative' | 'confirmed' | 'cancelled';
    export type FacilityKind = 'activity' | 'facility';
    export type FacilityRateBasis = 'day' | 'session' | 'hour' | 'each';
    export type FacilitySessionLength =
        | 'whole'
        | '30'
        | '60'
        | '90'
        | '120'
        | '180'
        | '240';
}
declare namespace App.Data.Transportation {
    export type TransportCrewMemberData = {
        id: number;
        name: string;
        phone: string | null;
        worksFor: string | null;
        active: boolean;
    };
    export type TransportLegRowData = {
        unitId: number;
        mode: App.Enums.Transportation.TransportMode;
        direction: App.Enums.Transportation.TransportDirection;
        part: number;
        legId: number | null;
        chargeType: App.Enums.Transportation.TransportChargeType | null;
        routeId: number | null;
        routeName: string | null;
        time: string | null;
        flightNumber: string | null;
        bags: number | null;
        note: string | null;
        handoverNote: string | null;
        canChange: boolean;
        departureId: number | null;
        runId: number | null;
    };
    export type TransportRouteData = {
        id: number;
        mode: App.Enums.Transportation.TransportMode;
        name: string;
        place: string;
        minutes: number | null;
        seats: number | null;
        perPersonChargeItemId: number | null;
        privateChargeItemId: number | null;
        defaultVehicleId: number | null;
        active: boolean;
    };
    export type TransportVehicleData = {
        id: number;
        mode: App.Enums.Transportation.TransportMode;
        name: string;
        registration: string | null;
        seats: number | null;
        active: boolean;
    };
}
declare namespace App.Enums.Transportation {
    export type RunJobType =
        | 'diesel'
        | 'linen'
        | 'supplies'
        | 'staff'
        | 'maintenance'
        | 'other';
    export type RunKind = 'guests' | 'job';
    export type TransportChargeType =
        | 'per_person'
        | 'private'
        | 'included'
        | 'own';
    export type TransportDirection = 'in' | 'out';
    export type TransportMode = 'boat' | 'road';
}
