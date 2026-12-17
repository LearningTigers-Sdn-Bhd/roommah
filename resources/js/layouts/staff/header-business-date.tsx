import { DateText } from '@/components/app/date-text';
import { useSidebar } from '@/components/ui/sidebar';

/** The page header's business date, left out while the sidebar panel already shows it. */
export function HeaderBusinessDate({
    date,
    inSidebar,
}: {
    date: string;
    inSidebar: boolean;
}) {
    const { state, isMobile } = useSidebar();

    if (inSidebar && !isMobile && state === 'expanded') return null;

    return (
        <p className="hidden text-sm whitespace-nowrap text-muted-foreground sm:block">
            Business date{' '}
            <span className="font-medium text-foreground">
                <DateText value={date} />
            </span>
        </p>
    );
}
