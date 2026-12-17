import { Head } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { CircleCheck, Globe, Layers, Network, Percent } from 'lucide-react';
import { useState } from 'react';
import { DataTable } from '@/components/app/data-table';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { FilterSelect } from '@/components/app/filter-select';
import { Button } from '@/components/ui/button';
import { StatusBadge } from '@/components/app/status-badge';
import { AddRateDialog } from '@/features/admin/add-rate-dialog';
import { CommissionsHeader } from '@/features/admin/commissions-header';
import { Stat, StatStrip } from '@/components/app/stat-strip';

type RateRow = {
    id: number;
    service: string;
    serviceLabel: string;
    rate: string;
    effectiveFrom: string;
    status: { value: string; label: string; tone: string };
};

type Props = {
    commissionRates: RateRow[];
    commissionServices: { value: string; label: string }[];
};

const columns: ColumnDef<RateRow>[] = [
    {
        accessorKey: 'serviceLabel',
        header: 'Service',
        cell: ({ row }) => (
            <span className="font-medium">{row.original.serviceLabel}</span>
        ),
    },
    {
        accessorKey: 'rate',
        header: 'Rate',
        cell: ({ row }) => (
            <span className="tabular-nums">{row.original.rate}%</span>
        ),
    },
    {
        accessorKey: 'effectiveFrom',
        header: 'Effective from',
        cell: ({ row }) => <DateText value={row.original.effectiveFrom} />,
    },
    {
        accessorKey: 'status',
        header: 'Status',
        cell: ({
            row: {
                original: { status },
            },
        }) => (
            <StatusBadge
                tone={
                    status.tone === 'success'
                        ? 'success'
                        : status.tone === 'info'
                          ? 'warning'
                          : 'neutral'
                }
            >
                {status.label}
            </StatusBadge>
        ),
    },
];

export default function AdminCommissionRates({
    commissionRates,
    commissionServices,
}: Props) {
    const [service, setService] = useState('');
    const [status, setStatus] = useState('');
    // Every status the server sent, so the list never offers an empty one.
    const statuses = new Map(
        commissionRates.map((r) => [r.status.value, r.status.label]),
    );
    const shown = commissionRates.filter(
        (rate) =>
            (!service || rate.service === service) &&
            (!status || rate.status.value === status),
    );
    const clear = () => {
        setService('');
        setStatus('');
    };
    return (
        <div className="@container grid min-w-0 grid-cols-1 gap-3 py-4">
            <Head title="Commission rates" />
            <CommissionsHeader
                active="rates"
                action={<AddRateDialog services={commissionServices} />}
            />
            <StatStrip>
                {commissionServices.map((service) => {
                    const current = commissionRates.find(
                        (rate) =>
                            rate.service === service.value &&
                            rate.status.tone === 'success',
                    );
                    return (
                        <Stat
                            key={service.value}
                            label={`${service.label} now`}
                            icon={
                                service.value === 'booking_engine'
                                    ? Globe
                                    : Network
                            }
                            note={
                                current ? (
                                    <>
                                        Since{' '}
                                        <DateText
                                            value={current.effectiveFrom}
                                        />
                                    </>
                                ) : (
                                    'Not charged yet'
                                )
                            }
                        >
                            {current ? `${current.rate}%` : '—'}
                        </Stat>
                    );
                })}
            </StatStrip>
            <div className="mt-2 flex flex-wrap items-center gap-2">
                <h2 className="mr-auto font-semibold">Rate history</h2>
                <div className="w-52">
                    <FilterSelect
                        label="Filter by service"
                        icon={Layers}
                        value={service}
                        onChange={setService}
                    >
                        <option value="">All services</option>
                        {commissionServices.map((s) => (
                            <option key={s.value} value={s.value}>
                                {s.label}
                            </option>
                        ))}
                    </FilterSelect>
                </div>
                <div className="w-44">
                    <FilterSelect
                        label="Filter by status"
                        icon={CircleCheck}
                        value={status}
                        onChange={setStatus}
                    >
                        <option value="">All statuses</option>
                        {[...statuses].map(([value, label]) => (
                            <option key={value} value={value}>
                                {label}
                            </option>
                        ))}
                    </FilterSelect>
                </div>
            </div>
            <DataTable
                label="Commission rates"
                columns={columns}
                data={shown}
                getRowId={(row) => String(row.id)}
                empty={
                    commissionRates.length ? (
                        <EmptyState
                            icon={Percent}
                            title="No matching rates"
                            description="Try another service or status."
                        >
                            <Button variant="outline" onClick={clear}>
                                Reset filters
                            </Button>
                        </EmptyState>
                    ) : (
                        <EmptyState
                            icon={Percent}
                            title="No commission rates yet"
                            description="Set a rate to start charging for a service."
                        />
                    )
                }
            />
        </div>
    );
}
