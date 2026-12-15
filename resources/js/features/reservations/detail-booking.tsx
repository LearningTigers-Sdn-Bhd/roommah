import { useForm } from '@inertiajs/react';
import { useState } from 'react';
import { updateCompany } from '@/actions/App/Http/Controllers/Reservations/ReservationDetailsController';
import { update } from '@/actions/App/Http/Controllers/Reservations/ReservationGroupController';
import { EnumSelect } from '@/components/app/enum-select';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Combobox } from '@/components/ui/combobox';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import type {
    Detail,
    DetailFormProps,
} from '@/features/reservations/detail-access';
import { DetailDialog } from '@/features/reservations/detail-dialog';
import { DetailField } from '@/features/reservations/detail-field';
import { DetailRemarksDialog } from '@/features/reservations/detail-remarks-dialog';

const billing = [
    { value: 'master_pays', label: 'Master folio pays' },
    { value: 'master_pays_all', label: 'Master folio pays all' },
    { value: 'each_pays', label: 'Each unit pays' },
];
const payers = [
    { value: 'default', label: 'Property default' },
    { value: 'company', label: 'Company pays' },
    { value: 'guest', label: 'Guest pays' },
];
const remarkKinds = ['housekeeping', 'dietary', 'package', 'payment'] as const;
export function DetailBooking({ detail }: { detail: Detail }) {
    const { page, options } = detail;
    const [dialog, setDialog] = useState<
        'company' | 'group' | 'remarks' | null
    >(null);
    const onClose = () => setDialog(null);
    const rows = [
        ['Source', page.bookingSource?.name],
        ['External reference', page.externalReference],
        ['Company', page.company?.name ?? 'None'],
        ['Group', page.groupName],
        [
            'Billing',
            billing.find((item) => item.value === page.billingMode)?.label,
        ],
        [
            'Collected taxes',
            page.company &&
                payers.find(
                    (item) =>
                        item.value === (page.collectedTaxesPayer ?? 'default'),
                )?.label,
        ],
        ['Market segment', page.marketSegment?.name],
        ['Sales person', page.salesPerson?.name],
        ['Created by', page.creatorName],
    ];
    return (
        <Card className="min-w-0 gap-3 p-4 text-sm">
            <h2 className="text-base font-semibold">Booking details</h2>
            <dl className="space-y-2">
                {rows.map(
                    ([label, value]) =>
                        value && (
                            <div
                                className="flex flex-wrap justify-between gap-x-3"
                                key={label}
                            >
                                <dt className="text-muted-foreground">
                                    {label}
                                </dt>
                                <dd>{value}</dd>
                            </div>
                        ),
                )}
            </dl>
            {options && (
                <div className="flex flex-wrap gap-2">
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => setDialog('group')}
                    >
                        Group and billing
                    </Button>
                    <Button
                        variant="outline"
                        size="sm"
                        onClick={() => setDialog('company')}
                    >
                        Edit company
                    </Button>
                </div>
            )}
            <div className="flex flex-wrap items-center justify-between gap-2 border-t pt-3">
                <h3 className="font-semibold">Notes and remarks</h3>
                {options && (
                    <Button
                        size="sm"
                        variant="ghost"
                        onClick={() => setDialog('remarks')}
                    >
                        Edit remarks
                    </Button>
                )}
            </div>
            {page.notes && <p className="whitespace-pre-line">{page.notes}</p>}
            {remarkKinds.map(
                (key) =>
                    page.remarks[key] && (
                        <div key={key}>
                            <p className="text-muted-foreground capitalize">
                                {key}
                            </p>
                            <p className="whitespace-pre-line">
                                {page.remarks[key]}
                            </p>
                        </div>
                    ),
            )}
            {!page.notes && !Object.keys(page.remarks).length && (
                <p className="text-muted-foreground">No remarks yet.</p>
            )}
            {options &&
                dialog &&
                (dialog === 'remarks' ? (
                    <DetailRemarksDialog detail={detail} onClose={onClose} />
                ) : (
                    <Billing detail={detail} mode={dialog} onClose={onClose} />
                ))}
        </Card>
    );
}

function Billing({
    detail,
    mode,
    onClose,
}: DetailFormProps & { mode: 'company' | 'group' }) {
    const { page, options } = detail;
    const company = mode === 'company';
    const form = useForm({
        group_name: page.groupName ?? '',
        billing_mode: page.billingMode,
        company_id: String(page.company?.id ?? 'none'),
        collected_taxes_payer: page.collectedTaxesPayer ?? 'default',
        credit_override_reason: '',
    });
    const { data, setData, errors } = form;
    const companies =
        options?.companies.map((c) => ({
            value: String(c.id),
            label: c.name,
        })) ?? [];
    if (
        page.company &&
        !companies.some((c) => c.value === String(page.company?.id))
    )
        companies.unshift({
            value: String(page.company.id),
            label: page.company.name,
        });
    form.transform((values) => {
        const collected_taxes_payer =
            values.collected_taxes_payer === 'default'
                ? null
                : values.collected_taxes_payer;
        return company
            ? {
                  company_id:
                      values.company_id === 'none' ? null : values.company_id,
                  credit_override_reason: values.credit_override_reason,
                  collected_taxes_payer,
              }
            : {
                  group_name: values.group_name,
                  billing_mode: values.billing_mode,
                  collected_taxes_payer,
              };
    });
    return (
        <DetailDialog
            title={company ? 'Edit company' : 'Group and billing'}
            description="Changes affect how future charges are routed."
            label="Save changes"
            form={form}
            action={
                company ? updateCompany(detail.params) : update(detail.params)
            }
            fields={Object.keys(data)}
            onClose={onClose}
            disabled={
                company &&
                data.company_id === String(page.company?.id ?? 'none')
            }
        >
            {company ? (
                <DetailField label="Company" error={errors.company_id}>
                    <Combobox
                        label="Company"
                        placeholder="Select a company"
                        value={data.company_id}
                        options={[
                            { value: 'none', label: 'No company' },
                            ...companies,
                        ]}
                        onValueChange={(value) => setData('company_id', value)}
                    />
                </DetailField>
            ) : (
                <>
                    <DetailField
                        label="Group name"
                        id="group_name"
                        error={errors.group_name}
                    >
                        <Input
                            id="group_name"
                            maxLength={150}
                            value={data.group_name}
                            onChange={(e) =>
                                setData('group_name', e.target.value)
                            }
                        />
                    </DetailField>
                    <DetailField
                        label="Billing mode"
                        id="billing_mode"
                        error={errors.billing_mode}
                    >
                        <EnumSelect
                            id="billing_mode"
                            value={data.billing_mode}
                            options={billing}
                            onValueChange={(value) =>
                                setData('billing_mode', value)
                            }
                        />
                    </DetailField>
                </>
            )}
            {data.company_id !== 'none' && (
                <DetailField
                    label="Collected taxes"
                    id="collected_taxes_payer"
                    error={errors.collected_taxes_payer}
                >
                    <EnumSelect
                        id="collected_taxes_payer"
                        value={data.collected_taxes_payer}
                        options={payers}
                        onValueChange={(value) =>
                            setData('collected_taxes_payer', value)
                        }
                    />
                </DetailField>
            )}
            {company && detail.credit && (
                <DetailField
                    label="Credit override reason (optional)"
                    id="credit_override_reason"
                    error={errors.credit_override_reason}
                >
                    <Textarea
                        id="credit_override_reason"
                        maxLength={500}
                        value={data.credit_override_reason}
                        onChange={(e) =>
                            setData('credit_override_reason', e.target.value)
                        }
                    />
                </DetailField>
            )}
        </DetailDialog>
    );
}
