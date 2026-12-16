import { usePage } from '@inertiajs/react';
import { useState } from 'react';
import { GuestPicker, type PickedGuest } from '@/components/app/guest-picker';
import { Input } from '@/components/ui/input';
import { Editor, Pick } from '@/features/transportation/setup';
import { choices, type Choice } from '@/features/facilities/directory';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import api from '@/routes/events';
export type EventDetail = {
    id: number;
    number: string;
    name: string;
    startsOn: string;
    endsOn: string;
    status: string;
    statusLabel: string;
    notes: string | null;
    payerName: string;
    payerGuestId: number | null;
    payerCompanyId: number | null;
    canEdit: boolean;
    canConfirm: boolean;
    canCancel: boolean;
};
export type Options = {
    companies?: { id: number; name: string }[];
    canViewCompany: boolean;
    defaultDate?: string;
    statuses?: Choice[];
    event?: EventDetail;
};
export function EventEditor({
    companies = [],
    canViewCompany,
    defaultDate = '',
    statuses = [],
    event: r,
}: Options) {
    const code = usePage().props.currentProperty!.code;
    const [guest, setGuest] = useState<PickedGuest | null>(null);
    const f = useRefusableForm({
        name: r?.name ?? '',
        payer_type: r?.payerCompanyId ? 'company' : 'guest',
        payer_guest_id: r?.payerGuestId ?? null,
        payer_company_id: r?.payerCompanyId ?? null,
        starts_on: r?.startsOn ?? defaultDate,
        ends_on: r?.endsOn ?? defaultDate,
        status: statuses[0]?.value,
        notes: r?.notes ?? '',
    });
    return (
        <Editor
            title={r ? 'Edit event' : 'Event details'}
            open={!r}
            pending={f.processing}
            errors={f.errors}
            refusal={f.refusal}
            save={() => {
                if (
                    f.data.status !== 'confirmed' ||
                    window.confirm('Create a confirmed event?')
                )
                    f.send(r ? api.update([code, r.id]) : api.store(code));
            }}
        >
            <label>
                Name
                <Input
                    required
                    value={f.data.name}
                    onChange={(e) => f.setData('name', e.target.value)}
                />
            </label>
            {!r && (
                <Pick
                    label="Status"
                    options={choices(statuses)}
                    value={f.data.status}
                    onChange={(v) => f.setData('status', v)}
                />
            )}
            <label>
                Start
                <Input
                    type="date"
                    required
                    value={f.data.starts_on}
                    onChange={(e) => f.setData('starts_on', e.target.value)}
                />
            </label>
            <label>
                End
                <Input
                    type="date"
                    required
                    min={f.data.starts_on}
                    value={f.data.ends_on}
                    onChange={(e) => f.setData('ends_on', e.target.value)}
                />
            </label>
            {canViewCompany && (
                <Pick
                    label="Payer type"
                    options={[
                        { id: 'guest', name: 'Guest' },
                        { id: 'company', name: 'Company' },
                    ]}
                    value={f.data.payer_type}
                    onChange={(v) => f.setData('payer_type', v)}
                />
            )}
            {f.data.payer_type === 'company' ? (
                <Pick
                    label="Company"
                    value={f.data.payer_company_id}
                    options={[{ id: '', name: 'Select company' }, ...companies]}
                    onChange={(v) =>
                        f.setData('payer_company_id', Number(v) || null)
                    }
                />
            ) : (
                <div>
                    {!guest && r?.payerGuestId && f.data.payer_guest_id && (
                        <p>Current payer · {r.payerName}</p>
                    )}
                    <GuestPicker
                        property={code}
                        selected={guest}
                        onSelect={(g) => {
                            setGuest(g);
                            f.setData('payer_guest_id', g.id);
                        }}
                        onClear={() => {
                            setGuest(null);
                            f.setData('payer_guest_id', null);
                        }}
                    />
                </div>
            )}
            <label>
                Notes
                <Input
                    value={f.data.notes}
                    onChange={(e) => f.setData('notes', e.target.value)}
                />
            </label>
        </Editor>
    );
}
