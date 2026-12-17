import { Handshake } from 'lucide-react';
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
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { invite } from '@/routes/admin/partners';

export function InvitePartnerDialog({
    open,
    onOpenChange,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    return (
        <Dialog open={open} onOpenChange={onOpenChange}>
            <DialogContent>
                <DialogHeader icon={<Handshake />}>
                    <DialogTitle>Invite partner</DialogTitle>
                    <DialogDescription>
                        They receive an email link to set up their partner
                        account.
                    </DialogDescription>
                </DialogHeader>
                <InviteForm close={() => onOpenChange(false)} />
            </DialogContent>
        </Dialog>
    );
}

function InviteForm({ close }: { close: () => void }) {
    const form = useRefusableForm({ name: '', email: '' });

    return (
        <form
            className="grid gap-4"
            onSubmit={(event) => {
                event.preventDefault();
                form.send(invite(), close);
            }}
        >
            {(
                [
                    { field: 'name', label: 'Partner name', type: 'text' },
                    { field: 'email', label: 'Email', type: 'email' },
                ] as const
            ).map(({ field, label, type }) => (
                <div key={field} className="grid gap-1.5">
                    <Label htmlFor={`partner-${field}`}>{label}</Label>
                    <Input
                        id={`partner-${field}`}
                        type={type}
                        value={form.data[field]}
                        onChange={(event) =>
                            form.setData(field, event.target.value)
                        }
                        disabled={form.processing}
                        required
                    />
                    <InputError message={form.errors[field]} />
                </div>
            ))}
            <InputError role="alert" message={form.refusal} />
            <DialogFooter>
                <Button type="button" variant="outline" onClick={close}>
                    Cancel
                </Button>
                <Button type="submit" disabled={form.processing}>
                    {form.processing ? 'Inviting…' : 'Send invite'}
                </Button>
            </DialogFooter>
        </form>
    );
}
