import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { ConfirmButton } from '@/components/app/confirm-button';
import { DateText } from '@/components/app/date-text';
import InputError from '@/components/app/input-error';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { index as chargeItemsIndex } from '@/routes/catalogues/charge-items';
import { index as discountsIndex } from '@/routes/catalogues/discounts';
import { index as paymentMethodsIndex } from '@/routes/catalogues/payment-methods';
import { index as companiesIndex } from '@/routes/finance/city-ledger/companies';
import { index as roomRevenueIndex } from '@/routes/catalogues/room-revenue';
import { index as taxesIndex } from '@/routes/catalogues/taxes';
import { skip, unskip } from '@/routes/property/onboarding';
import {
    submit as submitGoLive,
    withdraw as withdrawGoLive,
} from '@/routes/property/onboarding/go-live';
import { store as storeRoomType } from '@/routes/property/onboarding/room-types';
import {
    general as settingsGeneral,
    profile as settingsProfile,
} from '@/routes/property/settings';
import {
    general as regCardGeneral,
    terms as regCardTerms,
} from '@/routes/property/settings/registration-card';
import { index as staffIndex } from '@/routes/property/settings/staff';
import { bulk as ratesBulk } from '@/routes/rates/calendar';
import { index as roomTypesIndex } from '@/routes/rooms/room-types';
import { index as roomsIndex } from '@/routes/rooms/rooms';
import { index as ratePlansIndex } from '@/routes/settings/rate-plans';

export type WizardStep = {
    step: string;
    label: string;
    state: string;
    required: boolean;
    skippable: boolean;
    skipped: boolean;
    blockedBy: string | null;
    settingsRoutes: string[];
};

export type WizardReview = {
    submittedAt: string;
    decision: string | null;
    note: string | null;
    decidedAt: string | null;
    openingDate: string | null;
    flags: string[];
};

function stepLinks(propertyCode: string, step: string) {
    switch (step) {
        case 'basics':
            return [
                {
                    label: 'Property profile',
                    href: settingsProfile(propertyCode),
                },
                {
                    label: 'General settings',
                    href: settingsGeneral(propertyCode),
                },
            ];
        case 'check-in-essentials':
            return [
                {
                    label: 'Check-in & out times',
                    href: settingsGeneral(propertyCode),
                },
                {
                    label: 'Registration card',
                    href: regCardGeneral(propertyCode),
                },
                {
                    label: 'Registration terms',
                    href: regCardTerms(propertyCode),
                },
            ];
        case 'team':
            return [
                {
                    label: 'Staff & invitations',
                    href: staffIndex(propertyCode),
                },
            ];
        case 'room-types':
            return [
                { label: 'Room types', href: roomTypesIndex(propertyCode) },
            ];
        case 'rooms':
            return [{ label: 'Rooms & beds', href: roomsIndex(propertyCode) }];
        case 'taxes':
            return [
                { label: 'Taxes catalogue', href: taxesIndex(propertyCode) },
                { label: 'Room revenue', href: roomRevenueIndex(propertyCode) },
            ];
        case 'payment-methods':
            return [
                {
                    label: 'Payment methods',
                    href: paymentMethodsIndex(propertyCode),
                },
            ];
        case 'companies':
            return [{ label: 'Companies', href: companiesIndex(propertyCode) }];
        case 'basic-rate':
            return [
                { label: 'Rate plans', href: ratePlansIndex(propertyCode) },
                { label: 'Bulk rate editor', href: ratesBulk(propertyCode) },
            ];
        case 'charge-items':
            return [
                { label: 'Charge items', href: chargeItemsIndex(propertyCode) },
            ];
        case 'discounts':
            return [{ label: 'Discounts', href: discountsIndex(propertyCode) }];
        default:
            return [];
    }
}

export function OnboardingStepPanel({
    property,
    step,
    readOnly: submitted,
    requireApproval,
    review,
    readyForGoLive,
}: {
    property: App.Data.Property.CurrentPropertyData;
    step: WizardStep;
    readOnly: boolean;
    requireApproval: boolean;
    review: WizardReview | null;
    readyForGoLive: boolean;
}) {
    const supportAccess = Boolean(usePage().props.supportAccess);
    const readOnly = submitted || supportAccess;
    const [busy, setBusy] = useState(false);
    const roomTypeForm = useRefusableForm({
        name: '',
        print_label: '',
        base_occupancy: 2,
        sell_unit: 'room',
        max_adults: 2,
        max_children: 0,
    });

    function toggleSkip(shouldSkip: boolean) {
        setBusy(true);
        router.visit(
            shouldSkip
                ? skip.url({ property: property.code, step: step.step })
                : unskip.url({ property: property.code, step: step.step }),
            {
                method: shouldSkip ? 'post' : 'delete',
                preserveScroll: true,
                onFinish: () => setBusy(false),
            },
        );
    }

    if (step.step === 'review') {
        return (
            <section className="grid gap-5 rounded-xl border p-6">
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 className="text-lg font-semibold">
                            Review & go live
                        </h2>
                        <p className="text-sm text-muted-foreground">
                            {requireApproval
                                ? 'Submit your completed setup for administrator approval.'
                                : 'Complete all required steps to make your property live immediately.'}
                        </p>
                    </div>
                    <StatusBadge
                        tone={
                            property.status === 'pending_approval'
                                ? 'warning'
                                : readyForGoLive
                                  ? 'success'
                                  : 'neutral'
                        }
                    >
                        {property.status === 'pending_approval'
                            ? 'Pending approval'
                            : readyForGoLive
                              ? 'Ready'
                              : 'Incomplete'}
                    </StatusBadge>
                </div>

                {review && (
                    <div className="grid gap-1.5 rounded-lg border bg-muted/30 p-4 text-sm">
                        <p>
                            Last submitted{' '}
                            <DateText value={review.submittedAt} />
                            {review.decision ? ` · ${review.decision}` : ''}
                        </p>
                        {review.note && (
                            <p className="text-destructive">
                                Reviewer note: {review.note}
                            </p>
                        )}
                    </div>
                )}

                <div className="flex flex-wrap gap-3">
                    {supportAccess ? null : property.status ===
                      'pending_approval' ? (
                        <ConfirmButton
                            variant="outline"
                            disabled={busy}
                            title="Withdraw go-live submission?"
                            description="Returns your property to onboarding so you can make further edits before resubmitting."
                            confirmLabel="Withdraw"
                            onConfirm={() => {
                                setBusy(true);
                                router.delete(
                                    withdrawGoLive.url(property.code),
                                    { onFinish: () => setBusy(false) },
                                );
                            }}
                        >
                            Withdraw submission
                        </ConfirmButton>
                    ) : (
                        <ConfirmButton
                            disabled={busy || !readyForGoLive}
                            title={
                                requireApproval
                                    ? 'Submit for go-live approval?'
                                    : 'Make property live now?'
                            }
                            description={
                                requireApproval
                                    ? 'Locks onboarding setup while an administrator reviews your property.'
                                    : 'Activates daily PMS operations and opens your first business date.'
                            }
                            confirmLabel={
                                requireApproval
                                    ? 'Submit for approval'
                                    : 'Go live now'
                            }
                            onConfirm={() => {
                                setBusy(true);
                                router.post(
                                    submitGoLive.url(property.code),
                                    {},
                                    { onFinish: () => setBusy(false) },
                                );
                            }}
                        >
                            {requireApproval
                                ? 'Submit for go-live approval'
                                : 'Go live now'}
                        </ConfirmButton>
                    )}
                </div>
            </section>
        );
    }

    const links = stepLinks(property.code, step.step);

    return (
        <section className="grid gap-5 rounded-xl border p-6">
            <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 className="text-lg font-semibold">{step.label}</h2>
                    <p className="text-sm text-muted-foreground">
                        {step.required ? 'Required step' : 'Optional step'}
                        {step.blockedBy
                            ? ` · Complete "${step.blockedBy.replaceAll('-', ' ')}" first`
                            : ''}
                    </p>
                </div>
                <StatusBadge
                    tone={
                        step.state === 'done'
                            ? 'success'
                            : step.state === 'in_progress'
                              ? 'warning'
                              : 'neutral'
                    }
                >
                    {step.skipped ? 'Skipped' : step.state.replaceAll('_', ' ')}
                </StatusBadge>
            </div>

            {step.state === 'locked' ? (
                <p className="rounded-lg border bg-muted/30 p-4 text-sm text-muted-foreground">
                    This step unlocks automatically once its prerequisite step
                    is completed.
                </p>
            ) : (
                <>
                    {!readOnly && links.length > 0 && (
                        <div className="flex flex-wrap gap-2">
                            {links.map((item) => (
                                <Button
                                    key={item.label}
                                    asChild
                                    variant="secondary"
                                >
                                    <Link href={item.href}>
                                        Open {item.label}
                                    </Link>
                                </Button>
                            ))}
                        </div>
                    )}

                    {step.step === 'room-types' && !readOnly && (
                        <form
                            className="grid gap-3 rounded-lg border p-4 sm:grid-cols-2"
                            onSubmit={(e) => {
                                e.preventDefault();
                                roomTypeForm.send(
                                    storeRoomType(property.code),
                                    () => roomTypeForm.reset(),
                                );
                            }}
                        >
                            <p className="text-sm font-medium sm:col-span-2">
                                Quick-add a private room type for two adults
                            </p>
                            <div className="grid gap-1">
                                <Label htmlFor="onb-rt-name">Name</Label>
                                <Input
                                    id="onb-rt-name"
                                    value={roomTypeForm.data.name}
                                    onChange={(e) =>
                                        roomTypeForm.setData(
                                            'name',
                                            e.target.value,
                                        )
                                    }
                                    required
                                />
                                <InputError
                                    message={roomTypeForm.errors.name}
                                />
                            </div>
                            <div className="grid gap-1">
                                <Label htmlFor="onb-rt-label">
                                    Print label (optional)
                                </Label>
                                <Input
                                    id="onb-rt-label"
                                    value={roomTypeForm.data.print_label}
                                    onChange={(e) =>
                                        roomTypeForm.setData(
                                            'print_label',
                                            e.target.value.toUpperCase(),
                                        )
                                    }
                                    maxLength={12}
                                />
                                <InputError
                                    message={roomTypeForm.errors.print_label}
                                />
                            </div>
                            <InputError
                                role="alert"
                                className="sm:col-span-2"
                                message={roomTypeForm.refusal}
                            />
                            <div className="sm:col-span-2">
                                <Button
                                    type="submit"
                                    size="sm"
                                    disabled={roomTypeForm.processing}
                                >
                                    {roomTypeForm.processing
                                        ? 'Adding…'
                                        : 'Add room type'}
                                </Button>
                            </div>
                        </form>
                    )}

                    {step.skippable && !readOnly && (
                        <div className="border-t pt-4">
                            {step.skipped ? (
                                <Button
                                    variant="outline"
                                    size="sm"
                                    disabled={busy}
                                    onClick={() => toggleSkip(false)}
                                >
                                    Restore step
                                </Button>
                            ) : (
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    disabled={busy}
                                    onClick={() => toggleSkip(true)}
                                >
                                    Skip for now
                                </Button>
                            )}
                        </div>
                    )}
                </>
            )}
        </section>
    );
}
