import { Layers, Plus } from 'lucide-react';
import { FilterSelect } from '@/components/app/filter-select';
import { Hint } from '@/components/app/hint';
import { Button } from '@/components/ui/button';
import type { Category } from '@/features/admin/amenity-editor';

type Props = {
    categories: Category[];
    selected?: number;
    onSelect: (id: number) => void;
    /** Absent when this admin cannot make changes. */
    onAdd?: () => void;
};

/** A side list on wide screens, a dropdown on narrow ones. */
export function AmenityCategories({
    categories,
    selected,
    onSelect,
    onAdd,
}: Props) {
    const add = onAdd && (
        <Button variant="outline" className="h-9 rounded-lg" onClick={onAdd}>
            <Plus />
            Add category
        </Button>
    );

    return (
        <>
            <div className="flex gap-2 @3xl:hidden">
                <div className="min-w-0 flex-1">
                    <FilterSelect
                        label="Category"
                        icon={Layers}
                        value={String(selected ?? '')}
                        onChange={(value) => onSelect(Number(value))}
                    >
                        {categories.map((category) => (
                            <option key={category.id} value={category.id}>
                                {category.name} ({category.amenities_count})
                            </option>
                        ))}
                    </FilterSelect>
                </div>
                {add}
            </div>
            <div className="hidden overflow-hidden rounded-xl border bg-card shadow-xs @3xl:block">
                <div className="flex h-16 items-center justify-between gap-2 border-b bg-muted/40 px-4">
                    <h2 className="font-semibold">Categories</h2>
                    {onAdd && (
                        <Hint label="Add category">
                            <Button
                                size="icon"
                                variant="outline"
                                className="size-9 rounded-lg"
                                aria-label="Add category"
                                onClick={onAdd}
                            >
                                <Plus />
                            </Button>
                        </Hint>
                    )}
                </div>
                <nav aria-label="Categories" className="grid gap-1 p-2">
                    {categories.map((category) => (
                        <button
                            key={category.id}
                            type="button"
                            aria-current={
                                category.id === selected ? 'true' : undefined
                            }
                            onClick={() => onSelect(category.id)}
                            className="flex cursor-pointer items-center justify-between gap-2 rounded-lg px-3 py-2 text-left text-sm font-medium hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none aria-[current=true]:bg-primary/10 aria-[current=true]:text-primary"
                        >
                            <span className="min-w-0 wrap-anywhere">
                                {category.name}
                            </span>
                            <span className="text-xs text-muted-foreground tabular-nums">
                                {category.amenities_count}
                            </span>
                        </button>
                    ))}
                </nav>
            </div>
        </>
    );
}
