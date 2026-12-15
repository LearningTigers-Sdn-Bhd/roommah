import { useForm, usePage } from '@inertiajs/react';
import { ArrowUp, ArrowDown } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { ConfirmButton } from '@/components/app/confirm-button';
import { EmptyState } from '@/components/app/empty-state';
import { StatusBadge } from '@/components/app/status-badge';
import InputError from '@/components/app/input-error';
import {
    AmenityEditor,
    type Catalogue,
    type Editor,
} from '@/features/admin/amenity-editor';
import { reorder } from '@/routes/admin/amenities';
import { update } from '@/routes/admin/amenities/active';
import {
    destroy,
    reorder as orderCategories,
} from '@/routes/admin/amenities/categories';
export function AmenityDirectory({
    categories,
    amenities,
    typeOptions,
}: Catalogue) {
    const [editor, setEditor] = useState<Editor>();
    const [showCategories, setCategories] = useState(false);
    const [query, setQuery] = useState('');
    const rows = showCategories ? categories : amenities;
    const search = query.trim().toLowerCase();
    const { adminRequiresTwoFactor: locked } = usePage().props;
    const action = useForm({});
    const move = (i: number, by: number) => {
        const order = rows.map((r) => r.id);
        [order[i], order[i + by]] = [order[i + by], order[i]];
        action.transform(() => ({ order }));
        action.submit(showCategories ? orderCategories() : reorder(), {
            preserveScroll: true,
        });
    };
    const filtered = search
        ? rows.filter((r) =>
              [r.name, r.type, 'category' in r ? r.category : '']
                  .join(' ')
                  .toLowerCase()
                  .includes(search),
          )
        : rows;
    return (
        <>
            <div className="flex flex-wrap items-center gap-2">
                {['Amenities', 'Categories'].map((label, i) => (
                    <Button
                        key={label}
                        variant={
                            showCategories === Boolean(i)
                                ? 'secondary'
                                : 'ghost'
                        }
                        aria-pressed={showCategories === Boolean(i)}
                        onClick={() => {
                            setCategories(Boolean(i));
                            setQuery('');
                        }}
                    >
                        {label}
                    </Button>
                ))}
                <Input
                    className="sm:ml-auto sm:max-w-xs"
                    type="search"
                    aria-label="Filter catalogue"
                    placeholder="Filter by name, type or category"
                    value={query}
                    onChange={(e) => setQuery(e.target.value)}
                />
                {!locked && (
                    <Button
                        onClick={() =>
                            setEditor({
                                kind:
                                    showCategories || !categories.length
                                        ? 'category'
                                        : 'amenity',
                            })
                        }
                    >
                        Add{' '}
                        {showCategories || !categories.length
                            ? 'category'
                            : 'amenity'}
                    </Button>
                )}
            </div>
            {Object.entries(action.errors).map(([key, message]) => (
                <InputError key={key} message={String(message)} />
            ))}
            {!filtered.length ? (
                <EmptyState
                    title={search ? 'No matching items' : 'No items yet'}
                    description={
                        search
                            ? 'Clear the filter to see the full list.'
                            : 'Create a category before adding amenities.'
                    }
                />
            ) : (
                <ul className="min-w-0 divide-y rounded-xl border">
                    {filtered.map((r, i) => (
                        <li
                            className="flex flex-wrap items-center gap-2 p-3 text-sm"
                            key={r.id}
                        >
                            <div className="mr-auto min-w-0 wrap-anywhere">
                                <strong>{r.name}</strong>
                                <p className="text-muted-foreground capitalize">
                                    {r.type} ·{' '}
                                    {'category' in r
                                        ? r.category
                                        : r.amenities_count + ' amenities'}
                                </p>
                            </div>
                            {'active' in r && (
                                <StatusBadge
                                    tone={r.active ? 'success' : 'neutral'}
                                >
                                    {r.active ? 'Active' : 'Inactive'}
                                </StatusBadge>
                            )}
                            {!locked && (
                                <>
                                    {!search &&
                                        [-1, 1].map((n) => (
                                            <Button
                                                key={n}
                                                size="icon"
                                                variant="ghost"
                                                aria-label={
                                                    'Move ' +
                                                    r.name +
                                                    (n < 0 ? ' up' : ' down')
                                                }
                                                disabled={
                                                    action.processing ||
                                                    !rows[i + n]
                                                }
                                                onClick={() => move(i, n)}
                                            >
                                                {n < 0 ? (
                                                    <ArrowUp />
                                                ) : (
                                                    <ArrowDown />
                                                )}
                                            </Button>
                                        ))}
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            setEditor(
                                                'active' in r
                                                    ? {
                                                          kind: 'amenity',
                                                          item: r,
                                                      }
                                                    : {
                                                          kind: 'category',
                                                          item: r,
                                                      },
                                            )
                                        }
                                    >
                                        Edit
                                    </Button>
                                    {'active' in r ? (
                                        <ConfirmButton
                                            size="sm"
                                            variant="outline"
                                            title={
                                                'Change visibility of ' +
                                                r.name +
                                                '?'
                                            }
                                            description="This affects amenity selection across properties."
                                            confirmLabel={
                                                r.active
                                                    ? 'Deactivate'
                                                    : 'Activate'
                                            }
                                            disabled={action.processing}
                                            onConfirm={() => {
                                                action.transform(() => ({
                                                    active: !r.active,
                                                }));
                                                action.submit(update(r.id), {
                                                    preserveScroll: true,
                                                });
                                            }}
                                        >
                                            {r.active
                                                ? 'Deactivate'
                                                : 'Activate'}
                                        </ConfirmButton>
                                    ) : (
                                        r.amenities_count === 0 && (
                                            <ConfirmButton
                                                size="sm"
                                                variant="outline"
                                                title={'Delete ' + r.name + '?'}
                                                description="This permanently removes the empty category."
                                                confirmLabel="Delete"
                                                disabled={action.processing}
                                                onConfirm={() => {
                                                    action.transform(
                                                        () => ({}),
                                                    );
                                                    action.submit(
                                                        destroy(r.id),
                                                        {
                                                            preserveScroll: true,
                                                        },
                                                    );
                                                }}
                                            >
                                                Delete
                                            </ConfirmButton>
                                        )
                                    )}
                                </>
                            )}
                        </li>
                    ))}
                </ul>
            )}
            {editor && (
                <AmenityEditor
                    editor={editor}
                    categories={categories}
                    typeOptions={typeOptions}
                    close={() => setEditor(undefined)}
                />
            )}
        </>
    );
}
