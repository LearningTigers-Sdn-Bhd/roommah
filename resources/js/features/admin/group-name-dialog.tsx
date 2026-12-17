import { Layers } from 'lucide-react';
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
import { store, update } from '@/routes/admin/property-groups';

type Group = { id: number; name: string };
type Props = {
    open: boolean;
    onClose: () => void;
    /** Renames this group. Without it, a new one is created. */
    group?: Group;
};

export function GroupNameDialog({ open, onClose, group }: Props) {
    return (
        <Dialog open={open} onOpenChange={(next) => !next && onClose()}>
            <DialogContent>
                <DialogHeader icon={<Layers />}>
                    <DialogTitle>
                        {group ? 'Rename group' : 'Create group'}
                    </DialogTitle>
                    <DialogDescription>
                        Properties in a group share reporting and can share
                        staff.
                    </DialogDescription>
                </DialogHeader>
                <NameForm group={group} onClose={onClose} />
            </DialogContent>
        </Dialog>
    );
}

function NameForm({ group, onClose }: Omit<Props, 'open'>) {
    const form = useRefusableForm({ name: group?.name ?? '' });

    return (
        <form
            className="grid gap-4"
            onSubmit={(event) => {
                event.preventDefault();
                form.send(group ? update(group.id) : store(), onClose);
            }}
        >
            <IconField
                id="group-name"
                label="Group name"
                icon={Layers}
                placeholder="e.g. East Coast Resorts"
                value={form.data.name}
                onChange={(event) => form.setData('name', event.target.value)}
                disabled={form.processing}
                error={form.errors.name}
            />
            <InputError role="alert" message={form.refusal} />
            <DialogFooter>
                <Button type="button" variant="outline" onClick={onClose}>
                    Cancel
                </Button>
                <Button type="submit" disabled={form.processing}>
                    {form.processing
                        ? 'Saving…'
                        : group
                          ? 'Save name'
                          : 'Create group'}
                </Button>
            </DialogFooter>
        </form>
    );
}
