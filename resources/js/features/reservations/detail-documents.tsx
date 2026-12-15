import { useForm } from '@inertiajs/react';
import { FileText, Mail } from 'lucide-react';
import { useState } from 'react';
import {
    bookingSummary,
    confirmationLetter,
    sendEmail,
} from '@/actions/App/Http/Controllers/Reservations/ReservationDocumentController';
import { EnumSelect } from '@/components/app/enum-select';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { ConfirmationLetterDialog } from '@/features/reservations/confirmation-letter-dialog';
import type {
    Detail,
    DetailFormProps,
} from '@/features/reservations/detail-access';
import { DetailDialog } from '@/features/reservations/detail-dialog';
import { DetailField } from '@/features/reservations/detail-field';

const locales = [
    { value: 'en', label: 'English' },
    { value: 'ms', label: 'Bahasa Melayu' },
];

const emailTypes = [
    { value: 'booking_confirmation', label: 'Booking confirmation' },
    { value: 'booking_summary', label: 'Booking summary' },
];

export function DetailDocuments({ detail }: { detail: Detail }) {
    const [dialog, setDialog] = useState<'letter' | 'email' | null>(null);
    const close = () => setDialog(null);

    return (
        <>
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button size="sm" variant="outline">
                        <FileText />
                        Documents
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end">
                    <DropdownMenuItem asChild>
                        <a
                            href={confirmationLetter.url(detail.params, {
                                query: { locale: 'en' },
                            })}
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            Confirmation letter (EN)
                        </a>
                    </DropdownMenuItem>
                    <DropdownMenuItem asChild>
                        <a
                            href={confirmationLetter.url(detail.params, {
                                query: { locale: 'ms' },
                            })}
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            Confirmation letter (MS)
                        </a>
                    </DropdownMenuItem>
                    <DropdownMenuItem asChild>
                        <a
                            href={bookingSummary.url(detail.params)}
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            Booking summary (PDF)
                        </a>
                    </DropdownMenuItem>
                    <DropdownMenuItem asChild>
                        <a
                            href={bookingSummary.url(detail.params, {
                                query: { without_prices: 1 },
                            })}
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            Booking summary without prices
                        </a>
                    </DropdownMenuItem>
                    {detail.manage && (
                        <>
                            <DropdownMenuSeparator />
                            {detail.page.confirmationLetters.length > 0 && (
                                <DropdownMenuItem
                                    onSelect={() => setDialog('letter')}
                                >
                                    Edit confirmation letter
                                </DropdownMenuItem>
                            )}
                            <DropdownMenuItem
                                onSelect={() => setDialog('email')}
                            >
                                <Mail />
                                Send guest email
                            </DropdownMenuItem>
                        </>
                    )}
                </DropdownMenuContent>
            </DropdownMenu>
            {detail.manage && dialog === 'letter' && (
                <ConfirmationLetterDialog detail={detail} onClose={close} />
            )}
            {detail.manage && dialog === 'email' && (
                <EmailDialog detail={detail} onClose={close} />
            )}
        </>
    );
}

function EmailDialog({ detail, onClose }: DetailFormProps) {
    const form = useForm({
        email_key: 'booking_confirmation',
        recipient_email: detail.page.booker?.email ?? '',
        locale: 'en',
    });

    return (
        <DetailDialog
            title="Send guest email"
            description="Send a reservation document to the guest by email."
            label="Send email"
            form={form}
            action={sendEmail(detail.params)}
            fields={['email_key', 'recipient_email', 'locale']}
            onClose={onClose}
        >
            <DetailField
                id="email_key"
                label="Email type"
                error={form.errors.email_key}
            >
                <EnumSelect
                    id="email_key"
                    value={form.data.email_key}
                    options={emailTypes}
                    onValueChange={(value) => form.setData('email_key', value)}
                />
            </DetailField>
            <DetailField
                id="recipient_email"
                label="Recipient email"
                error={form.errors.recipient_email}
            >
                <Input
                    id="recipient_email"
                    type="email"
                    required
                    value={form.data.recipient_email}
                    onChange={(e) =>
                        form.setData('recipient_email', e.target.value)
                    }
                />
            </DetailField>
            <DetailField
                id="email_locale"
                label="Language"
                error={form.errors.locale}
            >
                <EnumSelect
                    id="email_locale"
                    value={form.data.locale}
                    options={locales}
                    onValueChange={(value) => form.setData('locale', value)}
                />
            </DetailField>
        </DetailDialog>
    );
}
