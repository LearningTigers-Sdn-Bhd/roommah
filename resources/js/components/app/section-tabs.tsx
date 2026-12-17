import type { ComponentProps, Ref } from 'react';
import { OfficeTabs } from '@/components/app/office-tabs';

/** Underlined links between the sections of one record or area. Filters use OfficeTabs `segmented`. */
export function SectionTabs({
    ref,
    ...tabs
}: Pick<ComponentProps<typeof OfficeTabs>, 'items' | 'label'> & {
    ref?: Ref<HTMLDivElement>;
}) {
    return (
        <div
            ref={ref}
            className="mb-1 min-w-0 overflow-x-auto border-b @3xl:mb-2"
        >
            <OfficeTabs
                {...tabs}
                className="min-w-max flex-nowrap gap-1 border-0 pb-0"
                itemClassName="gap-2 rounded-none border-b-2 border-transparent bg-transparent px-3.5 py-3 font-medium whitespace-nowrap transition-colors focus-visible:ring-inset text-muted-foreground hover:bg-transparent hover:text-foreground aria-[current=page]:border-primary aria-[current=page]:text-primary"
            />
        </div>
    );
}
