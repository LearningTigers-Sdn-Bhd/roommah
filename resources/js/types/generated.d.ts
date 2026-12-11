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
        namespace BusinessDates {
            export type BusinessDateData = {
                date: string;
                status: App.Enums.BusinessDates.BusinessDateStatus;
                system_date: string;
            };
        }
        namespace Notifications {
            export type AdminMailEventData = {
                id: number;
                propertyId: number | null;
                propertyCode: string | null;
                propertyName: string | null;
                actorType: App.Enums.Notifications.MailActorType;
                actorTypeLabel: string;
                actorUserId: number | null;
                actorName: string | null;
                notificationType: string | null;
                recipient: string;
                recipientCount: number;
                subject: string;
                status: App.Enums.Notifications.MailStatus;
                statusLabel: string;
                providerMessageId: string | null;
                error: string | null;
                sentAt: string;
            };
            export type NotificationChannelCellData = {
                channel: App.Enums.Notifications.NotificationChannel;
                supported: boolean;
                mandatory: boolean;
                enabled: boolean;
                disabledByProperty: boolean;
            };
            export type NotificationItemData = {
                id: string;
                type: string;
                typeLabel: string;
                icon: string;
                tone: string;
                title: string;
                body: string;
                url: string | null;
                propertyCode: string | null;
                propertyName: string | null;
                read: boolean;
                readAt: string | null;
                createdAt: string;
            };
            export type NotificationPreferenceRowData = {
                type: App.Enums.Notifications.NotificationType;
                label: string;
                description: string;
                group: string;
                icon: string;
                cells: App.Data.Notifications.NotificationChannelCellData[];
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
        namespace Property {
            export type AdminPropertyDetailData = {
                id: number;
                code: string;
                name: string;
                type: App.Enums.Property.PropertyType | null;
                status: App.Enums.Property.PropertyStatus;
                address_line1: string | null;
                address_line2: string | null;
                city: string | null;
                state_code: string | null;
                postal_code: string | null;
                country_code: string | null;
                contact_email: string | null;
                contact_phone: string | null;
                legal_name: string | null;
                registration_number: string | null;
                tin: string | null;
                about: string | null;
                onboarding_started_at: string | null;
                went_live_at: string | null;
                suspended_at: string | null;
                created_at: string;
            };
            export type AdminPropertyRowData = {
                id: number;
                code: string;
                name: string;
                type: App.Enums.Property.PropertyType | null;
                status: App.Enums.Property.PropertyStatus;
                city: string | null;
                country_code: string | null;
                created_at: string;
            };
            export type CurrentPropertyData = {
                code: string;
                name: string;
                status: App.Enums.Property.PropertyStatus;
            };
            export type PropertyAgeGroupData = {
                id: number;
                label: string;
                min_age: number;
                max_age: number;
            };
            export type PropertyGroupData = {
                id: number;
                name: string;
                properties: App.Data.Property.PropertySummaryData[];
            };
            export type PropertyLicenceData = {
                id: number;
                issuer: string;
                number: string;
                expires_on: string | null;
                show_on_documents: boolean;
                position: number;
            };
            export type PropertyMediaData = {
                id: number;
                url: string;
                mime_type: string | null;
                size: number;
                order: number;
            };
            export type PropertySettingData = {
                currency: string;
                time_zone: string;
                default_locale: App.Enums.Property.Locale;
                check_in_time: string;
                check_out_time: string;
                arrival_grace_minutes: number;
                auto_assign_rooms: boolean;
                weekend_nights: App.Enums.Property.WeekendNights;
                allow_support_access: boolean;
            };
            export type PropertySummaryData = {
                code: string;
                name: string;
                status: App.Enums.Property.PropertyStatus;
            };
        }
        namespace Staff {
            export type PermissionData = {
                value: string;
                label: string;
                group: string;
            };
            export type PropertyPermissionsData = {
                permissions: string[];
            };
            export type RoleData = {
                id: number;
                name: string;
                default_role: App.Enums.Staff.DefaultRoleEnum | null;
                is_owner: boolean;
                permissions: string[];
            };
            export type StaffInvitationData = {
                id: number;
                email: string;
                role_id: number;
                role_name: string;
                expires_at: string;
                is_expired: boolean;
                last_sent_at: string;
            };
            export type StaffMemberData = {
                id: number;
                name: string;
                email: string;
                role_id: number | null;
                role_name: string | null;
                is_owner: boolean;
                deactivated_at: string | null;
                created_at: string;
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
        namespace BusinessDates {
            export type BusinessDateStatus = 'open' | 'auditing' | 'closed';
            export type DocumentType =
                | 'reservation'
                | 'registration_card'
                | 'folio'
                | 'receipt'
                | 'invoice'
                | 'credit_note';
        }
        namespace Notifications {
            export type MailActorType = 'system' | 'property' | 'admin';
            export type MailStatus =
                | 'sent'
                | 'delivered'
                | 'bounced'
                | 'complained'
                | 'failed'
                | 'suppressed';
            export type NotificationChannel = 'mail' | 'database';
            export type NotificationInboxTab = 'all' | 'unread';
            export type NotificationType =
                | 'staff_joined'
                | 'property_went_live';
        }
        namespace Platform {
            export type MediaDisk = 'local' | 'r2';
        }
        namespace Property {
            export type Locale = 'en' | 'ms';
            export type PropertyStatus = 'onboarding' | 'live' | 'suspended';
            export type PropertyType =
                | 'hotel'
                | 'hostel'
                | 'resort'
                | 'serviced_apartment'
                | 'homestay';
            export type WeekendNights = 'fri_sat' | 'sat_sun';
        }
        namespace Staff {
            export type DefaultRoleEnum =
                | 'owner'
                | 'manager'
                | 'front_desk'
                | 'housekeeping'
                | 'finance';
            export type PermissionEnum =
                | 'settings.manage'
                | 'staff.view'
                | 'staff.manage'
                | 'roles.manage';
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
