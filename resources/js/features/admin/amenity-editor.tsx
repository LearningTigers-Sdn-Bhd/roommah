import { Form } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogTitle,
} from '@/components/ui/dialog';
import InputError from '@/components/app/input-error';
import * as amenity from '@/routes/admin/amenities';
import * as category from '@/routes/admin/amenities/categories';
import type { FlashToast } from '@/types/ui';
export type Category = {
    id: number;
    type: string;
    name: string;
    amenities_count: number;
};
export type Amenity = {
    id: number;
    type: string;
    type_label: string;
    name: string;
    category: string;
    category_id: number;
    active: boolean;
};
export type Catalogue = {
    categories: Category[];
    amenities: Amenity[];
    typeOptions: { value: string; label: string }[];
};
export type Editor =
    | { kind: 'category'; item?: Category }
    | { kind: 'amenity'; item?: Amenity };
export function AmenityEditor({
    editor,
    categories,
    typeOptions,
    close,
}: Pick<Catalogue, 'categories' | 'typeOptions'> & {
    editor: Editor;
    close: () => void;
}) {
    const { kind, item } = editor;
    const routes = kind === 'category' ? category : amenity;
    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open) close();
            }}
        >
            <DialogContent>
                <DialogTitle>
                    {item ? 'Edit' : 'Add'} {kind}
                </DialogTitle>
                <DialogDescription>
                    Changes apply to the shared platform catalogue.
                </DialogDescription>
                <Form
                    action={item ? routes.update(item.id) : routes.store()}
                    options={{ preserveScroll: true }}
                    onSuccess={(p) => {
                        if (
                            (p.flash.toast as FlashToast | undefined)?.type ===
                            'success'
                        )
                            close();
                    }}
                    className="grid gap-4 text-sm"
                >
                    {({ errors, processing }) => (
                        <>
                            <label className="grid gap-1">
                                Name
                                <Input
                                    name="name"
                                    required
                                    maxLength={kind === 'category' ? 60 : 100}
                                    defaultValue={item?.name}
                                />
                                <InputError message={errors.name} />
                            </label>
                            {kind === 'category' && !item && (
                                <label className="grid gap-1">
                                    Applies to
                                    <select
                                        name="type"
                                        className="rounded-md border bg-background p-2"
                                    >
                                        {typeOptions.map((o) => (
                                            <option
                                                key={o.value}
                                                value={o.value}
                                            >
                                                {o.label}
                                            </option>
                                        ))}
                                    </select>
                                    <InputError message={errors.type} />
                                </label>
                            )}
                            {kind === 'amenity' && (
                                <label className="grid gap-1">
                                    Category
                                    <select
                                        name="amenity_category_id"
                                        className="rounded-md border bg-background p-2"
                                        required
                                        defaultValue={item?.category_id ?? ''}
                                    >
                                        <option value="">
                                            Choose a category
                                        </option>
                                        {categories
                                            .filter(
                                                (c) =>
                                                    !item ||
                                                    c.type === item.type,
                                            )
                                            .map((c) => (
                                                <option key={c.id} value={c.id}>
                                                    {c.name} · {c.type}
                                                </option>
                                            ))}
                                    </select>
                                    <InputError
                                        message={errors.amenity_category_id}
                                    />
                                </label>
                            )}
                            <Button disabled={processing}>Save {kind}</Button>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
