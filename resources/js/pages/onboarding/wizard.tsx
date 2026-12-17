import { OtaAccounts, type OtaData } from '@/features/admin/ota-accounts';
import { Head, Link } from '@inertiajs/react';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Progress } from '@/components/ui/progress';
import {
    OnboardingStepPanel,
    type WizardReview,
    type WizardStep,
} from '@/features/onboarding/onboarding-step-panel';
import { show } from '@/routes/property/onboarding';

type Props = {
    property: App.Data.Property.CurrentPropertyData;
    selectedStep: string;
    ota: OtaData | null;
    readOnly: boolean;
    requireApproval: boolean;
    review: WizardReview | null;
    progress: {
        current: string;
        requiredDone: number;
        requiredTotal: number;
        steps: WizardStep[];
    };
};

export default function OnboardingWizard({
    property,
    selectedStep,
    ota,
    readOnly,
    requireApproval,
    review,
    progress,
}: Props) {
    const active =
        progress.steps.find((s) => s.step === selectedStep) ??
        progress.steps[0];
    const percent =
        progress.requiredTotal > 0
            ? Math.round((progress.requiredDone / progress.requiredTotal) * 100)
            : 0;
    const flagged = new Set(review?.flags ?? []);
    const readyForGoLive = progress.requiredDone === progress.requiredTotal;

    return (
        <div className="mx-auto grid w-full max-w-6xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title={`Setup · ${property.name}`} />
            <PageHeader
                title={`Set up ${property.name}`}
                description={`${progress.requiredDone} of ${progress.requiredTotal} required steps completed.`}
                actions={
                    <StatusBadge
                        tone={
                            readOnly
                                ? 'warning'
                                : readyForGoLive
                                  ? 'success'
                                  : 'neutral'
                        }
                    >
                        {readOnly
                            ? 'Submitted for review'
                            : `${percent}% complete`}
                    </StatusBadge>
                }
            />

            <Progress value={percent} aria-label="Onboarding progress" />

            {review?.decision === 'rejected' && (
                <section
                    role="status"
                    className="grid gap-1 rounded-xl border border-destructive/40 bg-destructive/10 p-4 text-sm text-destructive"
                >
                    <p className="font-semibold">
                        Go-live request returned for changes
                    </p>
                    {review.note && <p>{review.note}</p>}
                </section>
            )}

            <div className="grid gap-6 lg:grid-cols-[17rem_1fr]">
                <nav
                    aria-label="Onboarding steps"
                    className="grid content-start gap-1 rounded-xl border p-2"
                >
                    {progress.steps.map((s) => {
                        const isCurrent = s.step === active.step;
                        return (
                            <Link
                                key={s.step}
                                href={show({
                                    property: property.code,
                                    step: s.step,
                                })}
                                className={`flex items-center justify-between gap-2 rounded-lg px-3 py-2 text-sm transition-colors ${
                                    isCurrent
                                        ? 'bg-primary font-medium text-primary-foreground'
                                        : 'hover:bg-muted'
                                }`}
                            >
                                <span className="truncate">{s.label}</span>
                                <span className="flex shrink-0 items-center gap-1">
                                    {flagged.has(s.step) && (
                                        <StatusBadge tone="danger">
                                            Fix
                                        </StatusBadge>
                                    )}
                                    <span className="text-xs opacity-75">
                                        {s.state === 'done'
                                            ? '✓'
                                            : s.state === 'locked'
                                              ? '🔒'
                                              : '•'}
                                    </span>
                                </span>
                            </Link>
                        );
                    })}
                </nav>

                <div className="grid min-w-0 content-start gap-6">
                    {ota && (
                        <OtaAccounts
                            key={property.code}
                            code={property.code}
                            ota={ota}
                            readOnly={readOnly}
                        />
                    )}
                    {active && (
                        <OnboardingStepPanel
                            property={property}
                            step={active}
                            readOnly={readOnly}
                            requireApproval={requireApproval}
                            review={review}
                            readyForGoLive={readyForGoLive}
                        />
                    )}
                </div>
            </div>
        </div>
    );
}
