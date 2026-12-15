import { StatusBadge } from '@/components/app/status-badge';

type Props = Pick<
    App.Data.Guests.GuestRowData,
    'isVip' | 'isBlacklisted' | 'isAnonymized'
>;

export function GuestBadges({ isVip, isBlacklisted, isAnonymized }: Props) {
    return (
        <>
            {isBlacklisted && (
                <StatusBadge tone="danger">Blacklisted</StatusBadge>
            )}
            {isVip && <StatusBadge tone="warning">VIP</StatusBadge>}
            {isAnonymized && <StatusBadge>Archived</StatusBadge>}
        </>
    );
}
