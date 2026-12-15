import { Link } from '@inertiajs/react';
import { DateText } from '@/components/app/date-text';
import { OfficePage } from '@/components/app/office-page';
import { PropertyMoney } from '@/components/app/property-money';
import { RecordDetails } from '@/components/app/record-details';
import { SubmissionStatus } from '@/features/finance/e-invoices/submission-status';
import { SubmissionActions } from '@/features/finance/e-invoices/submission-actions';
import { scopes, type Detail } from '@/features/finance/e-invoices/types';
import { useSetupAccess } from '@/hooks/use-setup-access';
import { index, show } from '@/routes/finance/e-invoices';
export default function Show({ submission: s }: { submission: Detail }) {
    const { propertyCode: property, editable } =
        useSetupAccess('einvoice.manage');
    return (
        <OfficePage
            title={s.document_number}
            parent={{ title: 'E-invoices', href: index(property) }}
            actions={
                <Link className="text-sm underline" href={index(property)}>
                    All submissions
                </Link>
            }
        >
            <RecordDetails
                items={{
                    Status: <SubmissionStatus status={s.status} />,
                    Source: scopes[s.scope],
                    Type: {
                        '01': 'Invoice',
                        '02': 'Credit note',
                        '04': 'Refund note',
                    }[s.type],
                    Total: <PropertyMoney amount={s.total_amount} />,
                    Tax: <PropertyMoney amount={s.tax_amount} />,
                    'LHDN UUID': s.lhdn_uuid,
                    Sent: s.sent_at && <DateText value={s.sent_at} />,
                    Validated: s.validated_at && (
                        <DateText value={s.validated_at} />
                    ),
                    'Last checked': s.last_checked_at && (
                        <DateText value={s.last_checked_at} />
                    ),
                    Cancelled: s.cancelled_at && (
                        <DateText value={s.cancelled_at} />
                    ),
                    'Cancellation reason': s.cancel_reason,
                    'Validation issue': s.failure_reason?.replaceAll('_', ' '),
                }}
            />
            {s.original_submission_id && (
                <Link
                    className="underline"
                    href={show([property, s.original_submission_id])}
                >
                    Original submission
                </Link>
            )}
            {(s.status === 'pending' || s.status === 'submitted') && (
                <p role="status">
                    Awaiting confirmation. Check status instead of resubmitting.
                </p>
            )}
            {editable && (
                <SubmissionActions submission={s} property={property} />
            )}
        </OfficePage>
    );
}
