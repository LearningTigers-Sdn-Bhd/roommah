import { Mail, Send, UserPlus, UserRound } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/app/input-error';
import {
    AlertDialog,
    AlertDialogAction,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { PartnerField } from '@/features/admin/partner-field';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { store } from '@/routes/admin/admins';

export function InviteAdmin() {
    const [open, setOpen] = useState(false);
    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button>
                    <UserPlus /> Invite administrator
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader icon={<UserPlus />}>
                    <DialogTitle>Invite administrator</DialogTitle>
                    <DialogDescription>
                        Administrators can manage every property and change
                        platform settings. Use an email not already registered
                        with Roommah.
                    </DialogDescription>
                </DialogHeader>
                <InviteForm close={() => setOpen(false)} />
            </DialogContent>
        </Dialog>
    );
}

function InviteForm({ close }: { close: () => void }) {
    const [review, setReview] = useState(false);
    const form = useRefusableForm({ name: '', email: '' });
    return (
        <>
            <form
                className="grid gap-4"
                onSubmit={(event) => {
                    event.preventDefault();
                    setReview(true);
                }}
            >
                <PartnerField
                    id="admin-name"
                    label="Full name"
                    icon={UserRound}
                    maxLength={255}
                    value={form.data.name}
                    onChange={(event) =>
                        form.setData('name', event.target.value)
                    }
                    disabled={form.processing}
                    error={form.errors.name}
                />
                <PartnerField
                    id="admin-email"
                    label="Email address"
                    icon={Mail}
                    type="email"
                    maxLength={255}
                    value={form.data.email}
                    onChange={(event) =>
                        form.setData('email', event.target.value)
                    }
                    disabled={form.processing}
                    error={form.errors.email}
                />
                <InputError role="alert" message={form.refusal} />
                <DialogFooter>
                    <DialogClose asChild>
                        <Button
                            type="button"
                            variant="outline"
                            disabled={form.processing}
                        >
                            Cancel
                        </Button>
                    </DialogClose>
                    <Button
                        type="submit"
                        disabled={
                            form.processing ||
                            !form.data.name.trim() ||
                            !form.data.email.trim()
                        }
                    >
                        {form.processing ? 'Sending…' : 'Review invitation'}
                    </Button>
                </DialogFooter>
            </form>
            <AlertDialog open={review} onOpenChange={setReview}>
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            Grant platform access to {form.data.name}?
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            Roommah will send a password setup link to{' '}
                            {form.data.email}. This grants administrator access
                            to every property.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Back</AlertDialogCancel>
                        <AlertDialogAction
                            disabled={form.processing}
                            onClick={() => form.send(store(), close)}
                        >
                            <Send /> Send invitation
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </>
    );
}
