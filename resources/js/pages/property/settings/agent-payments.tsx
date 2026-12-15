import { Head, useForm } from '@inertiajs/react';
import { update } from '@/actions/App/Http/Controllers/Property/AgentPaymentSettingsController';
import { FormSection } from '@/components/app/form-section';
import InputError from '@/components/app/input-error';
import { PageHeader } from '@/components/app/page-header';
import { PropertySettingsNav } from '@/components/app/property-settings-nav';
import { SaveBar } from '@/components/app/save-bar';
import { UnsavedChangesDialog } from '@/components/app/unsaved-changes-dialog';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { useSetupAccess } from '@/hooks/use-setup-access';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';

type Props = {
    terms: {
        agent_deposit_percent: number | string | null;
        agent_deposit_hours: number | null;
        agent_full_payment_days: number | null;
    };
};

export default function PropertySettingsAgentPayments({ terms }: Props) {
    const { propertyCode, locked, editable } =
        useSetupAccess('settings.manage');
    const form = useForm({
        agent_deposit_percent:
            terms.agent_deposit_percent !== null
                ? String(terms.agent_deposit_percent)
                : '',
        agent_deposit_hours:
            terms.agent_deposit_hours !== null
                ? String(terms.agent_deposit_hours)
                : '',
        agent_full_payment_days:
            terms.agent_full_payment_days !== null
                ? String(terms.agent_full_payment_days)
                : '',
    });
    const unsaved = useUnsavedChanges(form.isDirty);

    return (
        <div className="mx-auto grid w-full max-w-4xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Agent payment terms" />
            <PropertySettingsNav />
            <PageHeader
                title="Agent payment terms"
                description="Default deposit percentage, deposit due window and full-payment deadline for travel agent bookings."
            />
            {locked && (
                <p role="status" className="text-sm text-muted-foreground">
                    Withdraw the go-live request before changing setup.
                </p>
            )}
            <form
                noValidate
                className="grid gap-6"
                onSubmit={(event) => {
                    event.preventDefault();
                    if (!editable || form.processing) return;
                    form.transform((data) => ({
                        agent_deposit_percent:
                            data.agent_deposit_percent === ''
                                ? null
                                : Number(data.agent_deposit_percent),
                        agent_deposit_hours:
                            data.agent_deposit_hours === ''
                                ? null
                                : Number(data.agent_deposit_hours),
                        agent_full_payment_days:
                            data.agent_full_payment_days === ''
                                ? null
                                : Number(data.agent_full_payment_days),
                    }));
                    form.submit(update(propertyCode), { preserveScroll: true });
                }}
            >
                <FormSection title="Payment deadlines">
                    <div className="grid gap-4 sm:grid-cols-3">
                        <Field>
                            <FieldLabel htmlFor="ap-deposit-pct">
                                Deposit (%)
                            </FieldLabel>
                            <Input
                                id="ap-deposit-pct"
                                type="number"
                                min={0}
                                max={100}
                                disabled={!editable}
                                value={form.data.agent_deposit_percent}
                                onChange={(e) =>
                                    form.setData(
                                        'agent_deposit_percent',
                                        e.target.value,
                                    )
                                }
                            />
                            <InputError
                                message={form.errors.agent_deposit_percent}
                            />
                        </Field>
                        <Field>
                            <FieldLabel htmlFor="ap-deposit-hrs">
                                Deposit due (hours)
                            </FieldLabel>
                            <Input
                                id="ap-deposit-hrs"
                                type="number"
                                min={0}
                                disabled={!editable}
                                value={form.data.agent_deposit_hours}
                                onChange={(e) =>
                                    form.setData(
                                        'agent_deposit_hours',
                                        e.target.value,
                                    )
                                }
                            />
                            <InputError
                                message={form.errors.agent_deposit_hours}
                            />
                        </Field>
                        <Field>
                            <FieldLabel htmlFor="ap-full-days">
                                Full payment before arrival (days)
                            </FieldLabel>
                            <Input
                                id="ap-full-days"
                                type="number"
                                min={0}
                                disabled={!editable}
                                value={form.data.agent_full_payment_days}
                                onChange={(e) =>
                                    form.setData(
                                        'agent_full_payment_days',
                                        e.target.value,
                                    )
                                }
                            />
                            <InputError
                                message={form.errors.agent_full_payment_days}
                            />
                        </Field>
                    </div>
                </FormSection>
                {editable && (
                    <SaveBar
                        processing={form.processing}
                        disabled={!form.isDirty}
                        onCancel={() => form.reset()}
                    />
                )}
            </form>
            <UnsavedChangesDialog
                open={unsaved.dialogOpen}
                onOpenChange={unsaved.setDialogOpen}
                onDiscard={unsaved.confirmDiscard}
            />
        </div>
    );
}
