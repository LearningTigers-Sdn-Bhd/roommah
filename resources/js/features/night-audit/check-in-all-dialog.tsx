import { http, router } from '@inertiajs/react';
import { useState } from 'react';
import { toast } from 'sonner';
import InputError from '@/components/app/input-error';
import { PropertyMoney } from '@/components/app/property-money';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Spinner } from '@/components/ui/spinner';
import {
    collectTotal,
    isTicked,
    rows,
    type Collection,
} from '@/features/night-audit/check-in-money';
import {
    PaymentFields,
    type Payment,
} from '@/features/night-audit/check-in-payment';
import { mainAction } from '@/features/night-audit/row-action';
import type { AuditPanel } from '@/features/night-audit/types';
import { TaxPaidElsewhere } from '@/features/night-audit/tax-paid-elsewhere';
import { usePermissions } from '@/hooks/use-permissions';
import { checkInAll, checkInAllPreview } from '@/routes/reservations';

type Preview = {
    units: {
        unitId: number;
        label: string;
        guest: string | null;
        room: string | null;
        ready: boolean;
        endedStay: boolean;
        cardsMissing: number;
        note: string | null;
        collection: Collection | null;
    }[];
    canCheckInWithoutCard: boolean;
    error: string | null;
    endedStay: {
        lastNight: string;
        stayDates: string;
        today: string;
        tomorrow: string;
        arrivingTodayBlocked: string | null;
    } | null;
};

const newPayment = (methods: AuditPanel['payment_methods']): Payment => ({
    taxes: {},
    charges: [],
    deposit: true,
    method: methods[0] ? String(methods[0].id) : '',
    reference: '',
    key: crypto.randomUUID(),
});

/** Checks in the ticked units and collects what is ticked, as estatell does. */
export function CheckInAllDialog({
    property,
    reservation,
    methods,
    onDone,
}: {
    property: string;
    reservation: number;
    methods: AuditPanel['payment_methods'];
    onDone: () => void;
}) {
    const [open, setOpen] = useState(false);
    const [preview, setPreview] = useState<Preview>();
    const [error, setError] = useState<string>();
    const [processing, setProcessing] = useState(false);
    const [skipped, setSkipped] = useState<number[]>([]);
    const [payment, setPayment] = useState<Payment>(() => newPayment(methods));
    const [withoutCard, setWithoutCard] = useState(false);
    const [choice, setChoice] = useState('arrived_last_night');
    const [arrivedAt, setArrivedAt] = useState('');
    const args = { property, reservation };
    const { can } = usePermissions();

    const picked =
        preview?.units.filter(
            (unit) => unit.ready && !skipped.includes(unit.unitId),
        ) ?? [];
    const late = picked.some((unit) => unit.endedStay);
    const arriving = late && choice === 'arriving_today';
    const needsCard = picked.some((unit) => unit.cardsMissing > 0);
    // A move to today changes the bill, so the old charges are not offered.
    const collections = picked.flatMap((unit) =>
        unit.collection
            ? [arriving ? { ...unit.collection, charges: [] } : unit.collection]
            : [],
    );
    const total = methods.length ? collectTotal(collections, payment) : '0.00';
    const paying = total !== '0.00';
    const method = methods.find(
        (option) => String(option.id) === payment.method,
    );
    const incomplete =
        (late && !arriving && !arrivedAt) ||
        (needsCard && !withoutCard) ||
        (paying &&
            (!method ||
                (method.requires_reference && !payment.reference.trim())));

    // After a waiver the server works out the amounts again. What was ticked stays.
    const reload = () => {
        http.getClient()
            .request({
                ...checkInAllPreview(args),
                headers: { Accept: 'application/json' },
            })
            .then((response) =>
                setPreview(JSON.parse(response.data) as Preview),
            )
            .catch(() =>
                setError('The units could not be loaded. Close and try again.'),
            );
    };

    const load = () => {
        setPreview(undefined);
        setError(undefined);
        setSkipped([]);
        setPayment(newPayment(methods));
        setWithoutCard(false);
        setChoice('arrived_last_night');
        setArrivedAt('');
        reload();
    };

    const collected = () => {
        const taxes = rows(collections).taxes.filter((tax) =>
            isTicked(tax, payment.taxes),
        );
        const offered = rows(collections).charges.map(
            (charge) => charge.codeId,
        );

        return {
            collect_now: true,
            collect_taxes: true,
            collect_deposit: payment.deposit,
            collect_tax_ids: taxes
                .filter((tax) => !tax.payableOnMaster)
                .map((tax) => tax.taxId),
            collect_master_tax_ids: taxes
                .filter((tax) => tax.payableOnMaster)
                .map((tax) => tax.taxId),
            collect_charge_ids: payment.charges.filter((id) =>
                offered.includes(id),
            ),
            payment_method_id: Number(payment.method),
            reference: payment.reference,
            idempotency_key: payment.key,
        };
    };

    const submit = () =>
        router.post(
            checkInAll(args),
            {
                unit_ids: picked.map((unit) => unit.unitId),
                without_card: withoutCard,
                ...(late
                    ? {
                          ended_stay_choice: choice,
                          arrived_at: arriving ? null : arrivedAt,
                      }
                    : {}),
                ...(paying ? collected() : {}),
            },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onError: (errors) => setError(Object.values(errors).join(' ')),
                onSuccess: () => {
                    toast.success('Units checked in.');
                    setOpen(false);
                    onDone();
                },
            },
        );

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                if (processing) return;
                setOpen(next);
                if (next) load();
            }}
        >
            <DialogTrigger asChild>
                <Button size="sm" className={mainAction}>
                    Check in all
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90dvh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>Check in all</DialogTitle>
                    <DialogDescription>
                        Tick the units to check in and what to collect now.
                    </DialogDescription>
                </DialogHeader>
                {!preview && !error && <Spinner className="mx-auto size-6" />}
                <InputError
                    role="alert"
                    message={error ?? preview?.error ?? undefined}
                />
                <ul className="divide-y text-sm">
                    {preview?.units.map((unit) => (
                        <li key={unit.unitId} className="py-2">
                            <label className="flex gap-2">
                                <Checkbox
                                    disabled={!unit.ready}
                                    checked={
                                        unit.ready &&
                                        !skipped.includes(unit.unitId)
                                    }
                                    onCheckedChange={(checked) =>
                                        setSkipped(
                                            checked === true
                                                ? skipped.filter(
                                                      (id) =>
                                                          id !== unit.unitId,
                                                  )
                                                : [...skipped, unit.unitId],
                                        )
                                    }
                                />
                                <span>
                                    <span className="font-medium">
                                        {unit.label}
                                        {unit.room && ` · ${unit.room}`}
                                        {unit.guest && ` · ${unit.guest}`}
                                    </span>
                                    {unit.note && (
                                        <span className="block text-muted-foreground">
                                            {unit.note}
                                        </span>
                                    )}
                                </span>
                            </label>
                        </li>
                    ))}
                </ul>
                {late && preview?.endedStay && (
                    <div className="grid gap-2 text-sm">
                        <p>
                            The last night was {preview.endedStay.lastNight} and
                            it was not checked in.
                        </p>
                        <select
                            aria-label="When the guests arrived"
                            className="h-9 rounded-md border bg-background px-3"
                            value={choice}
                            onChange={(event) => setChoice(event.target.value)}
                        >
                            <option value="arrived_last_night">
                                They arrived; keep {preview.endedStay.stayDates}
                            </option>
                            {!preview.endedStay.arrivingTodayBlocked && (
                                <option value="arriving_today">
                                    They arrive today; move to{' '}
                                    {preview.endedStay.today} →{' '}
                                    {preview.endedStay.tomorrow}
                                </option>
                            )}
                        </select>
                        {!arriving && (
                            <label className="grid gap-1">
                                Arrival time
                                <Input
                                    type="time"
                                    value={arrivedAt}
                                    onChange={(event) =>
                                        setArrivedAt(event.target.value)
                                    }
                                />
                            </label>
                        )}
                    </div>
                )}
                {needsCard &&
                    (preview?.canCheckInWithoutCard ? (
                        <label className="flex items-center gap-2 text-sm">
                            <Checkbox
                                checked={withoutCard}
                                onCheckedChange={(checked) =>
                                    setWithoutCard(checked === true)
                                }
                            />
                            Check in without missing registration cards
                        </label>
                    ) : (
                        <p className="text-sm">
                            Complete the missing registration cards before
                            check-in.
                        </p>
                    ))}
                {can('folio.waive-tax') && (
                    <TaxPaidElsewhere
                        property={property}
                        reservation={reservation}
                        units={picked}
                        onSaved={reload}
                    />
                )}
                {methods.length > 0 && (
                    <PaymentFields
                        collections={collections}
                        methods={methods}
                        payment={payment}
                        onChange={setPayment}
                    />
                )}
                {paying && (
                    <p className="font-medium">
                        Collect now <PropertyMoney amount={total} />
                    </p>
                )}
                <DialogFooter>
                    <Button
                        variant="outline"
                        disabled={processing}
                        onClick={() => setOpen(false)}
                    >
                        Cancel
                    </Button>
                    <Button
                        disabled={!picked.length || processing || incomplete}
                        onClick={submit}
                    >
                        {processing
                            ? 'Checking in…'
                            : paying
                              ? `Check in ${picked.length} and collect`
                              : `Check in ${picked.length}`}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
