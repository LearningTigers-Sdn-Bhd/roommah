import { useForm } from '@inertiajs/react';
import { RotateCcw } from 'lucide-react';
import { useState } from 'react';
import {
    resetConfirmationLetter,
    updateConfirmationLetter,
} from '@/actions/App/Http/Controllers/Reservations/ReservationDocumentController';
import { EnumSelect } from '@/components/app/enum-select';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { DetailFormProps } from '@/features/reservations/detail-access';
import { DetailConfirm } from '@/features/reservations/detail-confirm';
import { DetailDialog } from '@/features/reservations/detail-dialog';
import { DetailField } from '@/features/reservations/detail-field';

const locales = [
    { value: 'en', label: 'English' },
    { value: 'ms', label: 'Bahasa Melayu' },
];

export function ConfirmationLetterDialog({ detail, onClose }: DetailFormProps) {
    const letters = detail.page.confirmationLetters;
    const first = letters[0];
    const [resetting, setResetting] = useState(false);
    const form = useForm({
        locale: first?.locale ?? 'en',
        body: first?.body ?? '',
        show_recipient: first?.show_recipient ?? true,
        show_prices: first?.show_prices ?? true,
        show_cancellation_policy: first?.show_cancellation_policy ?? true,
        show_payment_details: first?.show_payment_details ?? false,
    });
    const current = letters.find((item) => item.locale === form.data.locale);

    function switchLocale(locale: string) {
        const next = letters.find((item) => item.locale === locale);
        form.setData({
            locale,
            body: next?.body ?? '',
            show_recipient: next?.show_recipient ?? true,
            show_prices: next?.show_prices ?? true,
            show_cancellation_policy: next?.show_cancellation_policy ?? true,
            show_payment_details: next?.show_payment_details ?? false,
        });
    }

    return (
        <>
            <DetailDialog
                title="Confirmation letter"
                description="Customise the confirmation letter text and visible sections for this reservation."
                label="Save letter"
                form={form}
                action={updateConfirmationLetter(detail.params)}
                fields={[
                    'locale',
                    'body',
                    'show_recipient',
                    'show_prices',
                    'show_cancellation_policy',
                    'show_payment_details',
                ]}
                onClose={onClose}
            >
                <div className="flex flex-wrap items-end justify-between gap-2">
                    <DetailField
                        id="letter_locale"
                        label="Language"
                        error={form.errors.locale}
                    >
                        <EnumSelect
                            id="letter_locale"
                            value={form.data.locale}
                            options={locales}
                            onValueChange={switchLocale}
                        />
                    </DetailField>
                    {current?.custom && (
                        <Button
                            type="button"
                            size="sm"
                            variant="outline"
                            onClick={() => setResetting(true)}
                        >
                            <RotateCcw />
                            Reset to default
                        </Button>
                    )}
                </div>
                <DetailField
                    id="letter_body"
                    label="Letter body"
                    error={form.errors.body}
                >
                    <Textarea
                        id="letter_body"
                        rows={8}
                        maxLength={10000}
                        value={form.data.body}
                        onChange={(e) => form.setData('body', e.target.value)}
                    />
                </DetailField>
                <div className="grid gap-3 sm:grid-cols-2">
                    {(
                        [
                            ['show_recipient', 'Show recipient details'],
                            ['show_prices', 'Show room prices'],
                            [
                                'show_cancellation_policy',
                                'Show cancellation policy',
                            ],
                            ['show_payment_details', 'Show payment details'],
                        ] as const
                    ).map(([key, label]) => (
                        <Label
                            key={key}
                            htmlFor={key}
                            className="flex items-center gap-2 font-normal"
                        >
                            <Checkbox
                                id={key}
                                checked={form.data[key]}
                                onCheckedChange={(checked) =>
                                    form.setData(key, checked === true)
                                }
                            />
                            {label}
                        </Label>
                    ))}
                </div>
            </DetailDialog>
            {resetting && (
                <DetailConfirm
                    title="Reset confirmation letter?"
                    description="This removes the custom letter for the selected language and restores the property default."
                    label="Reset letter"
                    action={resetConfirmationLetter(detail.params, {
                        query: { locale: form.data.locale },
                    })}
                    onClose={() => {
                        setResetting(false);
                        onClose();
                    }}
                />
            )}
        </>
    );
}
