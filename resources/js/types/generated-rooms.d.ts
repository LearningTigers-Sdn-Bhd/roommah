declare namespace App.Data {
    namespace Rooms {
        export type BedData = {
            id: number;
            room_id: number;
            label: string;
            archived: boolean;
        };
        export type GeneratedRoomData = {
            number: string;
            group: string | null;
            taken: boolean;
        };
        export type RoomBlockBedData = {
            id: number;
            label: string;
        };
        export type RoomBlockData = {
            id: number;
            room_id: number;
            room_number: string;
            bed_id: number | null;
            bed_label: string | null;
            room_type_name: string;
            room_group_id: number | null;
            nights: number;
            reason: string;
            starts_on: string;
            ends_on: string;
            notes: string | null;
            state: string;
        };
        export type RoomBlockRoomData = {
            id: number;
            number: string;
            room_type_name: string;
            room_group_id: number | null;
            beds: App.Data.Rooms.RoomBlockBedData[];
        };
        export type RoomBulkResultData = {
            done: number;
            refused: string[];
        };
        export type RoomData = {
            id: number;
            number: string;
            print_label: string | null;
            room_type_id: number;
            room_group_id: number | null;
            archived: boolean;
        };
        export type RoomGroupData = {
            id: number;
            name: string;
        };
        export type RoomTypeData = {
            id: number;
            name: string;
            print_label: string | null;
            description: string | null;
            sell_unit: App.Enums.Rooms.SellUnit;
            max_adults: number;
            max_children: number;
            base_occupancy: number;
            smoking_allowed: boolean;
            pets_allowed: boolean;
            position: number;
            archived: boolean;
        };
        export type RoomTypePhotoData = {
            id: number;
            name: string;
            mime_type: string | null;
            size: number;
            order: number;
            url: string;
        };
    }
}
declare namespace App.Enums {
    namespace Rooms {
        export type HousekeepingStatus = 'clean' | 'dirty' | 'inspected';
        export type RoomBlockReason =
            | 'maintenance'
            | 'owner_use'
            | 'out_of_order'
            | 'other';
        export type SellUnit = 'room' | 'bed';
    }
}
declare namespace App.Data.Platform {
    export type AmenityData = {
        id: number;
        name: string;
        type: App.Enums.Platform.AmenityType;
        type_label: string;
        category_id: number;
        category: string;
        active: boolean;
    };
    export type AmenityPickerData = {
        amenities: App.Data.Platform.AmenityData[];
        selected_ids: number[];
    };
}
declare namespace App.Enums.Platform {
    export type AmenityType = 'property' | 'room';
}
