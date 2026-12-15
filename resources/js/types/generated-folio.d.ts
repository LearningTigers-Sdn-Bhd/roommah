declare namespace App.Data.Folio {
    export type FolioOptionData = {
        id: number;
        label: string;
    };
    export type PostFolioOptionData = {
        id: number | null;
        label: string;
        unitId: number | null;
        defaultUnitId: number | null;
    };
    export type FolioRailItemData = {
        key: string;
        kind: string;
        name: string;
        subtitle: string | null;
        status: string | null;
        statusLabel: string | null;
        balance: string | null;
    };
    export type CollectedTaxNoteData = {
        message: string;
        folios: FolioOptionData[];
    };
    export type OnlineRefundData = {
        id: number;
        amount: string;
        status: string;
        statusLabel: string;
        canRetry: boolean;
        reason: string | null;
    };
    export type FolioRowData = {
        key: string;
        state: string;
        date: string;
        description: string;
        level: number;
        unit: string | null;
        amount: string;
        tags: { value: string; label: string; tone: string }[];
        lineId: number | null;
        actions: string[];
        reference: string | null;
        paymentId: number | null;
        refundable: string | null;
        canDownloadReceipt: boolean;
        kind: string | null;
        printable: boolean;
        priceUnitId: number | null;
        priceNightId: number | null;
        postedDate: string | null;
        methodType: string | null;
        receivedOn: string | null;
        notes: string | null;
        onFolio: FolioOptionData | null;
        pairFolio: FolioOptionData | null;
    };
    export type FolioData = {
        key: string;
        kind: string;
        name: string;
        status: string | null;
        statusLabel: string | null;
        number: string | null;
        invoiceNumber: string | null;
        balance: string | null;
        scheduledTotal: string;
        projectedTotal: string;
        projectionIncomplete: boolean;
        projectionProblems: {
            code: string;
            message: string;
            unit_id: number | null;
            source_key: string | null;
        }[];
        lineCount: number;
        rows: FolioRowData[];
        canPostCharge: boolean;
        postUnits: FolioOptionData[];
        postFolios: PostFolioOptionData[];
        postRooms: FolioOptionData[];
        canApplyDiscount: boolean;
        canMoveCharges: boolean;
        canClose: boolean;
        canReopen: boolean;
        canPrintVoucher: boolean;
        canPrintInvoice: boolean;
        canManageManually: boolean;
        paymentUnitId: number | null;
        payerCompanyName: string | null;
        canSettle: boolean;
        creditWarning: string | null;
        arInvoiceId: number | null;
        collectedTaxNote: CollectedTaxNoteData | null;
        onlineRefunds: OnlineRefundData[];
    };
    export type FolioTabData = {
        reservationId: number;
        reservationReference: string;
        currency: string;
        folios: FolioRailItemData[];
        folio: FolioData | null;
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
        chargeItems: {
            id: number;
            name: string;
            default_amount: string | null;
            allow_override: boolean;
        }[];
        discounts: {
            id: number;
            name: string;
            type: string;
            value: string | null;
            scope: string;
            allow_override: boolean;
        }[];
        canManageRouting: boolean;
        paymentMethods: {
            id: number;
            name: string;
            type: string;
            requires_reference: boolean;
        }[];
        paymentPurposes: {
            value: string;
            label: string;
        }[];
    };
}
