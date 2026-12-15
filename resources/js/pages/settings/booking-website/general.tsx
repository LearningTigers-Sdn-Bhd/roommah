import { Head, Link, router, useForm } from '@inertiajs/react';
import { edit as apiEdit } from '@/actions/App/Http/Controllers/BookingEngine/BookingApiSettingsController';
import {
    edit as contentEdit,
    rate as setOnlineRate,
} from '@/actions/App/Http/Controllers/BookingEngine/BookingContentSettingsController';
import {
    edit as generalEdit,
    paymentMode,
    publication,
    update,
} from '@/actions/App/Http/Controllers/BookingEngine/BookingSiteSettingsController';
import { EnumSelect } from '@/components/app/enum-select';
import { FormSection } from '@/components/app/form-section';
import InputError from '@/components/app/input-error';
import { PageHeader } from '@/components/app/page-header';
import { PropertySettingsNav } from '@/components/app/property-settings-nav';
import { SaveBar } from '@/components/app/save-bar';
import { StatusBadge } from '@/components/app/status-badge';
import { UnsavedChangesDialog } from '@/components/app/unsaved-changes-dialog';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { Textarea } from '@/components/ui/textarea';
import { useSetupAccess } from '@/hooks/use-setup-access';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { cn } from '@/lib/utils';

type SiteTemplate = {
    id: number;
    name: string;
};

type BookingSite = {
    id: number;
    mode: 'microsite' | 'api-only';
    site_template_id: number | null;
    main_color: string | null;
    seo_title: string | null;
    seo_description: string | null;
    published_at: string | null;
    payment_mode: 'test' | 'live';
};

type OnlineRatePlan = {
    id: number;
    name: string;
    bookable_online: boolean;
};

type Props = {
    site: BookingSite | null;
    slug: string | null;
    templates: SiteTemplate[];
    rate_plans: OnlineRatePlan[];
};

const PAYMENT_MODES = [
    { value: 'test', label: 'Test payments (no real money)' },
    { value: 'live', label: 'Live payments' },
];

export default function SettingsBookingWebsiteGeneral({
    site,
    slug,
    templates,
    rate_plans,
}: Props) {
    const { propertyCode, locked, editable } = useSetupAccess(
        'booking-website.manage',
    );
    const { editable: canPublish } = useSetupAccess('booking-website.publish');
    const { editable: canSetPaymentMode } = useSetupAccess(
        'booking-website.payment-mode',
    );
    const { hasPermission: canOpenApi } = useSetupAccess('booking-website.api');

    const form = useForm({
        slug: slug ?? '',
        site_template_id: site?.site_template_id
            ? String(site.site_template_id)
            : templates[0]
              ? String(templates[0].id)
              : '',
        main_color: site?.main_color ?? '',
        seo_title: site?.seo_title ?? '',
        seo_description: site?.seo_description ?? '',
    });
    const unsaved = useUnsavedChanges(form.isDirty);

    const isApiOnly = site?.mode === 'api-only';
    const subTabs = [
        { label: 'General', href: generalEdit.url(propertyCode), active: true },
        {
            label: 'Content',
            href: contentEdit.url(propertyCode),
            active: false,
        },
        ...(isApiOnly && canOpenApi
            ? [
                  {
                      label: 'API access',
                      href: apiEdit.url(propertyCode),
                      active: false,
                  },
              ]
            : []),
    ];

    return (
        <div className="mx-auto grid w-full max-w-5xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Booking website" />
            <PropertySettingsNav />
            <PageHeader
                title="Booking website"
                description="Configure your public booking site slug, theme, publication status, online payment mode and bookable rate plans."
            />
            <div className="flex flex-wrap gap-1.5">
                {subTabs.map((item) => (
                    <Link
                        key={item.href}
                        href={item.href}
                        aria-current={item.active ? 'page' : undefined}
                        className={cn(
                            'rounded-md border px-3 py-1.5 text-sm font-medium transition-colors',
                            item.active
                                ? 'border-primary bg-primary text-primary-foreground'
                                : 'border-border bg-background text-muted-foreground hover:bg-muted hover:text-foreground',
                        )}
                    >
                        {item.label}
                    </Link>
                ))}
            </div>
            {locked && (
                <p role="status" className="text-sm text-muted-foreground">
                    Withdraw the go-live request before changing setup.
                </p>
            )}

            {site && (
                <FormSection title="Publication & payment mode">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="flex items-center justify-between gap-3 rounded-md border p-3">
                            <div className="space-y-0.5">
                                <p className="text-sm font-medium">
                                    Publish booking website
                                </p>
                                <StatusBadge
                                    tone={
                                        site.published_at
                                            ? 'success'
                                            : 'neutral'
                                    }
                                >
                                    {site.published_at
                                        ? 'Published'
                                        : 'Unpublished'}
                                </StatusBadge>
                            </div>
                            <Switch
                                disabled={!canPublish}
                                checked={site.published_at !== null}
                                aria-label="Publish booking website"
                                onCheckedChange={(v) =>
                                    router.put(
                                        publication.url(propertyCode),
                                        { published: v },
                                        { preserveScroll: true },
                                    )
                                }
                            />
                        </div>
                        <Field>
                            <FieldLabel htmlFor="bw-paymode">
                                Online payment mode
                            </FieldLabel>
                            <EnumSelect
                                id="bw-paymode"
                                disabled={!canSetPaymentMode}
                                value={site.payment_mode}
                                options={PAYMENT_MODES}
                                onValueChange={(v) =>
                                    router.put(
                                        paymentMode.url(propertyCode),
                                        { payment_mode: v },
                                        { preserveScroll: true },
                                    )
                                }
                            />
                        </Field>
                    </div>
                </FormSection>
            )}

            <form
                noValidate
                className="grid gap-6"
                onSubmit={(event) => {
                    event.preventDefault();
                    if (!editable || form.processing) return;
                    form.transform((data) => ({
                        slug: data.slug.trim(),
                        ...(data.site_template_id
                            ? {
                                  site_template_id: Number(
                                      data.site_template_id,
                                  ),
                              }
                            : {}),
                        main_color: data.main_color.trim() || null,
                        seo_title: data.seo_title.trim() || null,
                        seo_description: data.seo_description.trim() || null,
                    }));
                    form.submit(update(propertyCode), { preserveScroll: true });
                }}
            >
                <FormSection title="Address, branding & SEO">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field>
                            <FieldLabel htmlFor="bw-slug">Site slug</FieldLabel>
                            <Input
                                id="bw-slug"
                                disabled={!editable}
                                value={form.data.slug}
                                onChange={(e) =>
                                    form.setData(
                                        'slug',
                                        e.target.value.toLowerCase(),
                                    )
                                }
                                required
                            />
                            <InputError message={form.errors.slug} />
                        </Field>
                        {templates.length > 0 && (
                            <Field>
                                <FieldLabel htmlFor="bw-template">
                                    Template
                                </FieldLabel>
                                <EnumSelect
                                    id="bw-template"
                                    disabled={!editable}
                                    value={form.data.site_template_id}
                                    options={templates.map((t) => ({
                                        value: String(t.id),
                                        label: t.name,
                                    }))}
                                    onValueChange={(v) =>
                                        form.setData('site_template_id', v)
                                    }
                                />
                                <InputError
                                    message={form.errors.site_template_id}
                                />
                            </Field>
                        )}
                        <Field>
                            <FieldLabel htmlFor="bw-color">
                                Primary color (#RRGGBB)
                            </FieldLabel>
                            <Input
                                id="bw-color"
                                disabled={!editable}
                                value={form.data.main_color}
                                onChange={(e) =>
                                    form.setData('main_color', e.target.value)
                                }
                            />
                            <InputError message={form.errors.main_color} />
                        </Field>
                        <Field>
                            <FieldLabel htmlFor="bw-seo-title">
                                SEO title
                            </FieldLabel>
                            <Input
                                id="bw-seo-title"
                                disabled={!editable}
                                value={form.data.seo_title}
                                onChange={(e) =>
                                    form.setData('seo_title', e.target.value)
                                }
                            />
                            <InputError message={form.errors.seo_title} />
                        </Field>
                        <Field className="sm:col-span-2">
                            <FieldLabel htmlFor="bw-seo-desc">
                                SEO description
                            </FieldLabel>
                            <Textarea
                                id="bw-seo-desc"
                                rows={2}
                                disabled={!editable}
                                value={form.data.seo_description}
                                onChange={(e) =>
                                    form.setData(
                                        'seo_description',
                                        e.target.value,
                                    )
                                }
                            />
                            <InputError message={form.errors.seo_description} />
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

            {rate_plans.length > 0 && (
                <FormSection title="Online bookable rate plans">
                    <div className="divide-y rounded-md border">
                        {rate_plans.map((plan) => (
                            <div
                                key={plan.id}
                                className="flex items-center justify-between gap-3 p-3 text-sm"
                            >
                                <span className="font-medium">{plan.name}</span>
                                <Switch
                                    disabled={!editable}
                                    checked={plan.bookable_online}
                                    aria-label={`Sell ${plan.name} online`}
                                    onCheckedChange={(v) =>
                                        router.put(
                                            setOnlineRate.url({
                                                property: propertyCode,
                                                ratePlan: plan.id,
                                            }),
                                            { bookable: v },
                                            { preserveScroll: true },
                                        )
                                    }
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
