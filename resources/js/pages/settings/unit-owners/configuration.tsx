import { Head, Link, router, useForm } from '@inertiajs/react';
import { useState } from 'react';
import {
    commission as saveCommission,
    show as configRoute,
    update,
} from '@/actions/App/Http/Controllers/Owners/OwnerSettingsController';
import { index as ownersRoute } from '@/actions/App/Http/Controllers/Owners/UnitOwnerController';
import { EnumSelect } from '@/components/app/enum-select';
import { FormSection } from '@/components/app/form-section';
import InputError from '@/components/app/input-error';
import { PageHeader } from '@/components/app/page-header';
import { PropertySettingsNav } from '@/components/app/property-settings-nav';
import { SaveBar } from '@/components/app/save-bar';
import { UnsavedChangesDialog } from '@/components/app/unsaved-changes-dialog';
import { Button } from '@/components/ui/button';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { useSetupAccess } from '@/hooks/use-setup-access';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';

type Option = { value: string; label: string };
type OtaSource = { id: number; name: string; commissionPercent: string | null };

type Props = {
    showAmounts: boolean;
    revenueBase: string;
    revenueBases: Option[];
    defaultShare: string | null;
    otaSources: OtaSource[];
};

export default function SettingsUnitOwnersConfiguration({
    showAmounts,
    revenueBase,
    revenueBases,
    defaultShare,
    otaSources,
}: Props) {
    const { propertyCode, locked, editable } =
        useSetupAccess('settings.manage');
    const form = useForm({
        show_amounts: showAmounts,
        revenue_base: revenueBase,
        default_share_percent: defaultShare ?? '',
    });
    const [otaValues, setOtaValues] = useState<Record<number, string>>(() =>
        Object.fromEntries(
            otaSources.map((s) => [s.id, s.commissionPercent ?? '']),
        ),
    );
    const [otaErrors, setOtaErrors] = useState<
        Record<number, string | undefined>
    >({});
    const unsaved = useUnsavedChanges(form.isDirty);

    return (
        <div className="mx-auto grid w-full max-w-5xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Unit owner configuration" />
            <PropertySettingsNav />
            <PageHeader
                title="Unit owner configuration"
                description="Control statement visibility, revenue share base, default share and OTA commission rates."
            />
            <div className="flex flex-wrap gap-1.5">
                <Link
                    href={ownersRoute.url(propertyCode)}
                    className="rounded-md border border-border bg-background px-3 py-1.5 text-sm font-medium text-muted-foreground hover:bg-muted hover:text-foreground"
                >
                    Owners
                </Link>
                <Link
                    href={configRoute.url(propertyCode)}
                    aria-current="page"
                    className="rounded-md border border-primary bg-primary px-3 py-1.5 text-sm font-medium text-primary-foreground"
                >
                    Configuration
                </Link>
            </div>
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
                    form.submit(update(propertyCode), { preserveScroll: true });
                }}
            >
                <FormSection title="Revenue share & portal display">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field>
                            <FieldLabel htmlFor="uo-base">
                                Revenue base
                            </FieldLabel>
                            <EnumSelect
                                id="uo-base"
                                disabled={!editable}
                                value={form.data.revenue_base}
                                options={revenueBases}
                                onValueChange={(v) =>
                                    form.setData('revenue_base', v)
                                }
                            />
                            <InputError message={form.errors.revenue_base} />
                        </Field>
                        <Field>
                            <FieldLabel htmlFor="uo-share">
                                Default owner share (%)
                            </FieldLabel>
                            <Input
                                id="uo-share"
                                type="text"
                                inputMode="decimal"
                                disabled={!editable}
                                value={form.data.default_share_percent}
                                onChange={(e) =>
                                    form.setData(
                                        'default_share_percent',
                                        e.target.value,
                                    )
                                }
                            />
                            <InputError
                                message={form.errors.default_share_percent}
                            />
                        </Field>
                        <div className="flex items-center justify-between gap-2 sm:col-span-2">
                            <FieldLabel htmlFor="uo-amounts">
                                Show booking amounts in owner portal
                            </FieldLabel>
                            <Switch
                                id="uo-amounts"
                                disabled={!editable}
                                checked={form.data.show_amounts}
                                onCheckedChange={(v) =>
                                    form.setData('show_amounts', v)
                                }
                            />
                        </div>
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

            {otaSources.length > 0 && (
                <FormSection title="OTA commission rates">
                    <div className="divide-y rounded-md border">
                        {otaSources.map((source) => (
                            <div
                                key={source.id}
                                className="flex flex-wrap items-center justify-between gap-3 p-3 text-sm"
                            >
                                <span className="font-medium">
                                    {source.name}
                                </span>
                                <div className="flex items-center gap-2">
                                    <Input
                                        className="w-28"
                                        aria-label={`Commission for ${source.name}`}
                                        type="text"
                                        inputMode="decimal"
                                        disabled={!editable}
                                        value={otaValues[source.id] ?? ''}
                                        onChange={(e) =>
                                            setOtaValues((prev) => ({
                                                ...prev,
                                                [source.id]: e.target.value,
                                            }))
                                        }
                                    />
                                    <span className="text-muted-foreground">
                                        %
                                    </span>
                                    {editable && (
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={() =>
                                                router.put(
                                                    saveCommission.url({
                                                        property: propertyCode,
                                                        bookingSource:
                                                            source.id,
                                                    }),
                                                    {
                                                        ota_commission_percent:
                                                            otaValues[
                                                                source.id
                                                            ] ?? '0',
                                                    },
                                                    {
                                                        preserveScroll: true,
                                                        onSuccess: () =>
                                                            setOtaErrors({}),
                                                        onError: (errors) =>
                                                            setOtaErrors({
                                                                [source.id]:
                                                                    errors.ota_commission_percent,
                                                            }),
                                                    },
                                                )
                                            }
                                        >
                                            Save
                                        </Button>
                                    )}
                                </div>
                                <InputError
                                    className="basis-full text-right"
                                    message={otaErrors[source.id]}
                                />
                            </div>
                        ))}
                    </div>
                </FormSection>
            )}

            <UnsavedChangesDialog
                open={unsaved.dialogOpen}
                onOpenChange={unsaved.setDialogOpen}
                onDiscard={unsaved.confirmDiscard}
            />
        </div>
    );
}
