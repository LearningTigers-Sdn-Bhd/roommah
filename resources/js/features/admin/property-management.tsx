import { Link } from '@inertiajs/react';
import { index as partnersIndex } from '@/routes/admin/partners';
import {
    Headphones,
    Clock3,
    ShieldCheck,
    Handshake,
    PauseCircle,
    PlayCircle,
    Rocket,
} from 'lucide-react';
import { useEffect, useState, type ReactNode } from 'react';
import {
    Dialog,
    DialogHeader,
    DialogFooter,
    DialogContent,
    DialogTitle,
    DialogDescription,
} from '@/components/ui/dialog';
import { ChoiceSelect } from '@/components/app/choice-select';
import { useInitials } from '@/hooks/use-initials';
import { Input } from '@/components/ui/input';
import { Button } from '@/components/ui/button';
import InputError from '@/components/app/input-error';
import { DateText } from '@/components/app/date-text';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { start, options as supportOptions } from '@/routes/support/access';
import {
    options as partnerOptions,
    update,
} from '@/routes/admin/properties/partner';
import { suspend, reactivate, goLive } from '@/routes/admin/properties';
import { edit as security } from '@/routes/security';

export const actions = {
    support: { title: 'View as staff', icon: Headphones },
    partner: { title: 'Assign partner', icon: Handshake },
    suspend: { title: 'Suspend property', icon: PauseCircle },
    reactivate: { title: 'Reactivate property', icon: PlayCircle },
    live: { title: 'Make property live', icon: Rocket },
};
export type ManagementAction = keyof typeof actions;
type Site = {
    name: string;
    code: string;
    partnerId?: number | null;
    suspendedAt?: string | null;
    wentLiveAt?: string | null;
};
type Choice = { id: number; name: string };
type Close = { close: () => void };

function Options<T>({
    url,
    children,
}: {
    url: string;
    children: (options: T) => ReactNode;
}) {
    const [result, setResult] = useState<T>();
    const [failed, setFailed] = useState(false);
    const [attempt, retry] = useState(0);
    useEffect(() => {
        const controller = new AbortController();
        fetch(url, {
            headers: { Accept: 'application/json' },
            signal: controller.signal,
            cache: 'no-store',
        })
            .then((response) => {
                if (!response.ok) throw Error();
                return response.json();
            })
            .then((data) => {
                if (!controller.signal.aborted) setResult(data);
            })
            .catch(() => {
                if (!controller.signal.aborted) setFailed(true);
            });
        return () => controller.abort();
    }, [url, attempt]);
    if (failed)
        return (
            <div
                role="alert"
                className="flex items-center justify-between gap-3 text-sm"
            >
                Couldn’t load options.
                <Button
                    variant="outline"
                    onClick={() => {
                        setFailed(false);
                        retry(attempt + 1);
                    }}
                >
                    Try again
                </Button>
            </div>
        );
    return result ? (
        children(result)
    ) : (
        <p className="text-sm text-muted-foreground" role="status">
            Loading options…
        </p>
    );
}

type SupportOptions = {
    staff: (Choice & { role: string | null; isOwner: boolean })[];
    reasons: string[];
    allowed: boolean;
    minutes: number;
};
const reasonLabels: Record<string, string> = {
    onboarding: 'Onboarding help',
    support: 'Support',
    setup_check: 'Setup check',
};

function SupportForm({
    code,
    staff,
    reasons,
    allowed,
    minutes,
    close,
}: SupportOptions & { code: string } & Close) {
    const initials = useInitials();
    const owner = staff.find((person) => person.isOwner);
    const form = useRefusableForm({
        staff_id: owner ? String(owner.id) : '',
        reason: reasons.includes('support') ? 'support' : '',
        note: '',
    });
    const selected = staff.find(
        (member) => String(member.id) === form.data.staff_id,
    );
    if (!allowed)
        return (
            <>
                <p className="text-sm">
                    Support requires the owner’s permission and an unsuspended
                    property. Check your two-factor authentication settings if
                    required.
                </p>
                <DialogFooter>
                    <Button variant="outline" onClick={close}>
                        Close
                    </Button>
                    <Button asChild>
                        <Link href={security()}>Security settings</Link>
                    </Button>
                </DialogFooter>
            </>
        );
    if (!staff.length)
        return (
            <>
                <p className="text-sm">
                    There are no eligible staff accounts to view.
                </p>
                <DialogFooter>
                    <Button onClick={close}>Close</Button>
                </DialogFooter>
            </>
        );
    return (
        <form
            className="grid gap-4"
            onSubmit={(event) => {
                event.preventDefault();
                form.send(start(code), close);
            }}
        >
            <div className="flex items-center justify-between gap-2 rounded-lg bg-muted/60 px-3 py-2 text-sm">
                <span className="inline-flex items-center gap-2 font-medium">
                    <ShieldCheck className="size-4 text-primary" />
                    Read-only session
                </span>
                <span className="inline-flex items-center gap-1.5 text-muted-foreground">
                    <Clock3 className="size-4" />
                    {minutes} min
                </span>
            </div>
            <ChoiceSelect
                label="Staff member"
                placeholder="Choose a staff member"
                value={form.data.staff_id}
                onChange={(value) => form.setData('staff_id', value)}
                options={staff.map((person) => ({
                    value: String(person.id),
                    label: person.name,
                    detail: person.role ?? 'Unassigned',
                    prefix: (
                        <span
                            aria-hidden
                            className="grid size-8 shrink-0 place-items-center rounded-full bg-primary/10 text-xs font-semibold text-primary"
                        >
                            {initials(person.name)}
                        </span>
                    ),
                }))}
            />
            <fieldset className="grid min-w-0 gap-2">
                <legend className="mb-2 text-sm font-medium">
                    Reason for access
                </legend>
                <div className="flex gap-1 rounded-xl bg-muted p-1">
                    {reasons.map((reason) => (
                        <label
                            key={reason}
                            className="relative flex flex-1 cursor-pointer items-center justify-center rounded-lg px-1 py-2 text-center text-xs font-medium text-muted-foreground transition-colors hover:text-foreground has-checked:bg-background has-checked:text-primary has-checked:shadow-sm has-focus-visible:ring-2 has-focus-visible:ring-ring sm:text-sm"
                        >
                            <input
                                required
                                type="radio"
                                name="reason"
                                className="sr-only"
                                checked={form.data.reason === reason}
                                value={reason}
                                onChange={() => form.setData('reason', reason)}
                            />
                            {reasonLabels[reason] ?? reason}
                        </label>
                    ))}
                </div>
            </fieldset>
            <label className="grid gap-1.5 text-sm">
                <span className="font-medium">
                    Audit note{' '}
                    <span className="font-normal text-muted-foreground">
                        (optional)
                    </span>
                </span>
                <Input
                    maxLength={200}
                    value={form.data.note}
                    onChange={(e) => form.setData('note', e.target.value)}
                    placeholder="e.g. Ticket #412 · Room setup"
                />
                <span className="text-xs text-muted-foreground">
                    Leave out guest details, passwords and payment information.
                </span>
            </label>
            <p className="text-sm text-muted-foreground">
                Roommah logs this session and notifies the owners. You can view
                approved pages only. Changes, refunds and voids are blocked.
            </p>
            <InputError
                message={form.refusal ?? Object.values(form.errors)[0]}
            />
            <DialogFooter>
                <Button type="button" variant="outline" onClick={close}>
                    Cancel
                </Button>
                <Button
                    type="submit"
                    disabled={
                        form.processing ||
                        !form.data.reason ||
                        !form.data.staff_id
                    }
                >
                    <span className="truncate">
                        {selected
                            ? 'View as ' + selected.name
                            : 'Start read-only session'}
                    </span>
                </Button>
            </DialogFooter>
        </form>
    );
}

function PartnerForm({
    code,
    partners,
    partnerId,
    close,
}: { code: string; partners: Choice[]; partnerId: number | null } & Close) {
    const form = useRefusableForm({ partner_id: partnerId });
    if (!partners.length && !partnerId)
        return (
            <>
                <p className="text-sm">
                    This property is managed directly. Invite a partner first,
                    then assign them once they accept.
                </p>
                <DialogFooter>
                    <Button variant="outline" onClick={close}>
                        Close
                    </Button>
                    <Button asChild>
                        <Link href={partnersIndex()}>Manage partners</Link>
                    </Button>
                </DialogFooter>
            </>
        );
    return (
        <form
            className="grid gap-4"
            onSubmit={(event) => {
                event.preventDefault();
                form.send(update(code), close);
            }}
        >
            <ChoiceSelect
                label="Managing partner"
                value={String(form.data.partner_id ?? 'direct')}
                onChange={(id) =>
                    form.setData(
                        'partner_id',
                        id === 'direct' ? null : Number(id),
                    )
                }
                options={[
                    {
                        value: 'direct',
                        label: 'No partner',
                        detail: 'Direct property',
                    },
                    ...(partnerId && !partners.some((p) => p.id === partnerId)
                        ? [
                              {
                                  value: String(partnerId),
                                  label: 'Current partner',
                                  detail: 'Inactive',
                                  disabled: true,
                              },
                          ]
                        : []),
                    ...partners.map((p) => ({
                        value: String(p.id),
                        label: p.name,
                    })),
                ]}
            />
            <p className="text-sm text-muted-foreground">
                {!partners.length ? 'No active partners are available. ' : ''}
                {form.data.partner_id
                    ? 'The selected partner can see this property in their portfolio and request support access.'
                    : 'No partner will have access to this property.'}
                {partnerId && partnerId !== form.data.partner_id
                    ? ' The previous partner will lose access.'
                    : ''}
            </p>
            <InputError message={form.refusal ?? form.errors.partner_id} />
            <DialogFooter>
                <Button type="button" variant="outline" onClick={close}>
                    Cancel
                </Button>
                <Button
                    type="submit"
                    disabled={
                        form.processing || partnerId === form.data.partner_id
                    }
                >
                    {form.data.partner_id ? 'Save partner' : 'Remove partner'}
                </Button>
            </DialogFooter>
        </form>
    );
}

type ActionProps = {
    action: ManagementAction;
    property: Site;
    locked?: boolean;
} & Close;
export function PropertyManagement(props: ActionProps) {
    const { action, property, close } = props;
    const { icon: Icon, title } = actions[action];
    const form = useRefusableForm<Record<string, string>>({});
    const { code } = property;
    const restricted = action !== 'support' && props.locked;
    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open && !form.processing) close();
            }}
        >
            <DialogContent
                className={action === 'support' ? 'sm:max-w-lg' : 'sm:max-w-md'}
            >
                <DialogHeader icon={<Icon />}>
                    <DialogTitle>
                        {action === 'partner' && property.partnerId
                            ? 'Change partner'
                            : title}
                    </DialogTitle>
                    <DialogDescription>
                        {property.name} · {code}
                    </DialogDescription>
                </DialogHeader>
                {restricted ? (
                    <>
                        <p className="text-sm">
                            Enable two-factor authentication before making
                            changes.
                        </p>
                        <DialogFooter>
                            <Button asChild>
                                <Link href={security()}>Security settings</Link>
                            </Button>
                        </DialogFooter>
                    </>
                ) : action === 'support' ? (
                    <Options<SupportOptions> url={supportOptions.url(code)}>
                        {(options) => (
                            <SupportForm
                                {...options}
                                code={code}
                                close={close}
                            />
                        )}
                    </Options>
                ) : action === 'partner' ? (
                    <Options<{ partners: Choice[]; partnerId: number | null }>
                        url={partnerOptions.url(code)}
                    >
                        {(options) => (
                            <PartnerForm
                                {...options}
                                code={code}
                                close={close}
                            />
                        )}
                    </Options>
                ) : (
                    <>
                        <div className="grid gap-2 text-sm">
                            <p>
                                {action === 'suspend'
                                    ? 'Staff will lose access and property operations will pause until you reactivate this property.'
                                    : action === 'reactivate'
                                      ? 'Staff will regain access. The property will return to its status before suspension.'
                                      : 'This opens the first business date and makes the property live.'}
                            </p>
                            {action === 'reactivate' &&
                                property.suspendedAt && (
                                    <p className="text-muted-foreground">
                                        Suspended{' '}
                                        <DateText
                                            value={property.suspendedAt}
                                        />
                                    </p>
                                )}
                            {action === 'suspend' && property.wentLiveAt && (
                                <p className="text-muted-foreground">
                                    Live since{' '}
                                    <DateText value={property.wentLiveAt} />
                                </p>
                            )}
                            <InputError
                                message={
                                    form.refusal ??
                                    Object.values(form.errors)[0]
                                }
                            />
                        </div>
                        <DialogFooter>
                            <Button
                                variant="outline"
                                disabled={form.processing}
                                onClick={close}
                            >
                                Cancel
                            </Button>
                            <Button
                                variant={
                                    action === 'suspend'
                                        ? 'destructive'
                                        : 'default'
                                }
                                disabled={form.processing}
                                onClick={() =>
                                    form.send(
                                        { suspend, reactivate, live: goLive }[
                                            action
                                        ](code),
                                        close,
                                    )
                                }
                            >
                                {title}
                            </Button>
                        </DialogFooter>
                    </>
                )}
            </DialogContent>
        </Dialog>
    );
}
