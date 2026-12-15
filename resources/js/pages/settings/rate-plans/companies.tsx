import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { update } from '@/actions/App/Http/Controllers/Rates/RatePlanCompanyController';
import { index } from '@/actions/App/Http/Controllers/Rates/RatePlanController';
import { EnumSelect } from '@/components/app/enum-select';
import InputError from '@/components/app/input-error';
import { PageHeader } from '@/components/app/page-header';
import { SaveBar } from '@/components/app/save-bar';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Field, FieldLabel } from '@/components/ui/field';
import { Label } from '@/components/ui/label';
import { RatePlanTabs } from '@/features/rates/rate-plan-tabs';
import type { EnumChoice } from '@/features/rates/rate-plan-types';
import { usePermissions } from '@/hooks/use-permissions';

type Props = {
    ratePlan: { id: number; name: string; derived: boolean };
    access: string;
    atDesk: boolean;
    inPortal: boolean;
    market: string;
    accesses: EnumChoice[];
    markets: EnumChoice[];
    companies: {
        id: number;
        name: string;
        at_desk: boolean;
        in_portal: boolean;
    }[];
    available: { id: number; name: string }[];
};

export default function RatePlanCompanies({
    ratePlan,
    access,
    atDesk,
    inPortal,
    market,
    accesses,
    markets,
    companies,
    available,
}: Props) {
    const { currentProperty, supportAccess } = usePage().props;
    const { can } = usePermissions();

    const form = useForm({
        company_access: access,
        company_at_desk: atDesk,
        company_in_portal: inPortal,
        company_market: market,
        company_ids: companies.map((c) => c.id),
    });

    if (!currentProperty || !can('settings.manage')) return null;

    const property = currentProperty.code;
    const editable =
        !supportAccess && currentProperty.status !== 'pending_approval';

    return (
        <div className="mx-auto grid w-full max-w-5xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title={`Companies · ${ratePlan.name}`} />
            <PageHeader
                title={ratePlan.name}
                description="Control which companies can book this rate plan at the desk and in the company portal."
                actions={
                    <Button asChild size="sm" variant="outline">
                        <Link href={index(property)}>
                            <ArrowLeft />
                            All rate plans
                        </Link>
                    </Button>
                }
            />
            <RatePlanTabs property={property} ratePlanId={ratePlan.id} />

            <form
                className="grid min-w-0 gap-6"
                onSubmit={(e) => {
                    e.preventDefault();
                    if (!editable || form.processing) return;
                    form.submit(update({ property, ratePlan: ratePlan.id }), {
                        preserveScroll: true,
                    });
                }}
            >
                <Card className="min-w-0 gap-4 p-4 text-sm">
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field>
                            <FieldLabel htmlFor="company_access">
                                Who can book this rate
                            </FieldLabel>
                            <EnumSelect
                                id="company_access"
                                value={form.data.company_access}
                                options={accesses}
                                onValueChange={(v) =>
                                    form.setData('company_access', v)
                                }
                            />
                            <InputError
                                role="alert"
                                message={form.errors.company_access}
                            />
                        </Field>
                        <Field>
                            <FieldLabel htmlFor="company_market">
                                Market scope
                            </FieldLabel>
                            <EnumSelect
                                id="company_market"
                                value={form.data.company_market}
                                options={markets}
                                onValueChange={(v) =>
                                    form.setData('company_market', v)
                                }
                            />
                        </Field>
                    </div>

                    <div className="flex flex-wrap gap-6">
                        <Label
                            htmlFor="company_at_desk"
                            className="flex items-center gap-2 font-normal"
                        >
                            <Checkbox
                                id="company_at_desk"
                                checked={form.data.company_at_desk}
                                onCheckedChange={(on) =>
                                    form.setData('company_at_desk', on === true)
                                }
                            />
                            Available at front desk
                        </Label>
                        <Label
                            htmlFor="company_in_portal"
                            className="flex items-center gap-2 font-normal"
                        >
                            <Checkbox
                                id="company_in_portal"
                                checked={form.data.company_in_portal}
                                onCheckedChange={(on) =>
                                    form.setData(
                                        'company_in_portal',
                                        on === true,
                                    )
                                }
                            />
                            Available in company portal
                        </Label>
                    </div>

                    {form.data.company_access === 'selected' && (
                        <div className="space-y-2 border-t pt-3">
                            <span className="font-medium">
                                Allowed companies
                            </span>
                            <div className="grid max-h-60 gap-2 overflow-y-auto rounded-lg border p-3">
                                {available.map((company) => {
                                    const checked =
                                        form.data.company_ids.includes(
                                            company.id,
                                        );
                                    return (
                                        <Label
                                            key={company.id}
                                            htmlFor={`comp-${company.id}`}
                                            className="flex items-center gap-2 font-normal"
                                        >
                                            <Checkbox
                                                id={`comp-${company.id}`}
                                                checked={checked}
                                                onCheckedChange={(on) =>
                                                    form.setData(
                                                        'company_ids',
                                                        on === true
                                                            ? [
                                                                  ...form.data
                                                                      .company_ids,
                                                                  company.id,
                                                              ]
                                                            : form.data.company_ids.filter(
                                                                  (id) =>
                                                                      id !==
                                                                      company.id,
                                                              ),
                                                    )
                                                }
                                            />
                                            {company.name}
                                        </Label>
                                    );
                                })}
                            </div>
                        </div>
                    )}
                </Card>

                {editable && (
                    <SaveBar
                        processing={form.processing}
                        disabled={!form.isDirty}
                        label="Save company access"
                        onCancel={() => form.reset()}
                    />
                )}
            </form>
        </div>
    );
}
