import {
    BadgeCheck,
    BedDouble,
    DoorOpen,
    LockKeyhole,
    LogIn,
    LogOut,
    Sparkles,
    SprayCan,
    type LucideIcon,
} from 'lucide-react';

export type RoomState =
    | 'arriving'
    | 'in_house'
    | 'departing'
    | 'vacant'
    | 'blocked';

export const roomStates = {
    arriving: {
        icon: LogIn,
        tone: 'blue',
        tint: 'bg-blue-50 text-blue-800 dark:bg-blue-950/40 dark:text-blue-300',
    },
    in_house: {
        icon: BedDouble,
        tone: 'success',
        tint: 'bg-emerald-50 text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300',
    },
    departing: {
        icon: LogOut,
        tone: 'orange',
        tint: 'bg-orange-50 text-orange-800 dark:bg-orange-950/40 dark:text-orange-300',
    },
    vacant: {
        icon: DoorOpen,
        tone: 'neutral',
        tint: 'text-muted-foreground',
    },
    blocked: {
        icon: LockKeyhole,
        tone: 'danger',
        tint: 'bg-red-50 text-red-800 dark:bg-red-950/40 dark:text-red-300',
    },
} as const satisfies Record<
    RoomState,
    { icon: LucideIcon; tone: string; tint: string }
>;

export const housekeepingLooks: Record<
    string,
    { label: string; icon: LucideIcon; tone: 'success' | 'warning' | 'neutral' }
> = {
    clean: { label: 'Clean', icon: Sparkles, tone: 'neutral' },
    dirty: { label: 'Dirty', icon: SprayCan, tone: 'warning' },
    inspected: { label: 'Inspected', icon: BadgeCheck, tone: 'success' },
};
