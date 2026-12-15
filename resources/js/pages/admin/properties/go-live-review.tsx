import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ConfirmButton } from '@/components/app/confirm-button';
import { DateText } from '@/components/app/date-text';
import InputError from '@/components/app/input-error';
import { PageHeader } from '@/components/app/page-header';
import { StatusBadge } from '@/components/app/status-badge';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { show as propertyShow } from '@/routes/admin/properties';
import { approve, reject } from '@/routes/admin/properties/go-live';

type StepItem = {
    step: string;
    label: string;
    state: string;
    required: boolean;
    skippable: boolean;
    skipped: boolean;
};

type Props = {
    property: App.Data.Property.CurrentPropertyData;
    progress: {
        current: string;
        requiredDone: number;
        requiredTotal: number;
        steps: StepItem[];
    };
    review: {
        submittedAt: string;
        decision: string | null;
        note: string | null;
        decidedAt: string | null;
        openingDate: string | null;
        flags: string[];
    } | null;
    today: string;
};

export default function GoLiveReview({
    property,
    progress,
    review,
    today,
}: Props) {
    const locked = Boolean(usePage().props.adminRequiresTwoFactor);
    const approveForm = useForm({ opening_date: today });
    const rejectForm = useForm<{ note: string; flags: string[] }>({
        note: '',
        flags: [],
    });

    const flaggableSteps = progress.steps.filter((s) => s.step !== 'review');

    function toggleFlag(step: string, checked: boolean) {
        rejectForm.setData(
            'flags',
            checked
                ? Array.from(new Set([...rejectForm.data.flags, step]))
                : rejectForm.data.flags.filter((f) => f !== step),
        );
    }

    return (
        <div className="mx-auto grid w-full max-w-5xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title={`Go-live review · ${property.name}`} />
            <div className="text-sm">
                <Link href={propertyShow(property.code)} className="underline">
                    {property.name} ({property.code})
                </Link>
            </div>
            <PageHeader
                title="Go-live readiness review"
                description={`${progress.requiredDone} of ${progress.requiredTotal} required steps completed.`}
                actions={
                    <StatusBadge tone="warning">Pending approval</StatusBadge>
                }
            />

            {review && (
                <section className="grid gap-1.5 rounded-xl border p-5 text-sm">
                    <h2 className="font-semibold">Submission details</h2>
                    <p>
                        Submitted <DateText value={review.submittedAt} />
                    </p>
                    {review.note && (
                        <p className="text-muted-foreground">
                            Previous note: {review.note}
                        </p>
                    )}
                </section>
            )}

            <section className="grid gap-3 rounded-xl border p-5">
                <h2 className="font-semibold">Onboarding checklist</h2>
                <ul className="divide-y rounded-lg border">
                    {progress.steps.map((s) => (
                        <li
                            key={s.step}
                            className="flex flex-wrap items-center justify-between gap-2 p-3 text-sm"
                        >
                            <div>
                                <span className="font-medium">{s.label}</span>
                                {!s.required && (
                                    <span className="ml-2 text-xs text-muted-foreground">
                                        Optional
                                    </span>
                                )}
                                {s.skipped && (
                                    <span className="ml-2 text-xs text-muted-foreground">
                                        Skipped
                                    </span>
                                )}
                            </div>
                            <StatusBadge
                                tone={
                                    s.state === 'done'
                                        ? 'success'
                                        : s.state === 'in_progress'
                                          ? 'warning'
                                          : 'neutral'
                                }
                            >
                                {s.state.replaceAll('_', ' ')}
                            </StatusBadge>
                        </li>
                    ))}
                </ul>
            </section>

            {!locked && (
                <div className="grid gap-6 lg:grid-cols-2">
                    <section className="grid gap-4 rounded-xl border p-5">
                        <div>
                            <h2 className="font-semibold">Approve go-live</h2>
                            <p className="text-sm text-muted-foreground">
                                Sets the property live and opens its initial
                                business date.
                            </p>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="opening-date">
                                Opening business date
                            </Label>
                            <Input
                                id="opening-date"
                                type="date"
                                value={approveForm.data.opening_date}
                                onChange={(e) =>
                                    approveForm.setData(
                                        'opening_date',
                                        e.target.value,
                                    )
                                }
                                disabled={approveForm.processing}
                            />
                            <InputError
                                message={approveForm.errors.opening_date}
                            />
                        </div>
                        <div>
                            <ConfirmButton
                                disabled={approveForm.processing}
                                title={`Approve ${property.name} to go live?`}
                                description="The property will transition to Live status and staff will gain full operational access."
                                confirmLabel="Approve go-live"
                                onConfirm={() =>
                                    approveForm.submit(approve(property.code))
                                }
                            >
                                Approve go-live
                            </ConfirmButton>
                        </div>
                    </section>

                    <section className="grid gap-4 rounded-xl border p-5">
                        <div>
                            <h2 className="font-semibold">
                                Return for changes
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Rejects the request with a note and optional
                                flagged steps so the owner can fix them.
                            </p>
                        </div>
                        <div className="grid gap-1.5">
                            <Label htmlFor="reject-note">
                                Reason / instructions
                            </Label>
                            <Textarea
                                id="reject-note"
                                rows={3}
                                value={rejectForm.data.note}
                                onChange={(e) =>
                                    rejectForm.setData('note', e.target.value)
                                }
                                disabled={rejectForm.processing}
                                placeholder="Explain what needs to be updated before approval."
                            />
                            <InputError message={rejectForm.errors.note} />
                        </div>
                        <div className="grid gap-2">
                            <p className="text-sm font-medium">
                                Flag steps (optional)
                            </p>
                            <div className="grid grid-cols-2 gap-2">
                                {flaggableSteps.map((s) => (
                                    <label
                                        key={s.step}
                                        className="flex items-center gap-2 text-sm"
                                    >
                                        <Checkbox
                                            checked={rejectForm.data.flags.includes(
                                                s.step,
                                            )}
                                            onCheckedChange={(checked) =>
                                                toggleFlag(
                                                    s.step,
                                                    Boolean(checked),
                                                )
                                            }
                                        />
                                        {s.label}
                                    </label>
                                ))}
                            </div>
                            <InputError message={rejectForm.errors.flags} />
                        </div>
                        <div>
                            <ConfirmButton
                                variant="destructive"
                                disabled={
                                    rejectForm.processing ||
                                    !rejectForm.data.note.trim()
                                }
                                title="Reject go-live request?"
                                description="Returns the property to onboarding so the owner can address your feedback."
                                confirmLabel="Reject request"
                                onConfirm={() =>
                                    rejectForm.submit(reject(property.code))
                                }
                            >
                                Reject request
                            </ConfirmButton>
                        </div>
                    </section>
                </div>
            )}
        </div>
    );
}
