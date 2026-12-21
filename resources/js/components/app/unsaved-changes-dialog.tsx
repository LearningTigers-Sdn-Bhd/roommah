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
export function UnsavedChangesDialog({
    open,
    onOpenChange,
    onDiscard,
    onSave,
    saveDisabled,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    onSave?: () => void;
    saveDisabled?: boolean;
    onDiscard: () => void;
}) {
    return (
        <AlertDialog open={open} onOpenChange={onOpenChange}>
            <AlertDialogContent
                className={
                    onSave ? 'data-[size=default]:sm:max-w-lg' : undefined
                }
            >
                <AlertDialogHeader>
                    <AlertDialogTitle>
                        {onSave
                            ? 'Save changes before leaving?'
                            : 'Discard unsaved changes?'}
                    </AlertDialogTitle>
                    <AlertDialogDescription>
                        {onSave
                            ? saveDisabled
                                ? 'Keep editing to complete a valid change, or discard your draft.'
                                : 'Save the selected rates and restrictions or discard this draft.'
                            : 'Your changes will be lost. Keep editing to save them.'}
                    </AlertDialogDescription>
                </AlertDialogHeader>
                <AlertDialogFooter>
                    <AlertDialogCancel>Keep editing</AlertDialogCancel>
                    <AlertDialogAction
                        variant="destructive"
                        onClick={onDiscard}
                    >
                        Discard changes
                    </AlertDialogAction>
                    {onSave && (
                        <AlertDialogAction
                            disabled={saveDisabled}
                            onClick={onSave}
                        >
                            Save changes
                        </AlertDialogAction>
                    )}
                </AlertDialogFooter>
            </AlertDialogContent>
        </AlertDialog>
    );
}
