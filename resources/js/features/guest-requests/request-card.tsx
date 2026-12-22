import { Clock, UserPlus } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { kinds } from '@/features/guest-requests/request-kinds';
import { RequestMenu } from '@/features/guest-requests/request-menu';
import {
    actionLabels,
    type GuestRequest,
    type RequestAction,
} from '@/features/guest-requests/request-table';
import { duration, secondsSince } from '@/lib/time-ago';
import { cn } from '@/lib/utils';

/** A request that waits this long is highlighted. */
const LATE_SECONDS = 60 * 60;

export type CardProps = {
    request: GuestRequest;
    typeLabel: string;
    allowed: (action: RequestAction) => boolean;
    onAction: (request: GuestRequest, action: RequestAction) => void;
};

export function RequestCard({
    request,
    typeLabel,
    allowed,
    onAction,
}: CardProps) {
    const { icon: Icon, tone } = kinds[request.type];
    const actions = request.available_actions.filter(allowed);
    const primary = actions.find(
        (action) =>
            action === (request.status === 'open' ? 'start' : 'resolve'),
    );
    const rest = actions.filter(
        (action) => action !== primary && action !== 'assign',
    );
    const open = request.status === 'open' || request.status === 'in_progress';
    const seconds = open
        ? secondsSince(request.opened_at)
        : (new Date(request.resolved_at ?? request.opened_at).getTime() -
              new Date(request.opened_at).getTime()) /
          1000;
    const where = request.room_number ? 'Room ' + request.room_number : 'Stay';
    const assignee = request.assignee_name ?? 'Unassigned';
    return (
        <li className="grid min-w-0 gap-2.5 rounded-xl border bg-card p-3 shadow-xs">
            <div className="flex min-w-0 items-start gap-2">
                <span className={cn('rounded-lg p-1.5', tone)}>
                    <Icon aria-hidden className="size-4" />
                </span>
                <div className="min-w-0 flex-1">
                    <h3 className="truncate text-sm font-semibold">{where}</h3>
                    <p className="truncate text-xs text-muted-foreground">
                        {typeLabel}
                        {request.guest_name && ' · ' + request.guest_name}
                    </p>
                </div>
                <RequestMenu
                    request={request}
                    actions={rest}
                    where={where}
                    onAction={onAction}
                />
            </div>
            <p className="text-sm wrap-anywhere whitespace-pre-wrap">
                {request.details}
            </p>
            {request.resolution_note && (
                <p className="rounded-lg bg-muted px-3 py-2 text-xs wrap-anywhere whitespace-pre-wrap">
                    {request.resolution_note}
                </p>
            )}
            <p
                className={cn(
                    'flex items-center gap-1.5 text-xs text-muted-foreground',
                    open &&
                        seconds >= LATE_SECONDS &&
                        'font-medium text-amber-700 dark:text-amber-400',
                )}
            >
                <Clock aria-hidden className="size-3.5" />
                <span suppressHydrationWarning>
                    {open
                        ? (request.status === 'open'
                              ? 'Waiting '
                              : 'Open for ') + duration(seconds)
                        : 'Done in ' + duration(seconds)}
                </span>
            </p>
            <div className="flex flex-wrap items-center justify-between gap-2 border-t pt-3">
                {actions.includes('assign') ? (
                    <Button
                        variant="ghost"
                        size="sm"
                        className="-ml-2 max-w-full min-w-0 shrink"
                        onClick={() => onAction(request, 'assign')}
                        aria-label={'Assign ' + where + ', now ' + assignee}
                    >
                        <UserPlus aria-hidden />
                        <span className="truncate">
                            {request.assignee_name ?? 'Assign'}
                        </span>
                    </Button>
                ) : (
                    <span className="truncate text-xs text-muted-foreground">
                        {assignee}
                    </span>
                )}
                {primary && (
                    <Button
                        size="sm"
                        variant={primary === 'start' ? 'outline' : 'default'}
                        className="ml-auto max-sm:min-h-11"
                        onClick={() => onAction(request, primary)}
                    >
                        {actionLabels[primary]}
                        <span className="sr-only"> for {where}</span>
                    </Button>
                )}
            </div>
        </li>
    );
}
