export type Move = App.Enums.Rooms.HousekeepingStatus;
export type Status = Move | 'out_of_service';

export const statuses = {
    dirty: { label: 'Dirty', tone: 'warning' },
    clean: { label: 'Clean', tone: 'neutral' },
    inspected: { label: 'Inspected', tone: 'success' },
    out_of_service: { label: 'Out of service', tone: 'danger' },
} as const satisfies Record<Status, { label: string; tone: string }>;

export const stays: Record<App.Enums.Housekeeping.HousekeepingStay, string> = {
    turnover: 'Due out & arriving',
    due_out: 'Due out',
    arriving: 'Arriving',
    in_house: 'In house',
    checked_out: 'Checked out',
    vacant: 'Vacant',
};
