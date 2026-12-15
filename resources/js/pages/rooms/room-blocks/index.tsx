import { Plus } from 'lucide-react';
import { useState } from 'react';
import { DateText } from '@/components/app/date-text';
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
import { RoomBlockTable } from '@/features/rooms/room-block-table';
import { RoomPage } from '@/features/rooms/room-page';
import { useRoomAccess } from '@/features/rooms/use-room-access';

type Block = App.Data.Rooms.RoomBlockData;
type Props = BlockOptions & {
    openBlocks: Block[];
    pastBlocks: Block[];
    statuses: BlockStatuses;
};
type Dialog =
    | { mode: 'edit'; block?: Block }
    | { mode: 'finish'; block: Block };
export default function RoomBlocks({
    openBlocks,
    pastBlocks,
    rooms,
    reasons,
    today,
    statuses,
    maxNights,
}: Props) {
    const { property, block: editable } = useRoomAccess();
    const [dialog, setDialog] = useState<Dialog | null>(null);
    const [tab, setTab] = useState('open');
    const close = () => setDialog(null);
    if (!property) return null;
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
                <TabsContent value="open" className="min-w-0">
                    <RoomBlockTable
                        blocks={openBlocks}
                        reasons={reasons}
                        editable={editable}
                        onEdit={(block) => setDialog({ mode: 'edit', block })}
                        onFinish={(block) =>
                            setDialog({ mode: 'finish', block })
                        }
                    />
                </TabsContent>
                <TabsContent value="past" className="min-w-0 space-y-3">
                    <p className="text-sm text-muted-foreground">
                        Up to 50 recent past or ended blocks.
                    </p>
                    <RoomBlockTable
                        blocks={pastBlocks}
                        reasons={reasons}
                        history
                    />
                </TabsContent>
            </Tabs>
            {editable && dialog?.mode === 'edit' && (
                <RoomBlockForm
                    property={property}
                    block={dialog.block}
                    rooms={rooms}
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
                    block={dialog.block}
                    statuses={statuses}
                    onClose={close}
                />
            )}
        </RoomPage>
    );
}
