import { Link } from '@inertiajs/react';
import { ArrowUpRight, CircleAlert, Clock3 } from 'lucide-react';
import { TaskPanel } from '@/components/app/task-panel';

export type DashboardTask = {
    key: string;
    label: string;
    count: number;
    url: string;
    propertyName: string | null;
    propertyCode: string | null;
    daysBehind: number | null;
};

export function DashboardTasks({ tasks }: { tasks: DashboardTask[] }) {
    return (
        <TaskPanel
            tasks={tasks}
            total={tasks.reduce((sum, task) => sum + task.count, 0)}
            renderTask={(task) => {
                const urgent =
                    task.key === 'audit-overdue' ||
                    task.key === 'channel-errors';
                return (
                    <li key={`${task.key}:${task.propertyCode}`}>
                        <Link
                            href={task.url}
                            className="flex items-center gap-3 px-4 py-3 text-sm hover:bg-muted/50 sm:px-6"
                        >
                            {urgent ? (
                                <CircleAlert
                                    className="size-4 shrink-0 text-rose-500"
                                    aria-label="Urgent"
                                />
                            ) : (
                                <Clock3 className="size-4 shrink-0 text-amber-500" />
                            )}
                            <span className="flex min-w-0 flex-1 flex-wrap items-baseline gap-x-3 gap-y-0.5">
                                <span className="font-medium">
                                    {task.label}
                                    {task.daysBehind !== null &&
                                        ` ${task.daysBehind} days behind`}
                                </span>
                                {task.propertyName && (
                                    <span className="wrap-anywhere text-muted-foreground">
                                        {task.propertyName} ·{' '}
                                        {task.propertyCode}
                                    </span>
                                )}
                            </span>
                            {(!task.propertyCode || task.count > 1) && (
                                <strong className="font-semibold tabular-nums">
                                    {task.count}
                                </strong>
                            )}
                            <span className="flex items-center gap-1 text-xs font-medium text-primary">
                                Open <ArrowUpRight className="size-3.5" />
                            </span>
                        </Link>
                    </li>
                );
            }}
        />
    );
}
