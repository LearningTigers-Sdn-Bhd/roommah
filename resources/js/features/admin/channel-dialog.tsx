import { Cable, Network } from 'lucide-react';
import InputError from '@/components/app/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { PartnerField as IconField } from '@/features/admin/partner-field';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { store, update } from '@/routes/admin/channels';

type Channel = { id: number; name: string; channexCode: string | null };
type Props = {
    open: boolean;
    onClose: () => void;
    /** Edits this channel. Without it, a new one is added. */
    channel?: Channel;
};

export function ChannelDialog({ open, onClose, channel }: Props) {
    return (
        <Dialog open={open} onOpenChange={(next) => !next && onClose()}>
            <DialogContent>
                <DialogHeader icon={<Network />}>
                    <DialogTitle>
                        {channel ? 'Edit channel' : 'Add channel'}
                    </DialogTitle>
                    <DialogDescription>
                        An online travel agency that properties can connect to.
                    </DialogDescription>
                </DialogHeader>
                <ChannelForm channel={channel} onClose={onClose} />
            </DialogContent>
        </Dialog>
    );
}

function ChannelForm({ channel, onClose }: Omit<Props, 'open'>) {
    const form = useRefusableForm({
        name: channel?.name ?? '',
        channex_code: channel?.channexCode ?? '',
    });

    return (
        <form
            className="grid gap-4"
            onSubmit={(event) => {
                event.preventDefault();
                form.send(channel ? update(channel.id) : store(), onClose);
            }}
        >
            <IconField
                id="channel-name"
                label="Channel name"
                icon={Network}
                placeholder="e.g. Booking.com"
                value={form.data.name}
                onChange={(event) => form.setData('name', event.target.value)}
                disabled={form.processing}
                error={form.errors.name}
                required
            />
            <IconField
                id="channel-code"
                label="Channex code (optional)"
                required={false}
                icon={Cable}
                placeholder="e.g. BookingCom"
                value={form.data.channex_code}
                onChange={(event) =>
                    form.setData('channex_code', event.target.value)
                }
                disabled={form.processing}
                error={form.errors.channex_code}
            />
            <InputError role="alert" message={form.refusal} />
            <DialogFooter>
                <Button type="button" variant="outline" onClick={onClose}>
                    Cancel
                </Button>
                <Button type="submit" disabled={form.processing}>
                    {form.processing
                        ? 'Saving…'
                        : channel
                          ? 'Save channel'
                          : 'Add channel'}
                </Button>
            </DialogFooter>
        </form>
    );
}
