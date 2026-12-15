import { useState } from 'react';
import {
    end,
    share,
} from '@/actions/App/Http/Controllers/Owners/RoomOwnershipController';
import { DatePicker } from '@/components/app/date-picker';
import { DateText } from '@/components/app/date-text';
import InputError from '@/components/app/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import type { UnitOwnership } from '@/features/unit-owners/types';
import { useRefusableForm } from '@/hooks/use-refusable-form';

type RowProps = {
    property: string;
    ownerId: number;
    unit: UnitOwnership;
    today: string;
};

export function OwnershipRow(props: RowProps) {
    const { unit } = props;
    const [editing, setEditing] = useState<'share' | 'end' | null>(null);

    return (
        <li className="grid gap-3 p-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="min-w-0 text-sm">
                    <p className="font-medium">
                        {unit.roomNumber} · {unit.roomTypeName}
                    </p>
                    <p className="text-muted-foreground">
                        {unit.sharePercent}% ·{' '}
                        <DateText value={unit.startsOn} /> –{' '}
                        {unit.endsOn ? (
                            <DateText value={unit.endsOn} />
                        ) : (
                            'ongoing'
                        )}
                    </p>
                </div>
                {!editing && (
                    <div className="flex gap-1">
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            aria-label={`Change share for ${unit.roomNumber}`}
                            onClick={() => setEditing('share')}
                        >
                            Change share
                        </Button>
                        {!unit.endsOn && (
                            <Button
                                type="button"
                                size="sm"
                                variant="ghost"
                                aria-label={`End ownership of ${unit.roomNumber}`}
                                onClick={() => setEditing('end')}
                            >
                                End
                            </Button>
                        )}
                    </div>
                )}
            </div>
            {editing === 'share' && (
                <ShareForm {...props} onDone={() => setEditing(null)} />
            )}
            {editing === 'end' && (
                <EndForm {...props} onDone={() => setEditing(null)} />
            )}
        </li>
    );
}

function ShareForm({
    property,
    ownerId,
    unit,
    onDone,
}: RowProps & { onDone: () => void }) {
    const form = useRefusableForm({ owner_share_percent: unit.sharePercent });

    return (
        <form
            noValidate
            className="grid gap-2"
            onSubmit={(event) => {
                event.preventDefault();
                form.send(
                    share({
                        property,
                        unitOwner: ownerId,
                        contract: unit.contractId,
                    }),
                    onDone,
                );
            }}
        >
            <p className="text-sm text-muted-foreground">
                This corrects the share for the whole ownership, from its first
                night.
            </p>
            <div className="flex flex-wrap items-center gap-2">
                <Input
                    autoFocus
                    className="w-28"
                    inputMode="decimal"
                    aria-label={`Owner share for ${unit.roomNumber} (%)`}
                    aria-invalid={Boolean(form.errors.owner_share_percent)}
                    value={form.data.owner_share_percent}
                    onChange={(event) =>
                        form.setData('owner_share_percent', event.target.value)
                    }
                />
                <Button type="submit" size="sm" disabled={form.processing}>
                    Save share
                </Button>
                <Button
                    type="button"
                    size="sm"
                    variant="ghost"
                    disabled={form.processing}
                    onClick={onDone}
                >
                    Cancel
                </Button>
            </div>
            <InputError message={form.errors.owner_share_percent} />
            <InputError role="alert" message={form.refusal} />
        </form>
    );
}

function EndForm({
    property,
    ownerId,
    unit,
    today,
    onDone,
}: RowProps & { onDone: () => void }) {
    const form = useRefusableForm({
        // ISO dates compare as text. An ownership that has not started cannot end before its first night.
        ends_on: (unit.startsOn > today ? unit.startsOn : today) as
            | string
            | null,
    });

    return (
        <form
            noValidate
            className="grid gap-2"
            onSubmit={(event) => {
                event.preventDefault();
                form.send(
                    end({
                        property,
                        unitOwner: ownerId,
                        contract: unit.contractId,
                    }),
                    onDone,
                );
            }}
        >
            <p className="text-sm text-muted-foreground">
                Choose the last night this owner is paid for. The date cannot be
                changed after saving.
            </p>
            <div className="flex flex-wrap items-center gap-2">
                <DatePicker
                    label="Last night owned"
                    businessDate={today}
                    value={form.data.ends_on}
                    onValueChange={(value) => form.setData('ends_on', value)}
                />
                <Button
                    type="submit"
                    size="sm"
                    variant="destructive"
                    disabled={form.processing}
                >
                    End ownership
                </Button>
                <Button
                    type="button"
                    size="sm"
                    variant="ghost"
                    disabled={form.processing}
                    onClick={onDone}
                >
                    Cancel
                </Button>
            </div>
            <InputError message={form.errors.ends_on} />
            <InputError role="alert" message={form.refusal} />
        </form>
    );
}
