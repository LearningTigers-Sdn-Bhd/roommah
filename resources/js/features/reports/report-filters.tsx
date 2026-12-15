import { QueryForm, type Filter } from '@/components/app/query-form';
import type { Report } from '@/features/reports/types';
export function ReportFilters({
    url,
    filters,
    groupOptions = [],
    oneDate = false,
    maxRangeDays = 366,
}: {
    url: string;
    filters: Report['filters'];
    groupOptions?: Report['groupOptions'];
    oneDate?: boolean;
    maxRangeDays?: number | null;
}) {
    const fields: Filter[] = oneDate
        ? [{ name: 'date', type: 'date', label: 'Business date' }]
        : [
              { name: 'from', type: 'date', label: 'From' },
              {
                  name: 'to',
                  type: 'date',
                  label: 'Through (max ' + maxRangeDays + ' days)',
              },
          ];
    if (groupOptions.length)
        fields.push({
            name: 'group',
            label: 'Group by',
            options: {
                '': 'Report default',
                ...Object.fromEntries(
                    groupOptions.map((o) => [o.value, o.label]),
                ),
            },
        });
    return (
        <QueryForm
            url={url}
            values={filters}
            fields={fields}
            submit="Run report"
        />
    );
}
