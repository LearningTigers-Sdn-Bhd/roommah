import { Link, usePage } from '@inertiajs/react';
import { OfficePage } from '@/components/app/office-page';
import { OfficeTabs } from '@/components/app/office-tabs';
import { Button } from '@/components/ui/button';
import { ReportFilters } from '@/features/reports/report-filters';
import { ReportLayout } from '@/features/reports/report-layout';
import { ReportTable } from '@/features/reports/report-table';
import { ReportTrends } from '@/features/reports/report-trends';
import type { Report, Tab } from '@/features/reports/types';
import { useSetupAccess } from '@/hooks/use-setup-access';
import { dailyReport, guestList, show } from '@/routes/reports';
export function ReportView({
    data,
    tabs,
    guestTab,
}: {
    data: Report;
    tabs: Tab[];
    guestTab?: string;
}) {
    const { propertyCode: property, editable } = useSetupAccess('reports.view');
    const { url } = usePage();
    const args = { property, report: data.report };
    const filters = guestTab
        ? { ...data.filters, tab: guestTab }
        : data.filters;
    return (
        <OfficePage
            title={guestTab ? 'Guest list · ' + data.title : data.title}
            parent={{ title: 'Reports', href: dailyReport(property) }}
            description={data.note}
            actions={
                <div className="flex flex-wrap gap-2">
                    <Button variant="outline" asChild>
                        <Link href={dailyReport(property)}>All reports</Link>
                    </Button>
                    {data.canEditLayout && editable && (
                        <ReportLayout
                            key={JSON.stringify(data.layout)}
                            data={data}
                            args={args}
                        />
                    )}
                </div>
            }
        >
            <OfficeTabs label="Related reports" items={tabs} />
            <ReportFilters
                key={`filters:${url}`}
                url={guestTab ? guestList.url(property) : show.url(args)}
                filters={filters}
                oneDate={data.oneDate}
                maxRangeDays={data.maxRangeDays}
                groupOptions={data.groupOptions}
            />
            {data.chart && <ReportTrends chart={data.chart} />}
            <ReportTable
                key={`table:${url}`}
                data={data}
                args={args}
                guestTab={guestTab}
                canExport={editable && data.canExport}
            />
        </OfficePage>
    );
}
