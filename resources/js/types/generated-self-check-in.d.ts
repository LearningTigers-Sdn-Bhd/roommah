declare namespace App.Data.SelfCheckIn {
    export type GuestPinData = {
        status: 'unavailable' | 'pending' | 'failed' | 'ready';
        code: string | null;
        validFrom: string | null;
        validUntil: string | null;
        roomNumber: string | null;
        retryable: boolean;
    };
    export type GuestPropertyData = {
        code: string;
        name: string;
    };
    export type GuestRegistrationData = {
        primarySigned: boolean;
        staffHelpRequired: boolean;
        identityPhotoRequired: boolean;
        identityReady: boolean;
        fields: Record<string, string>;
        terms: App.Data.SelfCheckIn.GuestRegistrationTermsData | null;
    };
    export type GuestRegistrationTermsData = {
        id: number;
        version: number;
        locale: App.Enums.Property.Locale;
        locales: App.Enums.Property.Locale[];
        html: string;
        items: {
            position: number;
            text: string;
        }[];
    };
    export type GuestStayData = {
        arrivalDate: string;
        departureDate: string;
    };
}
