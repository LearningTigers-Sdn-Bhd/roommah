import { ActionDialog } from '@/components/app/action-dialog';
import { Button } from '@/components/ui/button';
import type { StatementProps } from '@/features/finance/owner-statements/types';
import { useSetupAccess } from '@/hooks/use-setup-access';
import { options } from '@/lib/options';
import { issue, voidMethod, pdf } from '@/routes/finance/owner-statements';
import { store } from '@/routes/finance/owner-statements/payments';
export function StatementActions({
    detail: d,
    canManage,
    paymentMethods,
    paymentStatuses,
}: StatementProps) {
    const { editable, propertyCode: property } = useSetupAccess(
        'owner_statements.manage',
    );
    const args = { property, unitOwner: d.ownerId, month: d.statement.month };
    const revision = d.latestRevision ?? 0;
    const current =
        d.isDraft ||
        (d.selectedRevision === revision &&
            d.revisions[0]?.status === 'issued');
    const manage =
        editable && canManage && current && d.status !== 'in_progress';
    const name = d.statement.ownerName + ' · ' + args.month;
    return (
        <div className="flex flex-wrap gap-2">
            {d.selectedRevision && (
                <Button asChild size="sm" variant="outline">
                    <a
                        href={pdf.url(args, {
                            query: { revision: d.selectedRevision },
                        })}
                    >
                        Download PDF
                    </a>
                </Button>
            )}
            {manage && (
                <ActionDialog
                    key={revision}
                    title={revision ? 'Reissue' : 'Issue statement'}
                    description={
                        'Freeze the latest calculation for ' +
                        name +
                        '? Any previous issue becomes historical.'
                    }
                    route={issue(args)}
                    values={{ revision }}
                />
            )}
            {manage && !d.isDraft && (
                <>
                    <ActionDialog
                        key={revision}
                        title="Void statement"
                        description={
                            'Void ' + name + ' revision ' + revision + '?'
                        }
                        route={voidMethod(args)}
                        values={{ revision }}
                        fields={[
                            {
                                name: 'reason',
                                label: 'Reason',
                                type: 'textarea',
                                required: true,
                                maxLength: 300,
                            },
                        ]}
                    />
                    <ActionDialog
                        title="Record payment status"
                        description={
                            'Record the status for ' +
                            name +
                            '. This does not initiate a transfer.'
                        }
                        route={store(args)}
                        fields={[
                            {
                                name: 'status',
                                label: 'Status',
                                required: true,
                                options: {
                                    '': 'Choose status',
                                    ...options(
                                        paymentStatuses.filter(
                                            (s) =>
                                                s.value !== 'pending' &&
                                                (d.payment?.status !== 'paid' ||
                                                    s.value === 'failed'),
                                        ),
                                    ),
                                },
                            },
                            {
                                name: 'amount',
                                label: 'Amount for paid or partially paid',
                                type: 'money',
                            },
                            {
                                name: 'paid_on',
                                label: 'Payment date for paid or partially paid',
                                type: 'date',
                            },
                            {
                                name: 'method',
                                label: 'Payment method',
                                options: {
                                    '': 'Not specified',
                                    ...options(paymentMethods),
                                },
                            },
                            {
                                name: 'reference',
                                label: 'Reference',
                                maxLength: 120,
                            },
                            {
                                name: 'note',
                                type: 'textarea',
                                label: 'Note (required for hold)',
                                maxLength: 500,
                            },
                        ]}
                        confirm="Record status"
                    />
                </>
            )}
        </div>
    );
}
