import { Form } from '@inertiajs/react';
import { Hotel, Layers } from 'lucide-react';
import { useState } from 'react';
import { ChoiceSelect } from '@/components/app/choice-select';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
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
    defaultType,
    defaultCategoryId,
    close,
}: Pick<Catalogue, 'categories' | 'typeOptions'> & {
    editor: Editor;
    defaultType: string;
    defaultCategoryId?: number;
    close: () => void;
}) {
    const { kind, item } = editor;
    const routes = kind === 'category' ? category : amenity;
    const [type, setType] = useState(defaultType);
    const [categoryId, setCategoryId] = useState(
        String(
            (item && 'category_id' in item ? item.category_id : undefined) ??
                defaultCategoryId ??
                '',
        ),
    );
    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open) close();
            }}
        >
            <DialogContent>
                <DialogHeader
                    icon={kind === 'category' ? <Layers /> : <Hotel />}
                >
                    <DialogTitle>
                        {item ? 'Edit' : 'Add'} {kind}
                    </DialogTitle>
                    <DialogDescription>
                        Changes apply to the shared platform catalogue.
                    </DialogDescription>
                </DialogHeader>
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
                    className="grid gap-4 text-sm font-medium"
                >
                    {({ errors, processing }) => (
                        <>
                            <label className="grid gap-1.5">
                                Name
                                <Input
                                    className="h-9 rounded-lg"
                                    placeholder={
                                        kind === 'category'
                                            ? 'e.g. Bathroom'
                                            : 'e.g. Rain shower'
                                    }
                                    name="name"
                                    required
                                    maxLength={kind === 'category' ? 60 : 100}
                                    defaultValue={item?.name}
                                />
                                <InputError message={errors.name} />
                            </label>
                            {kind === 'category' && !item && (
                                <div className="font-normal">
                                    <ChoiceSelect
                                        name="type"
                                        label="Applies to"
                                        options={typeOptions}
                                        value={type}
                                        onChange={setType}
                                    />
                                    <InputError message={errors.type} />
                                </div>
                            )}
                            {kind === 'amenity' && (
                                <div className="font-normal">
                                    <ChoiceSelect
                                        name="amenity_category_id"
                                        label="Category"
                                        placeholder="Choose a category"
                                        options={categories
                                            .filter(
                                                (c) =>
                                                    !item ||
                                                    c.type === item.type,
                                            )
                                            .map((c) => ({
                                                value: String(c.id),
                                                label: c.name,
                                            }))}
                                        value={categoryId}
                                        onChange={setCategoryId}
                                    />
                                    <InputError
                                        message={errors.amenity_category_id}
                                    />
                                </div>
                            )}
                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={close}
                                >
                                    Cancel
                                </Button>
                                <Button disabled={processing}>
                                    Save {kind}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}
