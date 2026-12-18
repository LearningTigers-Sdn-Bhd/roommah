import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
export function SaveBar({
    processing,
    onCancel,
    label = 'Save changes',
    disabled,
}: {
    processing: boolean;
    onCancel: () => void;
    label?: string;
    disabled?: boolean;
}) {
    return (
        <div className="sticky bottom-0 z-10 flex justify-end gap-2 border-t bg-background py-4 [[data-slot=dialog-content]_&]:-mx-5 [[data-slot=dialog-content]_&]:bg-[color-mix(in_oklab,var(--muted)_40%,var(--background))] [[data-slot=dialog-content]_&]:px-5">
            <Button
                type="button"
                variant="outline"
                disabled={processing}
                onClick={onCancel}
            >
                Cancel
            </Button>
            <Button type="submit" disabled={processing || disabled}>
                {processing && <Spinner />}
                {label}
            </Button>
        </div>
    );
}
