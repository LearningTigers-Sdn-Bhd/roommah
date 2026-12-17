import { useForm, usePage } from '@inertiajs/react';
import {
    ArrowUpDown,
    BedDouble,
    Building2,
    Check,
    Hotel,
    Plus,
    Search,
    SearchX,
} from 'lucide-react';
import { useState } from 'react';
import { EmptyState } from '@/components/app/empty-state';
import InputError from '@/components/app/input-error';
import { OfficeTabs } from '@/components/app/office-tabs';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { CategoryActions } from '@/features/admin/amenity-actions';
import { AmenityCard } from '@/features/admin/amenity-card';
import { AmenityCategories } from '@/features/admin/amenity-categories';
import {
    AmenityEditor,
    type Catalogue,
    type Editor,
} from '@/features/admin/amenity-editor';
import { reorder } from '@/routes/admin/amenities';
import { update } from '@/routes/admin/amenities/active';
import { reorder as orderCategories } from '@/routes/admin/amenities/categories';

/** Swaps the item with its neighbour in `list`, returning every id in `all`: the server needs the whole order. */
function swapped<T extends { id: number }>(
    list: T[],
    all: T[],
    item: T,
    by: number,
) {
    const next = list[list.findIndex((other) => other.id === item.id) + by];
    return (
        next &&
        all.map(({ id }) =>
            id === item.id ? next.id : id === next.id ? item.id : id,
        )
    );
}

export function AmenityDirectory({
    categories,
    amenities,
    typeOptions,
}: Catalogue) {
    const [editor, setEditor] = useState<Editor>();
    const [type, setType] = useState(typeOptions[0]?.value ?? 'property');
    const [picked, setPicked] = useState<number>();
    const [query, setQuery] = useState('');
    const [reordering, setReordering] = useState(false);
    const search = query.trim().toLowerCase();
    const locked = Boolean(usePage().props.adminRequiresTwoFactor);
    const action = useForm({});
    const ofType = categories.filter((category) => category.type === type);
    const current =
        ofType.find((category) => category.id === picked) ?? ofType[0];
    const shown = amenities.filter((amenity) =>
        search
            ? amenity.type === type &&
              `${amenity.name} ${amenity.category}`
                  .toLowerCase()
                  .includes(search)
            : amenity.category_id === current?.id,
    );

    const send = (order: number[] | undefined, route = reorder()) =>
        order &&
        (() => {
            action.transform(() => ({ order }));
            action.submit(route, { preserveScroll: true });
        });

    const addCategory = locked
        ? undefined
        : () => setEditor({ kind: 'category' });
    const add = !locked && (
        <Button
            className="h-9 rounded-lg"
            onClick={() =>
                setEditor({ kind: current ? 'amenity' : 'category' })
            }
        >
            <Plus />
            Add {current ? 'amenity' : 'category'}
        </Button>
    );

    return (
        <>
            <header className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 className="text-[22px] font-semibold tracking-tight">
                        Amenities
                    </h1>
                    <p className="text-[13px] text-muted-foreground">
                        The shared list owners pick from. Turn one off to retire
                        it: it stays where already ticked.
                    </p>
                </div>
            </header>
            <OfficeTabs
                variant="segmented"
                label="Amenity type"
                items={typeOptions.map((option) => ({
                    label: option.label,
                    icon: option.value === 'room' ? BedDouble : Building2,
                    count: amenities.filter(
                        (amenity) => amenity.type === option.value,
                    ).length,
                    active: type === option.value,
                    onSelect: () => {
                        setType(option.value);
                        setPicked(undefined);
                        setQuery('');
                    },
                }))}
            />
            <div role="search" className="relative">
                <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                <Input
                    type="search"
                    aria-label="Search amenities"
                    placeholder="Search all categories"
                    className="h-9 rounded-lg pl-9 shadow-none"
                    value={query}
                    onChange={(event) => setQuery(event.target.value)}
                />
            </div>
            {Object.entries(action.errors).map(([key, message]) => (
                <InputError key={key} message={String(message)} />
            ))}
            <div className="grid items-start gap-3 @3xl:grid-cols-[15rem_minmax(0,1fr)]">
                <AmenityCategories
                    categories={ofType}
                    selected={search ? undefined : current?.id}
                    onSelect={(id) => {
                        setPicked(id);
                        setQuery('');
                    }}
                    onAdd={addCategory}
                />
                <section className="@container min-w-0 overflow-hidden rounded-xl border bg-card shadow-xs">
                    <div className="flex min-h-16 flex-wrap items-center justify-between gap-2 border-b bg-muted/40 px-4 py-2">
                        <div className="min-w-0" aria-live="polite">
                            <h2 className="font-semibold wrap-anywhere">
                                {search
                                    ? `Results for “${query.trim()}”`
                                    : (current?.name ?? 'Amenities')}
                            </h2>
                            <p className="text-xs text-muted-foreground tabular-nums">
                                {shown.length}{' '}
                                {shown.length === 1 ? 'amenity' : 'amenities'}
                            </p>
                        </div>
                        <div className="flex flex-wrap items-center gap-2">
                            {!locked && !search && current && (
                                <CategoryActions
                                    category={current}
                                    action={action}
                                    move={{
                                        up: send(
                                            swapped(
                                                ofType,
                                                categories,
                                                current,
                                                -1,
                                            ),
                                            orderCategories(),
                                        ),
                                        down: send(
                                            swapped(
                                                ofType,
                                                categories,
                                                current,
                                                1,
                                            ),
                                            orderCategories(),
                                        ),
                                    }}
                                    onEdit={() =>
                                        setEditor({
                                            kind: 'category',
                                            item: current,
                                        })
                                    }
                                />
                            )}
                            {!locked &&
                                !search &&
                                (shown.length > 1 || reordering) && (
                                    <Button
                                        variant={
                                            reordering ? 'default' : 'outline'
                                        }
                                        className="h-9 rounded-lg"
                                        aria-pressed={reordering}
                                        onClick={() =>
                                            setReordering(!reordering)
                                        }
                                    >
                                        {reordering ? (
                                            <Check />
                                        ) : (
                                            <ArrowUpDown />
                                        )}
                                        {reordering
                                            ? 'Done reordering'
                                            : 'Reorder'}
                                    </Button>
                                )}
                            {!reordering && add}
                        </div>
                    </div>
                    {shown.length ? (
                        <ul className="grid gap-3 p-3 @md:grid-cols-2 @3xl:grid-cols-3 @6xl:grid-cols-4">
                            {shown.map((amenity) => (
                                <AmenityCard
                                    key={amenity.id}
                                    amenity={amenity}
                                    showCategory={Boolean(search)}
                                    busy={action.processing}
                                    move={
                                        search || !reordering
                                            ? undefined
                                            : {
                                                  up: send(
                                                      swapped(
                                                          shown,
                                                          amenities,
                                                          amenity,
                                                          -1,
                                                      ),
                                                  ),
                                                  down: send(
                                                      swapped(
                                                          shown,
                                                          amenities,
                                                          amenity,
                                                          1,
                                                      ),
                                                  ),
                                              }
                                    }
                                    onActive={
                                        locked
                                            ? undefined
                                            : (active) => {
                                                  action.transform(() => ({
                                                      active,
                                                  }));
                                                  action.submit(
                                                      update(amenity.id),
                                                      { preserveScroll: true },
                                                  );
                                              }
                                    }
                                    onEdit={
                                        locked
                                            ? undefined
                                            : () =>
                                                  setEditor({
                                                      kind: 'amenity',
                                                      item: amenity,
                                                  })
                                    }
                                />
                            ))}
                        </ul>
                    ) : (
                        <EmptyState
                            icon={search ? SearchX : Hotel}
                            title={
                                search
                                    ? 'No matching amenities'
                                    : current
                                      ? 'No amenities here yet'
                                      : 'No categories yet'
                            }
                            description={
                                search
                                    ? 'Try another name or category.'
                                    : current
                                      ? 'Add the first amenity to this category.'
                                      : 'Create a category, then add amenities to it.'
                            }
                        >
                            {search ? (
                                <Button
                                    variant="outline"
                                    onClick={() => setQuery('')}
                                >
                                    Clear search
                                </Button>
                            ) : (
                                add
                            )}
                        </EmptyState>
                    )}
                </section>
            </div>
            {editor && (
                <AmenityEditor
                    editor={editor}
                    categories={ofType}
                    typeOptions={typeOptions}
                    defaultType={type}
                    defaultCategoryId={current?.id}
                    close={() => setEditor(undefined)}
                />
            )}
        </>
    );
}
