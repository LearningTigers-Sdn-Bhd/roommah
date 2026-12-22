import {
    CircleHelp,
    MessageSquareWarning,
    SprayCan,
    Wrench,
} from 'lucide-react';

/** The icon and tint of each request type, the same everywhere. */
export const kinds = {
    housekeeping: {
        icon: SprayCan,
        tone: 'bg-sky-100 text-sky-800 dark:bg-sky-950 dark:text-sky-200',
    },
    maintenance: {
        icon: Wrench,
        tone: 'bg-violet-100 text-violet-800 dark:bg-violet-950 dark:text-violet-200',
    },
    complaint: {
        icon: MessageSquareWarning,
        tone: 'bg-rose-100 text-rose-800 dark:bg-rose-950 dark:text-rose-200',
    },
    other: { icon: CircleHelp, tone: 'bg-muted text-foreground' },
};
