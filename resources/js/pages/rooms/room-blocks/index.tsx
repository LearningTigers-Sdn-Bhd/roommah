import { Ban, Layers, Plus, Tag } from 'lucide-react';
import { useState } from 'react';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { FilterSelect } from '@/components/app/filter-select';
import { Input } from '@/components/ui/input';
import { Button } from '@/components/ui/button';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import {
    FinishRoomBlock,
    type BlockStatuses,
} from '@/features/rooms/finish-room-block';
import {
    RoomBlockForm,
    type BlockOptions,
} from '@/features/rooms/room-block-form';
import { RoomBlockBoard } from '@/features/rooms/room-block-board';
import { BlockBulkBar } from '@/features/rooms/block-bulk-bar';
import {
    BlockHistory,
    type HistoryFilters,
} from '@/features/rooms/block-history';
import { RoomPage } from '@/features/rooms/room-page';
import { useRoomAccess } from '@/features/rooms/use-room-access';

type Block = App.Data.Rooms.RoomBlockData;
type Props = BlockOptions & {
    openBlocks: Block[];
    pastBlocks: Block[];
    pastPagination: { current_page: number; last_page: number };
    historyFilters: HistoryFilters;
    maxBulk: number;
    statuses: BlockStatuses;
    roomGroups: App.Data.Rooms.RoomGroupData[];
};
type Dialog =
    | { mode: 'edit'; block?: Block }
    | { mode: 'finish'; blocks: Block[] };
export default function RoomBlocks({
    openBlocks,
    pastBlocks,
    pastPagination,
    historyFilters,
    maxBulk,
    rooms,
    reasons,
    today,
    statuses,
    maxNights,
    roomGroups,
}: Props) {
    const { property, block: editable } = useRoomAccess();
    const [dialog, setDialog] = useState<Dialog | null>(null);
    const [tab, setTab] = useState(
        Object.values(historyFilters).some(Boolean) ||
            pastPagination.current_page > 1
            ? 'past'
            : 'open',
    );
    const [selected, setSelected] = useState<Set<number>>(new Set());
    const [search, setSearch] = useState(historyFilters.search);
    const [reason, setReason] = useState(historyFilters.reason);
    const [group, setGroup] = useState(historyFilters.group);
    const close = () => setDialog(null);
    if (!property) return null;

    const term = search.trim().toLowerCase();
    const filtered = !!(term || reason || group);
    const matches = (block: Block) =>
        (!reason || block.reason === reason) &&
        (!group || String(block.room_group_id) === group) &&
        (!term ||
            [
                block.room_number,
                block.bed_label,
                block.room_type_name,
                block.notes,
            ].some((value) => value?.toLowerCase().includes(term)));
    const shownOpen = openBlocks.filter(matches);
    // Only shown blocks count, so a filter can never hide what a bulk action will change.
    const ticked = shownOpen.filter((block) => selected.has(block.id));
    const select = (ids: number[], on: boolean) =>
        setSelected((previous) => {
            const next = new Set(previous);
            ids.forEach((id) => (on ? next.add(id) : next.delete(id)));
            return next;
        });
    const clearFilters = () => {
        setSearch('');
        setReason('');
        setGroup('');
    };
    const noMatches = filtered ? (
        <EmptyState title="No blocks match your filters">
            <Button variant="outline" onClick={clearFilters}>
                Clear filters
            </Button>
        </EmptyState>
    ) : undefined;
    return (
        <RoomPage
            title="Room blocks"
            description={
                <>
                    Take rooms or beds out of service for specific nights.
                    Business date: <DateText value={today} />.
                </>
            }
            actions={
                editable && (
                    <Button
                        disabled={!rooms.length}
                        onClick={() => setDialog({ mode: 'edit' })}
                    >
                        <Plus />
                        Create block
                    </Button>
                )
            }
        >
            {editable && !rooms.length && (
                <p className="text-sm text-muted-foreground" role="status">
                    An active room is required to create a block.
                </p>
            )}
            <Tabs value={tab} onValueChange={setTab} className="min-w-0 gap-4">
                <TabsList>
                    <TabsTrigger value="open">
                        Open ({openBlocks.length})
                    </TabsTrigger>
                    <TabsTrigger value="past">History</TabsTrigger>
                </TabsList>
                <div className="@container flex flex-wrap items-center gap-2">
                    <Input
                        type="search"
                        aria-label="Search blocks"
                        placeholder="Search room, bed, type or notes"
                        value={search}
                        onChange={(event) => setSearch(event.target.value)}
                        className="min-w-52 flex-1"
                    />
                    <div className="w-full sm:w-52">
                        <FilterSelect
                            label="Reason"
                            icon={Tag}
                            value={reason}
                            onChange={setReason}
                        >
                            <option value="">All reasons</option>
                            {reasons.map((item) => (
                                <option key={item.value} value={item.value}>
                                    {item.label}
                                </option>
                            ))}
                        </FilterSelect>
                    </div>
                    {roomGroups.length > 0 && (
                        <div className="w-full sm:w-52">
                            <FilterSelect
                                label="Room group"
                                icon={Layers}
                                value={group}
                                onChange={setGroup}
                            >
                                <option value="">All room groups</option>
                                {roomGroups.map((item) => (
                                    <option key={item.id} value={item.id}>
                                        {item.name}
                                    </option>
                                ))}
                            </FilterSelect>
                        </div>
                    )}
                </div>
                <TabsContent value="open" className="min-w-0 space-y-3">
                    <BlockBulkBar
                        ticked={ticked}
                        max={maxBulk}
                        onClear={() => setSelected(new Set())}
                        onFinish={(blocks) =>
                            setDialog({ mode: 'finish', blocks })
                        }
                    />
                    {shownOpen.length ? (
                        <RoomBlockBoard
                            blocks={shownOpen}
                            reasons={reasons}
                            today={today}
                            editable={editable}
                            selected={selected}
                            onSelect={select}
                            onEdit={(block) =>
                                setDialog({ mode: 'edit', block })
                            }
                            onFinish={(block) =>
                                setDialog({ mode: 'finish', blocks: [block] })
                            }
                        />
                    ) : (
                        (noMatches ?? (
                            <EmptyState
                                icon={Ban}
                                title="No current or upcoming blocks"
                                description="Block a room when it cannot be sold, for example during repairs."
                            />
                        ))
                    )}
                </TabsContent>
                <TabsContent value="past" className="min-w-0">
                    <BlockHistory
                        property={property}
                        blocks={pastBlocks}
                        pagination={pastPagination}
                        applied={historyFilters}
                        filters={{ search, reason, group }}
                        reasons={reasons}
                        empty={noMatches}
                    />
                </TabsContent>
            </Tabs>
            {editable && dialog?.mode === 'edit' && (
                <RoomBlockForm
                    property={property}
                    block={dialog.block}
                    rooms={rooms}
                    roomGroups={roomGroups}
                    reasons={reasons}
                    today={today}
                    maxNights={maxNights}
                    onClose={close}
                    onSaved={() => {
                        setTab('open');
                        close();
                    }}
                />
            )}
            {editable && dialog?.mode === 'finish' && (
                <FinishRoomBlock
                    property={property}
                    blocks={dialog.blocks}
                    statuses={statuses}
                    onClose={() => {
                        setSelected(new Set());
                        close();
                    }}
                />
            )}
        </RoomPage>
    );
}
