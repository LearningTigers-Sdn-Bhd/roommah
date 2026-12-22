import { Ban, Repeat, Star } from 'lucide-react';
import { StatusBadge } from '@/components/app/status-badge';

export function GuestBadges({
    isVip,
    isBlacklisted,
    isAnonymized,
    isReturning = false,
    inHouse = false,
}: {
    isVip: boolean;
    isBlacklisted: boolean;
    isAnonymized: boolean;
    isReturning?: boolean;
    inHouse?: boolean;
}) {
    return (
        <>
            {inHouse && <StatusBadge tone="success">In house</StatusBadge>}
            {isBlacklisted && (
                <StatusBadge tone="danger" icon={Ban}>
                    Blacklisted
                </StatusBadge>
            )}
            {isVip && (
                <StatusBadge tone="warning" icon={Star}>
                    VIP
                </StatusBadge>
            )}
            {isReturning && (
                <StatusBadge tone="blue" icon={Repeat}>
                    Returning
                </StatusBadge>
            )}
            {isAnonymized && <StatusBadge>Archived</StatusBadge>}
        </>
    );
}
