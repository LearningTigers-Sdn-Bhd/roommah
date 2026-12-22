import { kinds } from '@/features/guest-requests/request-kinds';
import { cn } from '@/lib/utils';

export function KindIcon({ type }: { type: keyof typeof kinds }) {
    const { icon: Icon, tone } = kinds[type];
    return (
        <span className={cn('shrink-0 rounded-lg p-2', tone)}>
            <Icon aria-hidden className="size-4" />
        </span>
    );
}
