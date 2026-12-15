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
        <div className="sticky bottom-0 z-10 flex justify-end gap-2 border-t bg-background py-4">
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
