import { Head, useForm, usePage } from '@inertiajs/react';
import { update } from '@/actions/App/Http/Controllers/Property/PropertySettingsController';
import { EnumSelect } from '@/components/app/enum-select';
import { FormSection } from '@/components/app/form-section';
import InputError from '@/components/app/input-error';
import { PageHeader } from '@/components/app/page-header';
import { PropertySettingsNav } from '@/components/app/property-settings-nav';
import { SaveBar } from '@/components/app/save-bar';
import { UnsavedChangesDialog } from '@/components/app/unsaved-changes-dialog';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { AssistantSettings } from '@/features/admin/assistant-settings';
import { WifiSettings } from '@/features/self-check-in/wifi-settings';
import { useSetupAccess } from '@/hooks/use-setup-access';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';

type Option = { value: string; label: string };

type PropertySetting = {
    currency: string;
    time_zone: string;
    default_locale: string;
    check_in_time: string;
    check_out_time: string;
    arrival_grace_minutes: number;
    auto_assign_rooms: boolean;
    weekend_nights: string;
    allow_support_access: boolean;
    allow_support_money_corrections: boolean;
    id_document_retention_days: number | null;
    auto_audit_enabled: boolean;
    audit_time: string;
    missed_arrival_policy: string;
    overdue_departure_policy: string;
};

type Props = {
    settings: PropertySetting;
    coreSettingsLocked: boolean;
    locales: Option[];
    weekendNights: Option[];
};

const MISSED_ARRIVAL_OPTIONS: Option[] = [
    { value: 'keep_as_late_arrival', label: 'Keep as late arrival' },
    { value: 'mark_no_show', label: 'Mark as no-show' },
];

const OVERDUE_DEPARTURE_OPTIONS: Option[] = [
    { value: 'block', label: 'Block night audit until resolved' },
    { value: 'extend_one_night', label: 'Extend stay by one night' },
];

export default function PropertySettingsGeneral({
    settings,
    coreSettingsLocked,
    locales,
    weekendNights,
}: Props) {
    const { propertyFeatures } = usePage().props;
    const { propertyCode, locked, editable } =
        useSetupAccess('settings.manage');
    const form = useForm({
        currency: settings.currency,
        time_zone: settings.time_zone,
        default_locale: settings.default_locale,
        check_in_time: settings.check_in_time,
        check_out_time: settings.check_out_time,
        arrival_grace_minutes: String(settings.arrival_grace_minutes),
        auto_assign_rooms: settings.auto_assign_rooms,
        weekend_nights: settings.weekend_nights,
        allow_support_access: settings.allow_support_access,
        allow_support_money_corrections:
            settings.allow_support_money_corrections,
        id_document_retention_days:
            settings.id_document_retention_days !== null
                ? String(settings.id_document_retention_days)
                : '',
        auto_audit_enabled: settings.auto_audit_enabled,
        audit_time: settings.audit_time,
        missed_arrival_policy: settings.missed_arrival_policy,
        overdue_departure_policy: settings.overdue_departure_policy,
    });
    const unsaved = useUnsavedChanges(form.isDirty);

    return (
        <div className="mx-auto grid w-full max-w-5xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="General settings" />
            <PropertySettingsNav />
            <PageHeader
                title="General settings"
                description="Configure currency, time zone, check-in/out times, night audit and support access."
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
                        ...(coreSettingsLocked
                            ? {}
                            : {
                                  currency: data.currency,
                                  time_zone: data.time_zone,
                              }),
                        default_locale: data.default_locale,
                        check_in_time: data.check_in_time,
                        check_out_time: data.check_out_time,
                        arrival_grace_minutes: data.arrival_grace_minutes,
                        auto_assign_rooms: data.auto_assign_rooms,
                        weekend_nights: data.weekend_nights,
                        allow_support_access: data.allow_support_access,
                        allow_support_money_corrections:
                            data.allow_support_money_corrections,
                        id_document_retention_days:
                            data.id_document_retention_days.trim() === ''
                                ? null
                                : Number(data.id_document_retention_days),
                        auto_audit_enabled: data.auto_audit_enabled,
                        audit_time: data.audit_time,
                        missed_arrival_policy: data.missed_arrival_policy,
                        overdue_departure_policy: data.overdue_departure_policy,
                    }));
                    form.submit(update(propertyCode), { preserveScroll: true });
                }}
            >
                <FormSection
                    title="Core locale & currency"
                    description={
                        coreSettingsLocked
                            ? 'Currency and time zone are locked once the property is live.'
                            : undefined
                    }
                >
                    <div className="grid gap-4 sm:grid-cols-3">
                        <Field>
                            <FieldLabel htmlFor="gen-currency">
                                Currency (ISO 4217)
                            </FieldLabel>
                            <Input
                                id="gen-currency"
                                maxLength={3}
                                disabled={!editable || coreSettingsLocked}
                                value={form.data.currency}
                                onChange={(e) =>
                                    form.setData(
                                        'currency',
                                        e.target.value.toUpperCase(),
                                    )
                                }
                            />
                            <InputError message={form.errors.currency} />
                        </Field>
                        <Field>
                            <FieldLabel htmlFor="gen-tz">Time zone</FieldLabel>
                            <Input
                                id="gen-tz"
                                disabled={!editable || coreSettingsLocked}
                                value={form.data.time_zone}
                                onChange={(e) =>
                                    form.setData('time_zone', e.target.value)
                                }
                            />
                            <InputError message={form.errors.time_zone} />
                        </Field>
                        <Field>
                            <FieldLabel htmlFor="gen-locale">
                                Default language
                            </FieldLabel>
                            <EnumSelect
                                id="gen-locale"
                                disabled={!editable}
                                value={form.data.default_locale}
                                options={locales}
                                onValueChange={(v) =>
                                    form.setData('default_locale', v)
                                }
                            />
                            <InputError message={form.errors.default_locale} />
                        </Field>
                    </div>
                </FormSection>

                <FormSection title="Check-in, check-out & rooms">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field>
                            <FieldLabel htmlFor="gen-ci">
                                Check-in time
                            </FieldLabel>
                            <Input
                                id="gen-ci"
                                type="time"
                                disabled={!editable}
                                value={form.data.check_in_time}
                                onChange={(e) =>
                                    form.setData(
                                        'check_in_time',
                                        e.target.value,
                                    )
                                }
                            />
                            <InputError message={form.errors.check_in_time} />
                        </Field>
                        <Field>
                            <FieldLabel htmlFor="gen-co">
                                Check-out time
                            </FieldLabel>
                            <Input
                                id="gen-co"
                                type="time"
                                disabled={!editable}
                                value={form.data.check_out_time}
                                onChange={(e) =>
                                    form.setData(
                                        'check_out_time',
                                        e.target.value,
                                    )
                                }
                            />
                            <InputError message={form.errors.check_out_time} />
                        </Field>
                        <Field>
                            <FieldLabel htmlFor="gen-grace">
                                Arrival grace period (minutes)
                            </FieldLabel>
                            <Input
                                id="gen-grace"
                                type="number"
                                min={0}
                                max={720}
                                disabled={!editable}
                                value={form.data.arrival_grace_minutes}
                                onChange={(e) =>
                                    form.setData(
                                        'arrival_grace_minutes',
                                        e.target.value,
                                    )
                                }
                            />
                            <InputError
                                message={form.errors.arrival_grace_minutes}
                            />
                        </Field>
                        <Field>
                            <FieldLabel htmlFor="gen-weekend">
                                Weekend nights
                            </FieldLabel>
                            <EnumSelect
                                id="gen-weekend"
                                disabled={!editable}
                                value={form.data.weekend_nights}
                                options={weekendNights}
                                onValueChange={(v) =>
                                    form.setData('weekend_nights', v)
                                }
                            />
                            <InputError message={form.errors.weekend_nights} />
                        </Field>
                        <Field className="sm:col-span-2">
                            <div className="flex min-h-8 items-center justify-between gap-2">
                                <FieldLabel htmlFor="gen-auto-assign">
                                    Auto-assign rooms on reservation
                                </FieldLabel>
                                <Switch
                                    id="gen-auto-assign"
                                    disabled={!editable}
                                    checked={form.data.auto_assign_rooms}
                                    onCheckedChange={(v) =>
                                        form.setData('auto_assign_rooms', v)
                                    }
                                />
                            </div>
                        </Field>
                    </div>
                </FormSection>

                <FormSection title="Night audit & retention">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field className="sm:col-span-2">
                            <div className="flex min-h-8 items-center justify-between gap-2">
                                <FieldLabel htmlFor="gen-auto-audit">
                                    Run night audit automatically
                                </FieldLabel>
                                <Switch
                                    id="gen-auto-audit"
                                    disabled={!editable}
                                    checked={form.data.auto_audit_enabled}
                                    onCheckedChange={(v) =>
                                        form.setData('auto_audit_enabled', v)
                                    }
                                />
                            </div>
                        </Field>
                        <Field>
                            <FieldLabel htmlFor="gen-audit-time">
                                Night audit time
                            </FieldLabel>
                            <Input
                                id="gen-audit-time"
                                type="time"
                                disabled={!editable}
                                value={form.data.audit_time}
                                onChange={(e) =>
                                    form.setData('audit_time', e.target.value)
                                }
                            />
                            <InputError message={form.errors.audit_time} />
                        </Field>
                        <Field>
                            <FieldLabel htmlFor="gen-retention">
                                ID document retention (days, optional)
                            </FieldLabel>
                            <Input
                                id="gen-retention"
                                type="number"
                                min={1}
                                max={3650}
                                disabled={!editable}
                                value={form.data.id_document_retention_days}
                                onChange={(e) =>
                                    form.setData(
                                        'id_document_retention_days',
                                        e.target.value,
                                    )
                                }
                            />
                            <InputError
                                message={form.errors.id_document_retention_days}
                            />
                        </Field>
                        <Field>
                            <FieldLabel htmlFor="gen-missed">
                                Missed arrival policy
                            </FieldLabel>
                            <EnumSelect
                                id="gen-missed"
                                disabled={!editable}
                                value={form.data.missed_arrival_policy}
                                options={MISSED_ARRIVAL_OPTIONS}
                                onValueChange={(v) =>
                                    form.setData('missed_arrival_policy', v)
                                }
                            />
                            <InputError
                                message={form.errors.missed_arrival_policy}
                            />
                        </Field>
                        <Field>
                            <FieldLabel htmlFor="gen-overdue">
                                Overdue departure policy
                            </FieldLabel>
                            <EnumSelect
                                id="gen-overdue"
                                disabled={!editable}
                                value={form.data.overdue_departure_policy}
                                options={OVERDUE_DEPARTURE_OPTIONS}
                                onValueChange={(v) =>
                                    form.setData('overdue_departure_policy', v)
                                }
                            />
                            <InputError
                                message={form.errors.overdue_departure_policy}
                            />
                        </Field>
                    </div>
                </FormSection>

                <FormSection title="Support access">
                    <div className="flex min-h-8 items-center justify-between gap-2">
                        <FieldLabel htmlFor="gen-support">
                            Allow Roommah support to work in this property
                        </FieldLabel>
                        <Switch
                            id="gen-support"
                            disabled={!editable}
                            checked={form.data.allow_support_access}
                            onCheckedChange={(v) =>
                                form.setData('allow_support_access', v)
                            }
                        />
                    </div>
                    <div className="flex min-h-8 items-center justify-between gap-2">
                        <FieldLabel htmlFor="gen-support-money">
                            Allow support to refund, void and issue credit notes
                        </FieldLabel>
                        <Switch
                            id="gen-support-money"
                            disabled={!editable}
                            checked={form.data.allow_support_money_corrections}
                            onCheckedChange={(v) =>
                                form.setData(
                                    'allow_support_money_corrections',
                                    v,
                                )
                            }
                        />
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
            <WifiSettings />
            {editable && propertyFeatures?.aiAssistant && (
                <AssistantSettings key={propertyCode} code={propertyCode} />
            )}
            <UnsavedChangesDialog
                open={unsaved.dialogOpen}
                onOpenChange={unsaved.setDialogOpen}
                onDiscard={unsaved.confirmDiscard}
            />
        </div>
    );
}
