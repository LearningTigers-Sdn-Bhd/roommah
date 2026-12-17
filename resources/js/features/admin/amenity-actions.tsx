import type { UrlMethodPair } from '@inertiajs/core';
import type { useForm } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Ellipsis, Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import type { Category } from '@/features/admin/amenity-editor';
import { destroy } from '@/routes/admin/amenities/categories';

type Props = {
    category: Category;
    action: ReturnType<typeof useForm<object>>;
    move: { up?: () => void; down?: () => void };
    onEdit: () => void;
};

/** Reorder, rename and delete for the category that is open. */
export function CategoryActions({ category, action, move, onEdit }: Props) {
    const [confirming, setConfirming] = useState(false);
    const remove = (route: UrlMethodPair) => {
        action.transform(() => ({}));
        action.submit(route, { preserveScroll: true });
    };

    return (
        <>
            <DropdownMenu>
                <DropdownMenuTrigger asChild>
                    <Button
                        size="icon"
                        variant="outline"
                        className="size-9 rounded-lg"
                        disabled={action.processing}
                        aria-label={`Manage ${category.name}`}
                    >
                        <Ellipsis />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent align="end" className="w-56">
                    <DropdownMenuItem onSelect={onEdit}>
                        <Pencil />
                        Rename category
                    </DropdownMenuItem>
                    <DropdownMenuItem disabled={!move.up} onSelect={move.up}>
                        <ArrowUp />
                        Move up
                    </DropdownMenuItem>
                    <DropdownMenuItem
                        disabled={!move.down}
                        onSelect={move.down}
                    >
                        <ArrowDown />
                        Move down
                    </DropdownMenuItem>
                    <DropdownMenuSeparator />
                    <DropdownMenuItem
                        variant="destructive"
                        disabled={category.amenities_count > 0}
                        onSelect={() => setConfirming(true)}
                    >
                        <Trash2 />
                        {category.amenities_count
                            ? 'Delete (has amenities)'
                            : 'Delete category'}
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
            <AlertDialog open={confirming} onOpenChange={setConfirming}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            Delete {category.name}?
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            This permanently removes the empty category.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancel</AlertDialogCancel>
                        <AlertDialogAction
                            variant="destructive"
                            onClick={() => remove(destroy(category.id))}
                        >
                            Delete
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </>
    );
}
