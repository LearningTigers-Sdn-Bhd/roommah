declare namespace App.Data {
    namespace Guests {
        export type GuestData = {
            id: number;
            fullName: string;
            email: string | null;
            phone: string | null;
            nationalityCode: string | null;
            nationalityName: string | null;
            dateOfBirth: string | null;
            gender: string | null;
            genderLabel: string | null;
            preferredLocale: string | null;
            preferredLocaleLabel: string | null;
            addressLine1: string | null;
            addressLine2: string | null;
            city: string | null;
            state: string | null;
            postalCode: string | null;
            countryCode: string | null;
            countryName: string | null;
            isVip: boolean;
            blacklistedAt: string | null;
            blacklistReason: string | null;
            anonymizedAt: string | null;
            tags: App.Data.Guests.TagData[];
            createdAt: string;
            photoUrl: string | null;
        };
        export type GuestIdentityDocumentData = {
            id: number;
            type: string;
            typeLabel: string;
            maskedNumber: string;
            number: string | null;
            issuingCountryCode: string | null;
            issuingCountryName: string | null;
            expiresOn: string | null;
            isExpired: boolean;
            hasFrontScan: boolean;
            hasBackScan: boolean;
        };
        export type GuestMatchData = {
            id: number;
            fullName: string;
            email: string | null;
            phone: string | null;
            isVip: boolean;
            isBlacklisted: boolean;
            reasons: string[];
            isStrong: boolean;
            profile: App.Data.Guests.GuestProfileData;
        };
        export type GuestNoteData = {
            id: number;
            body: string;
            authorName: string | null;
            createdAt: string;
        };
        export type GuestProfileData = {
            nationalityCode: string | null;
            dateOfBirth: string | null;
            gender: string | null;
            preferredLocale: string | null;
            addressLine1: string | null;
            addressLine2: string | null;
            city: string | null;
            state: string | null;
            postalCode: string | null;
            countryCode: string | null;
            blacklistReason: string | null;
        };
        export type GuestRowData = {
            id: number;
            fullName: string;
            email: string | null;
            phone: string | null;
            nationalityCode: string | null;
            nationalityName: string | null;
            isVip: boolean;
            isBlacklisted: boolean;
            isAnonymized: boolean;
            tags: string[];
            createdAt: string;
            stays: number;
            spend: string | null;
            lastVisit: string | null;
            inHouse: boolean;
            source: string | null;
        };
        export type GuestStayData = {
            unitId: number;
            reservationId: number;
            reference: string;
            arrivalDate: string;
            departureDate: string;
            isDayUse: boolean;
            status: string;
            statusLabel: string;
            isInHouse: boolean;
            isCheckedOut: boolean;
            room: string;
            source: string | null;
            sourceKind: string | null;
            nights: number;
            isPrimary: boolean;
            spend: string | null;
        };
        export type GuestStaySummaryData = {
            stays: number;
            staysLastYear: number;
            nights: number;
            dayUses: number;
            spend: string;
            lastVisit: string | null;
            inHouse: boolean;
            source: string | null;
            sourceKind: string | null;
        };
        export type IdentityDocumentInputData = {
            type: App.Enums.Guests.IdentityDocumentType;
            number: string;
            issuingCountryCode: string | null;
            expiresOn: string | null;
        };
        export type TagData = {
            id: number;
            name: string;
        };
    }
}
declare namespace App.Enums {
    namespace Guests {
        export type GuestBulkAction =
            | 'mark-vip'
            | 'unmark-vip'
            | 'blacklist'
            | 'unblacklist'
            | 'anonymize';
        export type Gender = 'male' | 'female';
        export type GuestMatchReason =
            | 'phone'
            | 'email'
            | 'id_number'
            | 'name_and_birth_date'
            | 'name';
        export type IdentityDocumentType = 'mykad' | 'passport' | 'other';
    }
}
