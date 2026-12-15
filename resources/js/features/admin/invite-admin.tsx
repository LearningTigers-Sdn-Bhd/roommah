import { useForm } from '@inertiajs/react';
import { ConfirmButton } from '@/components/app/confirm-button';
import InputError from '@/components/app/input-error';
import { Input } from '@/components/ui/input';
import { store } from '@/routes/admin/admins';
import type { FlashToast } from '@/types/ui';
export function InviteAdmin() {
    const form = useForm({ name: '', email: '' });
    return (
        <form
            className="grid items-start gap-3 rounded-xl border p-4 text-sm sm:grid-cols-[1fr_1fr_auto]"
            onSubmit={(e) => e.preventDefault()}
        >
            {(['name', 'email'] as const).map((field) => (
                <label key={field} className="grid gap-2">
                    {field === 'name' ? 'Full name' : 'Email address'}
                    <Input
                        type={field === 'email' ? 'email' : 'text'}
                        maxLength={255}
                        required
                        value={form.data[field]}
                        onChange={(e) => form.setData(field, e.target.value)}
                    />
                    <InputError message={form.errors[field]} />
                </label>
            ))}
            <ConfirmButton
                className="sm:mt-7"
                disabled={
                    form.processing ||
                    !form.data.name.trim() ||
                    !form.data.email.trim()
                }
                title="Grant platform access?"
                description={
                    'Send a password setup link to ' +
                    form.data.email +
                    ' with access to every property.'
                }
                confirmLabel="Send invitation"
                onConfirm={() =>
                    form.submit(store(), {
                        onSuccess: (page) => {
                            if (
                                (page.flash.toast as FlashToast | undefined)
                                    ?.type === 'success'
                            )
                                form.reset();
                        },
                    })
                }
            >
                Invite administrator
            </ConfirmButton>
        </form>
    );
}
