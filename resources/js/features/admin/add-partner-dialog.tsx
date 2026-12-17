import {
    Building2,
    KeyRound,
    Mail,
    ShieldCheck,
    UserRound,
} from 'lucide-react';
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
import { signInMessage } from '@/features/admin/sign-in-message-dialog';
import { useJsonForm } from '@/hooks/use-json-form';
import { store } from '@/routes/admin/partners';

type Props = {
    open: boolean;
    onClose: () => void;
    onAdded: (message: string) => void;
};

export function AddPartnerDialog({ open, onClose, onAdded }: Props) {
    return (
        <Dialog open={open} onOpenChange={(next) => !next && onClose()}>
            <DialogContent className="sm:max-w-[560px]">
                <DialogHeader icon={<KeyRound />}>
                    <DialogTitle>Add partner</DialogTitle>
                    <DialogDescription>
                        Create the account now and pass on the sign-in details.
                    </DialogDescription>
                </DialogHeader>
                <AddForm onClose={onClose} onAdded={onAdded} />
            </DialogContent>
        </Dialog>
    );
}

function AddForm({ onClose, onAdded }: Omit<Props, 'open'>) {
    const form = useJsonForm({ partner_name: '', name: '', email: '' });

    return (
        <form
            className="grid gap-4"
            onSubmit={(event) => {
                event.preventDefault();
                form.send(store(), (body) => {
                    onClose();
                    onAdded(signInMessage(body));
                });
            }}
        >
            <PartnerField
                id="add-partner"
                label="Partner name"
                icon={Building2}
                placeholder="e.g. Andaman Stays"
                value={form.data.partner_name}
                onChange={(event) =>
                    form.setData('partner_name', event.target.value)
                }
                disabled={form.processing}
                error={form.errors.partner_name}
            />
            <section className="grid gap-3 border-t pt-4">
                <h3 className="text-sm font-semibold">Sign-in account</h3>
                <div className="grid gap-3 sm:grid-cols-2">
                    <PartnerField
                        id="add-name"
                        label="User name"
                        icon={UserRound}
                        placeholder="e.g. Aina Rahman"
                        value={form.data.name}
                        onChange={(event) =>
                            form.setData('name', event.target.value)
                        }
                        disabled={form.processing}
                        error={form.errors.name}
                    />
                    <PartnerField
                        id="add-email"
                        label="Email"
                        icon={Mail}
                        type="email"
                        placeholder="e.g. aina@andaman.com"
                        value={form.data.email}
                        onChange={(event) =>
                            form.setData('email', event.target.value)
                        }
                        disabled={form.processing}
                        error={form.errors.email}
                    />
                </div>
                <p className="flex gap-2 rounded-lg bg-muted/60 p-3 text-xs leading-5 text-muted-foreground">
                    <ShieldCheck className="mt-0.5 size-4 shrink-0 text-primary" />
                    The password is shown once, after you add them. At first
                    sign-in they enter a code sent to this email and set their
                    own password within 72 hours.
                </p>
            </section>
            <InputError role="alert" message={form.refusal} />
            <DialogFooter>
                <Button type="button" variant="outline" onClick={onClose}>
                    Cancel
                </Button>
                <Button type="submit" disabled={form.processing}>
                    {form.processing ? 'Adding…' : 'Add partner'}
                </Button>
            </DialogFooter>
        </form>
    );
}
