import { Building2, Handshake, Mail, Send } from 'lucide-react';
import { PartnerField } from '@/features/admin/partner-field';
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
            <PartnerField
                id="partner-name"
                label="Partner name"
                icon={Building2}
                placeholder="e.g. Andaman Stays"
                value={form.data.name}
                onChange={(event) => form.setData('name', event.target.value)}
                disabled={form.processing}
                error={form.errors.name}
            />
            <PartnerField
                id="partner-email"
                label="Email"
                icon={Mail}
                type="email"
                placeholder="e.g. ops@andamanstays.com"
                value={form.data.email}
                onChange={(event) => form.setData('email', event.target.value)}
                disabled={form.processing}
                error={form.errors.email}
            />
            <InputError role="alert" message={form.refusal} />
            <DialogFooter>
                <Button type="button" variant="outline" onClick={close}>
                    Cancel
                </Button>
                <Button type="submit" disabled={form.processing}>
                    <Send />
                    {form.processing ? 'Inviting…' : 'Send invite'}
                </Button>
            </DialogFooter>
        </form>
    );
}
