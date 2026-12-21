import { LockOpen, Pencil, X } from 'lucide-react';
import { Hint } from '@/components/app/hint';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { BlockDuration } from '@/features/rooms/block-duration';
import { reasonIcons } from '@/features/rooms/block-reasons';
import type { BlockOptions } from '@/features/rooms/room-block-form';

type Block = App.Data.Rooms.RoomBlockData;

const columns =
    '@2xl:grid @2xl:grid-cols-[auto_8rem_minmax(0,1fr)_minmax(0,1.8fr)_4.5rem] @2xl:items-center';

type Props = {
    blocks: Block[];
    reasons: BlockOptions['reasons'];
    today: string;
    editable: boolean;
    selected: Set<number>;
    onSelect: (ids: number[], on: boolean) => void;
    onEdit: (block: Block) => void;
    onFinish: (block: Block) => void;
};

export function RoomBlockBoard(props: Props) {
    const sections = [
        {
            title: 'Off sale now',
            dot: 'bg-amber-500',
            blocks: props.blocks.filter((block) => block.state !== 'upcoming'),
        },
        {
            title: 'Coming up',
            dot: 'bg-primary/60',
            blocks: props.blocks.filter((block) => block.state === 'upcoming'),
        },
    ];
    return (
        <div className="@container space-y-5">
            {sections.map(
                (section) =>
                    section.blocks.length > 0 && (
                        <Section key={section.title} {...props} {...section} />
                    ),
            )}
        </div>
    );
}

function Section({
    title,
    dot,
    blocks,
    ...props
}: Props & { title: string; dot: string }) {
    const ids = blocks.map((block) => block.id);
    const ticked = ids.filter((id) => props.selected.has(id)).length;
    return (
        <section aria-label={title} className="space-y-2">
            <div className={'flex items-center gap-3 px-4 ' + columns}>
                {props.editable && (
                    <Checkbox
                        aria-label={'Select all: ' + title}
                        checked={
                            ticked === ids.length
                                ? true
                                : ticked > 0 && 'indeterminate'
                        }
                        onCheckedChange={(on) =>
                            props.onSelect(ids, on === true)
                        }
                    />
                )}
                <h2 className="col-span-2 col-start-2 flex items-center gap-2 text-sm font-semibold">
                    <span
                        aria-hidden
                        className={'size-2 rounded-full ' + dot}
                    />
                    {title}
                    <span className="rounded-full bg-muted px-2 text-xs font-medium">
                        {blocks.length}
                    </span>
                </h2>
            </div>
            <ul className="divide-y overflow-hidden rounded-xl border bg-card shadow-xs">
                {blocks.map((block) => (
                    <Row key={block.id} block={block} {...props} />
                ))}
            </ul>
        </section>
    );
}

function Row({
    block,
    today,
    reasons,
    editable,
    selected,
    onSelect,
    onEdit,
    onFinish,
}: Omit<Props, 'blocks'> & { block: Block }) {
    const upcoming = block.state === 'upcoming';
    const Icon = reasonIcons[block.reason as App.Enums.Rooms.RoomBlockReason];
    const unit =
        ' block for room ' +
        block.room_number +
        (block.bed_label ? ', bed ' + block.bed_label : '');
    const action = upcoming ? 'Cancel' : 'End';
    return (
        <li
            className={
                'flex flex-wrap gap-x-3 gap-y-2 px-4 py-3 hover:bg-muted/40 has-data-[state=checked]:bg-primary/5 ' +
                columns
            }
        >
            {editable ? (
                <Checkbox
                    className="mt-1 @2xl:mt-0"
                    aria-label={'Select' + unit}
                    checked={selected.has(block.id)}
                    onCheckedChange={(on) => onSelect([block.id], on === true)}
                />
            ) : (
                <span />
            )}
            <div className="min-w-0 flex-1 wrap-anywhere">
                <p className="text-lg leading-6 font-semibold tabular-nums">
                    {block.room_number}
                    {block.bed_label && ' · ' + block.bed_label}
                </p>
                <p className="truncate text-xs text-muted-foreground">
                    {block.room_type_name}
                </p>
            </div>
            <div className="order-last flex min-w-0 basis-full gap-2.5 @2xl:order-none">
                <Icon
                    aria-hidden
                    className="mt-0.5 size-4 shrink-0 text-muted-foreground"
                />
                <div className="min-w-0 wrap-anywhere">
                    <p className="text-sm font-medium">
                        {reasons.find((r) => r.value === block.reason)?.label}
                    </p>
                    {block.notes && (
                        <p className="line-clamp-2 text-xs text-muted-foreground">
                            {block.notes}
                        </p>
                    )}
                </div>
            </div>
            <div className="order-last min-w-0 basis-full @2xl:order-none">
                <BlockDuration block={block} today={today} />
            </div>
            {editable && (
                <div className="flex justify-end gap-1">
                    <Hint label="Edit">
                        <Button
                            size="icon"
                            variant="ghost"
                            className="size-8"
                            aria-label={'Edit' + unit}
                            onClick={() => onEdit(block)}
                        >
                            <Pencil />
                        </Button>
                    </Hint>
                    <Hint label={action + ' block'}>
                        <Button
                            size="icon"
                            variant="ghost"
                            className="size-8"
                            aria-label={action + unit}
                            onClick={() => onFinish(block)}
                        >
                            {upcoming ? <X /> : <LockOpen />}
                        </Button>
                    </Hint>
                </div>
            )}
        </li>
    );
}
