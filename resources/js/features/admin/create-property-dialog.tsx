import { Plus } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/app/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { store } from '@/routes/admin/properties';

type Option = { value: string; label: string };

export function CreatePropertyDialog({ types }: { types: Option[] }) {
    const [open, setOpen] = useState(false);
    const form = useRefusableForm({
        name: '',
        type: types[0]?.value ?? 'hotel',
        owner_email: '',
        country_code: 'MY',
    });

    function submit(e: React.FormEvent) {
        e.preventDefault();
        form.send(store(), () => {
            form.reset();
            setOpen(false);
        });
    }

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button className="h-10 rounded-lg">
                    <Plus /> Add property
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Create property</DialogTitle>
                    <DialogDescription>
                        Creates a new property in onboarding status and emails
                        an invitation to the first owner.
                    </DialogDescription>
                </DialogHeader>
                <form className="grid gap-4" onSubmit={submit}>
                    <div className="grid gap-1.5">
                        <Label htmlFor="create-property-name">
                            Property name
                        </Label>
                        <Input
                            id="create-property-name"
                            value={form.data.name}
                            onChange={(e) =>
                                form.setData('name', e.target.value)
                            }
                            maxLength={150}
                            required
                        />
                        <InputError message={form.errors.name} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="create-property-type">
                            Property type
                        </Label>
                        <select
                            id="create-property-type"
                            className="rounded-md border bg-background px-3 py-2 text-sm"
                            value={form.data.type}
                            onChange={(e) =>
                                form.setData('type', e.target.value)
                            }
                        >
                            {types.map((t) => (
                                <option key={t.value} value={t.value}>
                                    {t.label}
                                </option>
                            ))}
                        </select>
                        <InputError message={form.errors.type} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="create-property-owner">
                            Owner email
                        </Label>
                        <Input
                            id="create-property-owner"
                            type="email"
                            value={form.data.owner_email}
                            onChange={(e) =>
                                form.setData('owner_email', e.target.value)
                            }
                            required
                        />
                        <InputError message={form.errors.owner_email} />
                    </div>
                    <div className="grid gap-1.5">
                        <Label htmlFor="create-property-country">
                            Country code (ISO-2)
                        </Label>
                        <Input
                            id="create-property-country"
                            value={form.data.country_code}
                            onChange={(e) =>
                                form.setData(
                                    'country_code',
                                    e.target.value.toUpperCase(),
                                )
                            }
                            maxLength={2}
                            minLength={2}
                            required
                        />
                        <InputError message={form.errors.country_code} />
                    </div>
                    <InputError role="alert" message={form.refusal} />
                    <DialogFooter>
                        <Button
                            type="button"
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Cancel
                        </Button>
                        <Button type="submit" disabled={form.processing}>
                            {form.processing
                                ? 'Creating…'
                                : 'Create and invite owner'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
