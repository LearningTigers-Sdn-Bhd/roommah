import type { ReactNode } from 'react';
import { UnsavedChangesDialog } from '@/components/app/unsaved-changes-dialog';
import { useUnsavedChanges } from '@/hooks/use-unsaved-changes';
import { Save } from 'lucide-react';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
    AlertDialogTrigger,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';

export function SettingsActions({
    locked,
    dirty,
    processing,
    onDiscard,
    onSave,
    children,
}: {
    locked: boolean;
    dirty: boolean;
    processing: boolean;
    onDiscard: () => void;
    onSave: () => void;
    children: ReactNode;
}) {
    const unsaved = useUnsavedChanges(dirty);
    if (locked) return null;
    return (
        <>
            <UnsavedChangesDialog
                open={unsaved.dialogOpen}
                onOpenChange={unsaved.setDialogOpen}
                onDiscard={unsaved.confirmDiscard}
            />
            <div className="flex flex-wrap items-center justify-end gap-2 border-t pt-4">
                {dirty && (
                    <Button
                        type="button"
                        variant="ghost"
                        disabled={processing}
                        onClick={onDiscard}
                    >
                        Discard changes
                    </Button>
                )}
                <AlertDialog>
                    <AlertDialogTrigger asChild>
                        <Button type="button" disabled={!dirty || processing}>
                            <Save /> {processing ? 'Saving…' : 'Save changes'}
                        </Button>
                    </AlertDialogTrigger>
                    <AlertDialogContent>
                        <AlertDialogHeader>
                            <AlertDialogTitle>
                                Save platform settings?
                            </AlertDialogTitle>
                            <AlertDialogDescription>
                                {children}
                            </AlertDialogDescription>
                        </AlertDialogHeader>
                        <AlertDialogFooter>
                            <AlertDialogCancel>Cancel</AlertDialogCancel>
                            <AlertDialogAction
                                disabled={processing}
                                onClick={onSave}
                            >
                                Save changes
                            </AlertDialogAction>
                        </AlertDialogFooter>
                    </AlertDialogContent>
                </AlertDialog>
            </div>
        </>
    );
}
