import { useForm } from '@inertiajs/react';
import { update } from '@/actions/App/Http/Controllers/Catalogues/TaxController';
import InputError from '@/components/app/input-error';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { taxFields } from '@/features/catalogues/tax-fields';

export function ArchiveTaxDialog({
    tax,
    property,
    currencyDecimals,
    onClose,
}: {
    tax: App.Data.Catalogues.TaxData;
    property: string;
    currencyDecimals: number;
    onClose: () => void;
}) {
    const form = useForm({
        ...taxFields(tax, currencyDecimals),
        enabled: false,
    });
    return (
        <AlertDialog
            open
            onOpenChange={(open) => {
                if (!open && !form.processing) onClose();
            }}
        >
            <AlertDialogContent>
                <AlertDialogHeader>
                    <AlertDialogTitle className="break-words">
                        Archive {tax.name}?
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        This disables the tax but keeps its posting code. You
                        can enable it again by editing the tax.
                    </AlertDialogDescription>
                </AlertDialogHeader>
                {Object.entries(form.errors).map(([field, message]) => (
                    <InputError role="alert" key={field} message={message} />
                ))}
                <AlertDialogFooter>
                    <AlertDialogCancel disabled={form.processing}>
                        Cancel
                    </AlertDialogCancel>
                    <Button
                        variant="destructive"
                        disabled={form.processing}
                        onClick={() =>
                            form.submit(update({ property, tax: tax.id }), {
                                preserveScroll: true,
                                onSuccess: onClose,
                            })
                        }
                    >
                        Archive tax
                    </Button>
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
