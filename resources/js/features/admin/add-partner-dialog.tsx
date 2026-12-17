import { KeyRound } from 'lucide-react';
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
            <DialogContent>
                <DialogHeader icon={<KeyRound />}>
                    <DialogTitle>Add partner</DialogTitle>
                    <DialogDescription>
                        No email is sent now. You get a sign-in message to pass
                        on, shown once. At first sign-in they enter a code sent
                        to their email and set their own password.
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
            {(
                [
                    ['partner_name', 'Partner name', 'text'],
                    ['name', 'User name', 'text'],
                    ['email', 'Email', 'email'],
                ] as const
            ).map(([field, label, type]) => (
                <div key={field} className="grid gap-1.5">
                    <Label htmlFor={`add-${field}`}>{label}</Label>
                    <Input
                        id={`add-${field}`}
                        type={type}
                        autoComplete="off"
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
