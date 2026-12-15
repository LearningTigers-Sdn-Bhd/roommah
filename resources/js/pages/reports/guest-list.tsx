import { usePage } from '@inertiajs/react';
import { ReportView } from '@/features/reports/report-view';
import type { Report } from '@/features/reports/types';
import { guestList } from '@/routes/reports';
export default function GuestList(
    props: Report & {
        tabs: { label: string; count: number; value: string }[];
        tab: string;
    },
) {
    const property = usePage().props.currentProperty!.code;
    return (
        <ReportView
            data={props}
            guestTab={props.tab}
            tabs={props.tabs.map((tab) => ({
                label: tab.label + ' (' + tab.count + ')',
                active: tab.value === props.tab,
                href: guestList.url(property, {
                    query: { ...props.filters, tab: tab.value },
                }),
            }))}
        />
    );
}
