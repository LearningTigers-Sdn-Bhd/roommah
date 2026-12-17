import { Link } from '@inertiajs/react';
import { List, UserCheck, UserMinus } from 'lucide-react';
import { OfficeTabs } from '@/components/app/office-tabs';
import { useState } from 'react';
import { show } from '@/routes/admin/properties/owner';
import { DateText } from '@/components/app/date-text';
import { Input } from '@/components/ui/input';
import { StatusBadge } from '@/components/app/status-badge';

export type StaffMember = {
    name: string;
    role: string;
    active: boolean;
    joined: string | null;
    verified: boolean;
};
export function PropertyStaff({
    code,
    ownerAction,
    people,
}: {
    code: string;
    ownerAction: string | null;
    people: StaffMember[];
}) {
    const [search, setSearch] = useState('');
    const [filter, setFilter] = useState('All');
    const results = people.filter((person) =>
        person.name.toLowerCase().includes(search.trim().toLowerCase()),
    );
    const active = results.filter((person) => person.active).length;
    const matched = results.filter(
        (person) => filter === 'All' || person.active === (filter === 'Active'),
    );
    return (
        <section className="grid min-w-0 gap-3 text-sm">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 className="text-lg font-semibold">Property staff</h2>
                    <p className="text-muted-foreground">
                        Check who has access and when they joined.
                    </p>
                </div>
                {ownerAction && (
                    <Link
                        className="font-medium text-primary hover:underline"
                        href={show(code)}
                    >
                        {ownerAction}
                    </Link>
                )}
            </div>
            <div className="flex flex-wrap items-center gap-2">
                <Input
                    type="search"
                    className="w-full @2xl:min-w-48 @2xl:flex-1"
                    aria-label="Search staff"
                    placeholder="Search by name"
                    value={search}
                    onChange={(e) => setSearch(e.target.value)}
                />
                <OfficeTabs
                    variant="segmented"
                    label="Filter staff by status"
                    className="w-full @2xl:w-fit"
                    itemClassName="flex-1 justify-center @2xl:flex-none"
                    items={[
                        { label: 'All', icon: List, count: results.length },
                        { label: 'Active', icon: UserCheck, count: active },
                        {
                            label: 'Deactivated',
                            icon: UserMinus,
                            count: results.length - active,
                        },
                    ].map((item) => ({
                        ...item,
                        active: filter === item.label,
                        onSelect: () => setFilter(item.label),
                    }))}
                />
            </div>
            <div className="overflow-x-auto rounded-xl border">
                <table className="w-full text-left whitespace-nowrap [&_td]:px-4 [&_td]:py-3 [&_th]:px-4 [&_th]:py-2.5 [&_th]:font-medium">
                    <thead className="bg-muted/60 text-muted-foreground">
                        <tr>
                            {[
                                'Name',
                                'Role',
                                'Status',
                                'Email verified',
                                'Joined',
                            ].map((h) => (
                                <th key={h}>{h}</th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {matched.map((p, i) => (
                            <tr className="border-t" key={i}>
                                <td className="max-w-52 min-w-36 font-medium wrap-anywhere whitespace-normal">
                                    {p.name}
                                </td>
                                <td>{p.role}</td>
                                <td>
                                    <StatusBadge
                                        tone={p.active ? 'success' : 'neutral'}
                                    >
                                        {p.active ? 'Active' : 'Deactivated'}
                                    </StatusBadge>
                                </td>
                                <td>{p.verified ? 'Yes' : 'No'}</td>
                                <td>
                                    {p.joined ? (
                                        <DateText value={p.joined} />
                                    ) : (
                                        '—'
                                    )}
                                </td>
                            </tr>
                        ))}
                    </tbody>
                </table>
                {!matched.length && (
                    <p className="p-5 text-muted-foreground">
                        {people.length
                            ? 'No matching staff. Try another name or status.'
                            : 'Nobody has access yet.'}
                    </p>
                )}
            </div>
        </section>
    );
}
