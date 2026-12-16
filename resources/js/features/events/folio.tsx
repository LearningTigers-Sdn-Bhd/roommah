import { DateText } from '@/components/app/date-text';
import { MoneyText } from '@/components/app/money-text';
import { Editor } from '@/components/app/editor';
import { Pick } from '@/components/app/pick';
import { usePage } from '@inertiajs/react';
import type { UrlMethodPair } from '@inertiajs/core';
import { useState } from 'react';
import { Card } from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { RecordPaymentDialog } from '@/features/folio/record-payment-dialog';
import { RefundDialog } from '@/features/folio/refund-dialog';
import { VoidPaymentDialog } from '@/features/folio/void-payment-dialog';
import { ApplyDiscountDialog } from '@/features/folio/apply-discount-dialog';
import { usePermissions } from '@/hooks/use-permissions';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import api from '@/routes/events/folios';
type Row = App.Data.Folio.FolioRowData;
export type Statement = Pick<
    App.Data.Folio.FolioTabData,
    'discounts' | 'chargeItems' | 'paymentMethods' | 'paymentPurposes'
> & {
    id: number;
    number: string;
    balance: string;
    status: string;
    invoiceNumber: string | null;
    canSettle: boolean;
    hasArInvoice: boolean;
    rows: Row[];
};
function chargeKey() {
    return (
        crypto.randomUUID?.() ??
        Array.from(crypto.getRandomValues(new Uint32Array(4))).join('-')
    );
}
function Charge({
    items,
    params,
}: {
    items: Statement['chargeItems'];
    params: [string, number, number];
}) {
    const f = useRefusableForm({
        charge_item_id: items[0]?.id,
        quantity: '1',
        amount: items[0]?.default_amount ?? '',
        description: '',
        notes: '',
        idempotency_key: chargeKey(),
    });
    const item = items.find((i) => i.id === f.data.charge_item_id);
    return (
        <Editor
            title="Post charge"
            pending={f.processing}
            errors={f.errors}
            refusal={f.refusal}
            save={() => {
                if (window.confirm('Post this charge?'))
                    f.send(api.charges.store(params), () => {
                        f.reset();
                        f.setData('idempotency_key', chargeKey());
                    });
            }}
        >
            <Pick
                label="Charge item"
                options={items}
                value={f.data.charge_item_id}
                onChange={(v) =>
                    f.setData({
                        ...f.data,
                        charge_item_id: Number(v),
                        amount:
                            items.find((i) => i.id === Number(v))
                                ?.default_amount ?? '',
                    })
                }
            />
            <label>
                Quantity
                <Input
                    required
                    type="number"
                    min={1}
                    max={999}
                    value={f.data.quantity}
                    onChange={(e) => f.setData('quantity', e.target.value)}
                />
            </label>
            <label>
                Unit amount
                <Input
                    required
                    inputMode="decimal"
                    readOnly={!!item?.default_amount && !item.allow_override}
                    value={f.data.amount}
                    onChange={(e) => f.setData('amount', e.target.value)}
                />
            </label>
            <label>
                Description
                <Input
                    value={f.data.description}
                    onChange={(e) => f.setData('description', e.target.value)}
                />
            </label>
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
export function EventFolio({
    folio: f,
    eventId,
    currency,
    confirmed,
}: {
    folio: Statement;
    eventId: number;
    currency: string;
    confirmed: boolean;
}) {
    const { currentProperty, supportAccess, businessDate, currencyDecimals } =
        usePage().props;
    const property = currentProperty!.code;
    const { can } = usePermissions();
    const [dialog, setDialog] = useState<{ mode: string; row?: Row }>();
    const [lines, setLines] = useState<number[]>([]);
    const action = useRefusableForm({});
    const open = f.status === 'open';
    const params: [string, number, number] = [property, eventId, f.id];
    const shared = {
        property,
        eventId,
        folioId: f.id,
        currency,
        decimals: currencyDecimals ?? 2,
        paymentMethods: f.paymentMethods,
        onClose: () => setDialog(undefined),
    };
    function button(label: string, endpoint: UrlMethodPair) {
        return (
            <Button
                variant="outline"
                disabled={action.processing}
                onClick={() => {
                    if (window.confirm(label + '?')) action.send(endpoint);
                }}
            >
                {label}
            </Button>
        );
    }
    return (
        <Card className="min-w-0 p-5">
            <h2 className="text-xl font-semibold">
                Folio {f.number} · {f.status}
            </h2>
            <strong>
                Balance{' '}
                <MoneyText
                    amount={f.balance}
                    currency={currency}
                    decimals={currencyDecimals ?? 2}
                />
            </strong>
            {!f.rows.length && 'No postings.'}
            {f.rows.map((r) => (
                <div className="grid gap-2 border-t pt-3" key={r.key}>
                    <div className="flex flex-wrap justify-between gap-2">
                        <span>
                            {r.printable && r.lineId && (
                                <input
                                    type="checkbox"
                                    aria-label={'Voucher ' + r.description}
                                    checked={lines.includes(r.lineId)}
                                    onChange={(e) =>
                                        setLines(
                                            e.target.checked
                                                ? [...lines, r.lineId!]
                                                : lines.filter(
                                                      (l) => l !== r.lineId,
                                                  ),
                                        )
                                    }
                                />
                            )}{' '}
                            {r.date && <DateText value={r.date} />} ·{' '}
                            {r.description}{' '}
                            {r.tags.map((t) => t.label).join(' · ')}
                        </span>
                        <strong>
                            <MoneyText
                                amount={r.amount}
                                currency={currency}
                                decimals={currencyDecimals ?? 2}
                            />
                        </strong>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {r.paymentId && r.canDownloadReceipt && (
                            <a
                                className="underline"
                                href={api.payments.receipt.url([
                                    ...params,
                                    r.paymentId,
                                ])}
                            >
                                Receipt
                            </a>
                        )}
                        {!supportAccess &&
                            open &&
                            r.actions.map((a) => {
                                if (a === 'reverse' && r.lineId)
                                    return (
                                        <span key={a}>
                                            {button(
                                                'Reverse line',
                                                api.lines.reverse([
                                                    ...params,
                                                    r.lineId,
                                                ]),
                                            )}
                                        </span>
                                    );
                                if (a === 'remove_discount' && r.lineId)
                                    return (
                                        <span key={a}>
                                            {button(
                                                'Remove discount',
                                                api.discounts.destroy([
                                                    ...params,
                                                    r.lineId,
                                                ]),
                                            )}
                                        </span>
                                    );
                                return (
                                    (a === 'refund' || a === 'void') && (
                                        <Button
                                            key={a}
                                            variant="outline"
                                            onClick={() =>
                                                setDialog({ mode: a, row: r })
                                            }
                                        >
                                            {a} payment
                                        </Button>
                                    )
                                );
                            })}
                    </div>
                </div>
            ))}
            {lines.length > 0 && (
                <a
                    className="underline"
                    href={api.voucher.url(params, { query: { lines } })}
                >
                    Voucher PDF
                </a>
            )}
            {!open && f.invoiceNumber && can('folio.print-voucher') && (
                <a className="underline" href={api.invoice.url(params)}>
                    Invoice {f.invoiceNumber}
                </a>
            )}
            {!supportAccess && (
                <>
                    {open && !!f.chargeItems.length && (
                        <Charge items={f.chargeItems} params={params} />
                    )}
                    <div className="flex flex-wrap gap-2">
                        {open ? (
                            <>
                                {can('payment.record') && businessDate && (
                                    <Button
                                        disabled={!f.paymentMethods.length}
                                        onClick={() =>
                                            setDialog({ mode: 'payment' })
                                        }
                                    >
                                        Record payment
                                    </Button>
                                )}
                                {!!f.discounts.length && (
                                    <Button
                                        variant="outline"
                                        onClick={() =>
                                            setDialog({ mode: 'discount' })
                                        }
                                    >
                                        Apply discount
                                    </Button>
                                )}
                                {can('payment.refund') &&
                                    f.balance.startsWith('-') && (
                                        <Button
                                            onClick={() =>
                                                setDialog({ mode: 'refund' })
                                            }
                                        >
                                            Refund credit
                                        </Button>
                                    )}
                                {f.canSettle &&
                                    button(
                                        'Settle to city ledger',
                                        api.cityLedger(params),
                                    )}
                                {can('folio.close') &&
                                    button(
                                        confirmed
                                            ? 'Close folio and complete event'
                                            : 'Close folio',
                                        api.close(params),
                                    )}
                            </>
                        ) : (
                            can('folio.reopen') &&
                            (f.hasArInvoice
                                ? can('city-ledger.invoice') &&
                                  button(
                                      'Void invoice and reopen',
                                      api.voidInvoiceAndReopen(params),
                                  )
                                : button('Reopen folio', api.reopen(params)))
                        )}
                    </div>
                </>
            )}
            <p role="alert">
                {action.refusal || Object.values(action.errors).join(' ')}
            </p>
            {dialog?.mode === 'payment' && businessDate && (
                <RecordPaymentDialog
                    {...shared}
                    paymentPurposes={f.paymentPurposes}
                    businessDate={businessDate}
                    folio={{
                        key: String(f.id),
                        balance: f.balance,
                        name: f.number,
                        paymentUnitId: null,
                    }}
                />
            )}
            {dialog?.mode === 'discount' && (
                <ApplyDiscountDialog {...shared} discounts={f.discounts} />
            )}
            {dialog?.mode === 'refund' && (
                <RefundDialog
                    {...shared}
                    paymentRow={dialog.row}
                    creditAmount={f.balance}
                />
            )}
            {dialog?.mode === 'void' && dialog.row && (
                <VoidPaymentDialog {...shared} paymentRow={dialog.row} />
            )}
        </Card>
    );
}
