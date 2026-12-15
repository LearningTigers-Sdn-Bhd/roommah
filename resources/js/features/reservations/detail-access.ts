import { usePage } from '@inertiajs/react';
import { usePermissions } from '@/hooks/use-permissions';

export type Unit = App.Data.Reservations.ReservationUnitDetailData;
export type Detail = {
    page: App.Data.Reservations.ReservationPageData;
    businessDate: string;
    propertyTimeZone: string;
    params: { property: string; reservation: number };
    money: { currency: string; decimals: number };
    options: App.Data.Reservations.ReservationPageData['editOptions'];
    manage: boolean;
    guests: boolean;
    price: boolean;
    override: boolean;
    credit: boolean;
    waive: boolean;
    refund: boolean;
};
export type DetailFormProps = { detail: Detail; onClose: () => void };

export function useDetailAccess(
    page: App.Data.Reservations.ReservationPageData,
) {
    const {
        currentProperty,
        supportAccess,
        businessDate,
        propertyTimeZone,
        currencyDecimals,
    } = usePage().props;
    const { can } = usePermissions();
    if (
        !currentProperty ||
        !businessDate ||
        !propertyTimeZone ||
        currencyDecimals == null ||
        !can('reservations.view')
    )
        return null;
    const writable =
        !supportAccess && currentProperty.status !== 'pending_approval';
    const manage =
        writable && page.permissions.can_manage && can('reservations.manage');
    return {
        page,
        businessDate,
        propertyTimeZone,
        manage,
        params: { property: currentProperty.code, reservation: page.id },
        money: { currency: page.currency, decimals: currencyDecimals },
        options: manage ? page.editOptions : null,
        guests: page.permissions.can_view_guests && can('guests.view'),
        price:
            writable &&
            page.permissions.can_change_price &&
            can('reservations.change-price'),
        override:
            manage &&
            page.permissions.can_override_restrictions &&
            can('rates.override-restrictions'),
        credit: manage && can('company.credit-override'),
        waive: manage && can('front-desk.waive-fees'),
        refund: manage && can('payment.refund'),
    };
}
