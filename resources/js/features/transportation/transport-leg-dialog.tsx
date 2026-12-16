import { useRefusableForm } from '@/hooks/use-refusable-form';
import { useState } from 'react';
import { set } from '@/actions/App/Http/Controllers/Transportation/ReservationTransportController';
import { EnumSelect } from '@/components/app/enum-select';
import InputError from '@/components/app/input-error';
import { SaveBar } from '@/components/app/save-bar';
import { UnsavedChangesDialog } from '@/components/app/unsaved-changes-dialog';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';

export type TransportDepartureOption = {
    id: number;
    routeId: number;
    direction: string;
    leavesAt: string;
    arrivesAt: string;
    pickupPoint: string | null;
};

export function TransportLegDialog({
    property,
    reservationId,
    row,
    routes,
    departures,
    sailings,
    chargeTypes,
    onClose,
}: {
    property: string;
    reservationId: number;
    row: App.Data.Transportation.TransportLegRowData;
    routes: App.Data.Transportation.TransportRouteData[];
    departures: TransportDepartureOption[];
    sailings: {
        id: number;
        departureId: number | null;
        boat: string | null;
        time: string | null;
    }[];
    chargeTypes: { value: string; label: string }[];
    onClose: () => void;
}) {
    const [discard, setDiscard] = useState(false);
    const matchingRoutes = routes.filter((r) => r.mode === row.mode);
    const form = useRefusableForm({
        charge_type: row.chargeType ?? chargeTypes[0]?.value ?? 'per_person',
        transport_route_id: row.routeId ? String(row.routeId) : '',
        transport_departure_id: row.departureId ? String(row.departureId) : '',
        time: row.time ?? '',
        part: row.part,
        transport_run_id: row.runId ? String(row.runId) : '',
        flight_number: row.flightNumber ?? '',
        bags: row.bags !== null ? String(row.bags) : '',
        note: row.note ?? '',
        handover_note: row.handoverNote ?? '',
    });

    const matchingDepartures = departures.filter(
        (d) =>
            d.direction === row.direction &&
            String(d.routeId) === form.data.transport_route_id,
    );

    form.transform((values) => ({
        charge_type: values.charge_type,
        transport_route_id: values.transport_route_id
            ? Number(values.transport_route_id)
            : null,
        transport_departure_id: values.transport_departure_id
            ? Number(values.transport_departure_id)
            : null,
        time: values.time || null,
        part: values.part,
        transport_run_id:
            values.transport_departure_id && values.charge_type === 'per_person'
                ? Number(values.transport_run_id) || null
                : null,
        flight_number: values.flight_number || null,
        bags: values.bags !== '' ? Number(values.bags) : null,
        note: values.note || null,
        handover_note: values.handover_note || null,
    }));

    function close() {
        if (form.processing) return;
        if (form.isDirty) setDiscard(true);
        else onClose();
    }

    const action = set({
        property,
        reservation: reservationId,
        unit: row.unitId,
        mode: row.mode,
        direction: row.direction,
    });

    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open) close();
            }}
        >
            <DialogContent className="max-h-[92dvh] scroll-pb-20 grid-cols-1 gap-5 overflow-y-auto pb-0 wrap-anywhere sm:max-w-xl">
                <DialogHeader className="pr-5">
                    <DialogTitle className="capitalize">
                        {row.mode} ·{' '}
                        {row.direction === 'in' ? 'Arrival' : 'Departure'} ·
                        Stay #{row.unitId}
                    </DialogTitle>
                    <DialogDescription>
                        Set route, schedule, and transfer notes for this leg.
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="grid min-w-0 grid-cols-1 gap-4"
                    noValidate
                    onSubmit={(e) => {
                        e.preventDefault();
                        if (form.processing) return;
                        form.send(action, onClose);
                    }}
                >
                    <fieldset
                        disabled={form.processing}
                        className="grid min-w-0 grid-cols-1 gap-4"
                    >
                        <Field>
                            <FieldLabel htmlFor="charge_type">
                                Charge type
                            </FieldLabel>
                            <EnumSelect
                                id="charge_type"
                                value={form.data.charge_type}
                                options={chargeTypes}
                                onValueChange={(value) =>
                                    form.setData('charge_type', value)
                                }
                            />
                            <InputError
                                role="alert"
                                message={form.errors.charge_type}
                            />
                        </Field>
                        {matchingRoutes.length > 0 && (
                            <Field>
                                <FieldLabel htmlFor="transport_route_id">
                                    Route
                                </FieldLabel>
                                <EnumSelect
                                    id="transport_route_id"
                                    value={
                                        form.data.transport_route_id || 'none'
                                    }
                                    options={[
                                        { value: 'none', label: 'No route' },
                                        ...matchingRoutes.map((r) => ({
                                            value: String(r.id),
                                            label: `${r.name} (${r.place})`,
                                        })),
                                    ]}
                                    onValueChange={(value) =>
                                        form.setData({
                                            ...form.data,
                                            transport_route_id:
                                                value === 'none' ? '' : value,
                                            transport_departure_id: '',
                                            transport_run_id: '',
                                        })
                                    }
                                />
                                <InputError
                                    role="alert"
                                    message={form.errors.transport_route_id}
                                />
                            </Field>
                        )}
                        {row.mode === 'boat' &&
                            matchingDepartures.length > 0 && (
                                <Field>
                                    <FieldLabel htmlFor="transport_departure_id">
                                        Scheduled sailing
                                    </FieldLabel>
                                    <EnumSelect
                                        id="transport_departure_id"
                                        value={
                                            form.data.transport_departure_id ||
                                            'none'
                                        }
                                        options={[
                                            {
                                                value: 'none',
                                                label: 'Custom time',
                                            },
                                            ...matchingDepartures.map((d) => ({
                                                value: String(d.id),
                                                label: `${d.leavesAt}–${d.arrivesAt}${d.pickupPoint ? ` · ${d.pickupPoint}` : ''}`,
                                            })),
                                        ]}
                                        onValueChange={(value) =>
                                            form.setData({
                                                ...form.data,
                                                transport_run_id: '',
                                                transport_departure_id:
                                                    value === 'none'
                                                        ? ''
                                                        : value,
                                            })
                                        }
                                    />
                                    <InputError
                                        role="alert"
                                        message={
                                            form.errors.transport_departure_id
                                        }
                                    />
                                </Field>
                            )}
                        {row.mode === 'boat' &&
                            form.data.charge_type === 'per_person' &&
                            form.data.transport_departure_id && (
                                <Field>
                                    <FieldLabel htmlFor="transport_run_id">
                                        Sailing on this date
                                    </FieldLabel>
                                    <EnumSelect
                                        id="transport_run_id"
                                        value={
                                            form.data.transport_run_id || 'main'
                                        }
                                        options={[
                                            {
                                                value: 'main',
                                                label: 'Main sailing',
                                            },
                                            ...sailings
                                                .filter(
                                                    (s) =>
                                                        !s.departureId ||
                                                        String(
                                                            s.departureId,
                                                        ) ===
                                                            form.data
                                                                .transport_departure_id,
                                                )
                                                .map((s) => ({
                                                    value: String(s.id),
                                                    label: [
                                                        s.time,
                                                        s.boat,
                                                        'Run ' + s.id,
                                                    ]
                                                        .filter(Boolean)
                                                        .join(' · '),
                                                })),
                                        ]}
                                        onValueChange={(v) =>
                                            form.setData(
                                                'transport_run_id',
                                                v === 'main' ? '' : v,
                                            )
                                        }
                                    />
                                    <InputError
                                        message={form.errors.transport_run_id}
                                    />
                                </Field>
                            )}
                        <div className="grid gap-4 sm:grid-cols-3">
                            <Field>
                                <FieldLabel htmlFor="transport_time">
                                    Time
                                </FieldLabel>
                                <Input
                                    id="transport_time"
                                    type="time"
                                    value={form.data.time}
                                    onChange={(e) =>
                                        form.setData('time', e.target.value)
                                    }
                                />
                                <InputError
                                    role="alert"
                                    message={form.errors.time}
                                />
                            </Field>
                            <Field>
                                <FieldLabel htmlFor="flight_number">
                                    Flight no.
                                </FieldLabel>
                                <Input
                                    id="flight_number"
                                    maxLength={10}
                                    value={form.data.flight_number}
                                    onChange={(e) =>
                                        form.setData(
                                            'flight_number',
                                            e.target.value,
                                        )
                                    }
                                />
                                <InputError
                                    role="alert"
                                    message={form.errors.flight_number}
                                />
                            </Field>
                            <Field>
                                <FieldLabel htmlFor="bags">Bags</FieldLabel>
                                <Input
                                    id="bags"
                                    type="number"
                                    min={0}
                                    max={99}
                                    value={form.data.bags}
                                    onChange={(e) =>
                                        form.setData('bags', e.target.value)
                                    }
                                />
                                <InputError
                                    role="alert"
                                    message={form.errors.bags}
                                />
                            </Field>
                        </div>
                        <div className="grid gap-4 sm:grid-cols-2">
                            {(
                                [
                                    ['note', 'Note'],
                                    ['handover_note', 'Handover note'],
                                ] as const
                            ).map(([key, label]) => (
                                <Field key={key}>
                                    <FieldLabel htmlFor={key}>
                                        {label}
                                    </FieldLabel>
                                    <Textarea
                                        id={key}
                                        maxLength={200}
                                        value={form.data[key]}
                                        onChange={(e) =>
                                            form.setData(key, e.target.value)
                                        }
                                    />
                                    <InputError
                                        role="alert"
                                        message={form.errors[key]}
                                    />
                                </Field>
                            ))}
                        </div>
                    </fieldset>
                    <InputError role="alert" message={form.refusal} />
                    <SaveBar
                        processing={form.processing}
                        label="Save transport"
                        onCancel={close}
                    />
                </form>
                <UnsavedChangesDialog
                    open={discard}
                    onOpenChange={setDiscard}
                    onDiscard={onClose}
                />
            </DialogContent>
        </Dialog>
    );
}
