import { Head, useForm, usePage } from '@inertiajs/react';
import InputError from '@/components/app/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';
import { accept } from '@/routes/owner/invitations';

type Props = {
    email: string;
    propertyName: string;
    ownerName: string;
};

export default function OwnerAcceptInvitation({
    email,
    propertyName,
    ownerName,
}: Props) {
    const token = usePage().url.split('/').pop()?.split('?')[0] ?? '';
    const form = useForm({
        name: ownerName,
        password: '',
        password_confirmation: '',
    });

    function submit(e: React.FormEvent) {
        e.preventDefault();
        form.submit(accept(token));
    }

    return (
        <AuthLayout
            title={`Join ${propertyName}`}
            description={`Set up your owner portal login for ${email}.`}
        >
            <Head title="Accept owner invitation" />
            <form onSubmit={submit} className="grid gap-4">
                <div className="grid gap-1.5">
                    <Label htmlFor="owner-name">Full name</Label>
                    <Input
                        id="owner-name"
                        value={form.data.name}
                        onChange={(e) => form.setData('name', e.target.value)}
                        required
                    />
                    <InputError message={form.errors.name} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="owner-password">Password</Label>
                    <Input
                        id="owner-password"
                        type="password"
                        value={form.data.password}
                        onChange={(e) =>
                            form.setData('password', e.target.value)
                        }
                        required
                    />
                    <InputError message={form.errors.password} />
                </div>
                <div className="grid gap-1.5">
                    <Label htmlFor="owner-password-confirmation">
                        Confirm password
                    </Label>
                    <Input
                        id="owner-password-confirmation"
                        type="password"
                        value={form.data.password_confirmation}
                        onChange={(e) =>
                            form.setData(
                                'password_confirmation',
                                e.target.value,
                            )
                        }
                        required
                    />
                    <InputError message={form.errors.password_confirmation} />
                </div>
                <Button type="submit" disabled={form.processing}>
                    {form.processing ? 'Activating…' : 'Activate owner account'}
                </Button>
            </form>
        </AuthLayout>
    );
}
