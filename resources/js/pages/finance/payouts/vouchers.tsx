import { Link, usePage } from '@inertiajs/react';
import { OfficePage } from '@/components/app/office-page';
import { PageLinks, type Pagination } from '@/components/app/page-links';
import { VoucherList } from '@/features/finance/payouts/voucher-list';
import type { Voucher } from '@/features/finance/payouts/types';
import { index, vouchers as list } from '@/routes/finance/payouts';
export default function Vouchers({
    vouchers,
}: {
    vouchers: Pagination & { data: Voucher[] };
}) {
    const property = usePage().props.currentProperty!.code;
    return (
        <OfficePage
            title="Payment vouchers"
            parent={{ title: 'Payouts', href: index(property) }}
            actions={
                <Link className="underline" href={index(property)}>
                    Payouts
                </Link>
            }
        >
            <VoucherList property={property} rows={vouchers.data} />
            <PageLinks
                pagination={vouchers}
                href={(page) => list.url(property, { query: { page } })}
            />
        </OfficePage>
    );
}
