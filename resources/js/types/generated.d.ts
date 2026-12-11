declare namespace App {
    namespace Data {
        namespace Accounts {
            export type AuthUserData = {
                id: number;
                name: string;
                email: string;
                avatar: string | null;
                email_verified_at: string | null;
            };
            export type DeviceVerificationData = {
                email: string;
                resendInSeconds: number;
            };
        }
        namespace Platform {
            export type PlatformAdminData = {
                id: number;
                name: string;
                email: string;
                hasTwoFactor: boolean;
                isDeactivated: boolean;
                createdAt: string | null;
            };
            export type PlatformSettingsData = {
                requireGoLiveApproval: boolean;
                mediaDisk: App.Enums.Platform.MediaDisk;
                r2Configured: boolean;
            };
        }
    }
    namespace Enums {
        namespace Accounts {
            export type SignInResult =
                | 'succeeded'
                | 'failed'
                | 'two_factor_failed'
                | 'locked_out';
        }
        namespace Platform {
            export type MediaDisk = 'local' | 'r2';
        }
    }
}
declare namespace Illuminate {
    export type CursorPaginator<TKey, TValue> = {
        data: TKey extends string ? Record<TKey, TValue> : TValue[];
        links: {
            url: string | null;
            label: string;
            active: boolean;
        }[];
        meta: {
            path: string;
            per_page: number;
            next_cursor: string | null;
            next_page_url: string | null;
            prev_cursor: string | null;
            prev_page_url: string | null;
        };
    };
    export type CursorPaginatorInterface<TKey, TValue> =
        Illuminate.CursorPaginator<TKey, TValue>;
    export type LengthAwarePaginator<TKey, TValue> = {
        data: TKey extends string ? Record<TKey, TValue> : TValue[];
        links: {
            url: string | null;
            label: string;
            active: boolean;
        }[];
        meta: {
            total: number;
            current_page: number;
            first_page_url: string;
            from: number | null;
            last_page: number;
            last_page_url: string;
            next_page_url: string | null;
            path: string;
            per_page: number;
            prev_page_url: string | null;
            to: number | null;
        };
    };
    export type LengthAwarePaginatorInterface<TKey, TValue> =
        Illuminate.LengthAwarePaginator<TKey, TValue>;
}
declare namespace Spatie {
    namespace LaravelData {
        export type CursorPaginatedDataCollection<TKey, TValue> =
            Illuminate.CursorPaginator<TKey, TValue>;
        export type PaginatedDataCollection<TKey, TValue> =
            Illuminate.LengthAwarePaginator<TKey, TValue>;
    }
}
