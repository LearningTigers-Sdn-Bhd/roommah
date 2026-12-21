import { Button } from '@/components/ui/button';

type Block = App.Data.Rooms.RoomBlockData;

export function BlockBulkBar({
    ticked,
    max,
    onClear,
    onFinish,
}: {
    ticked: Block[];
    max: number;
    onClear: () => void;
    onFinish: (blocks: Block[]) => void;
}) {
    const endable = ticked.filter((block) => block.state === 'in_progress');
    const cancellable = ticked.filter((block) => block.state === 'upcoming');
    if (!ticked.length) return null;
    return (
        <div
            role="status"
            className="flex flex-wrap items-center justify-end gap-2 text-sm"
        >
            <span className="mr-auto">
                {ticked.length} selected
                {ticked.length > max &&
                    '. Bulk actions take at most ' + max + ' blocks.'}
            </span>
            <Button size="sm" variant="ghost" onClick={onClear}>
                Clear selection
            </Button>
            <Button
                size="sm"
                variant="outline"
                disabled={!cancellable.length || cancellable.length > max}
                onClick={() => onFinish(cancellable)}
            >
                Cancel upcoming ({cancellable.length})
            </Button>
            <Button
                size="sm"
                disabled={!endable.length || endable.length > max}
                onClick={() => onFinish(endable)}
            >
                End in progress ({endable.length})
            </Button>
        </div>
    );
}
