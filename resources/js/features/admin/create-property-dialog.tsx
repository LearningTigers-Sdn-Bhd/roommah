import { ChoiceSelect } from '@/components/app/choice-select';
import { Combobox } from '@/components/ui/combobox';
import PasswordInput from '@/components/password-input';
import {
    Building2,
    Mail,
    KeyRound,
    Plus,
    UserRound,
    Users,
} from 'lucide-react';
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

function countryOptions(codes: string[]) {
    const names = new Intl.DisplayNames(['en'], { type: 'region' });
    return codes
        .map((value) => ({ value, label: names.of(value) ?? value }))
        .sort((a, b) => a.label.localeCompare(b.label, 'en'))
        .map(({ value, label }) => ({
            value,
            label:
                String.fromCodePoint(
                    ...Array.from(value, (c) => 127397 + c.charCodeAt(0)),
                ) +
                ' ' +
                label,
        }));
}

type Props = { types: Option[]; countryCodes: string[] };
export function CreatePropertyDialog(props: Props) {
    const [open, setOpen] = useState(false);
    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>
                <Button className="h-10 rounded-lg">
                    <Plus />
                    Add property
                </Button>
            </DialogTrigger>
            <DialogContent className="sm:max-w-[580px]">
                <DialogHeader icon={<Building2 />}>
                    <DialogTitle>Create property</DialogTitle>
                    <DialogDescription>
                        Add the property and set up its first owner.
                    </DialogDescription>
                </DialogHeader>
                <CreateForm {...props} close={() => setOpen(false)} />
            </DialogContent>
        </Dialog>
    );
}

function CreateForm({
    types,
    countryCodes,
    close,
}: Props & { close: () => void }) {
    const [countries] = useState(() => countryOptions(countryCodes));
    const form = useRefusableForm({
        name: '',
        type: '',
        country_code: 'MY',
        unit_owners: false,
        setup_method: 'invite',
        password: '',
        password_confirmation: '',
        owner_name: '',
        owner_email: '',
    });
    const { data, setData, errors } = form;
    const direct = data.setup_method === 'password';
    return (
        <form
            className="grid min-w-0 grid-cols-1 gap-3 sm:gap-4"
            onSubmit={(event) => {
                event.preventDefault();
                form.send(store(), close);
            }}
        >
            <div className="grid gap-1.5">
                <Label htmlFor="create-property-name">Property name</Label>
                <Input
                    id="create-property-name"
                    placeholder="e.g. Hillside Homestay"
                    value={data.name}
                    onChange={(e) => setData('name', e.target.value)}
                    maxLength={150}
                    required
                />
                <InputError message={errors.name} />
            </div>
            <div className="grid min-w-0 grid-cols-1 gap-3 min-[360px]:grid-cols-2">
                <div className="grid min-w-0 grid-cols-1 content-start gap-1.5">
                    <ChoiceSelect
                        label="Property type"
                        placeholder="Select a type"
                        options={types}
                        value={data.type}
                        onChange={(v) => setData('type', v)}
                        className="rounded-lg"
                    />
                    <InputError message={errors.type} />
                </div>
                <div className="grid min-w-0 content-start gap-1.5">
                    <span className="text-sm font-medium">Country</span>
                    <div className="grid min-w-0 grid-cols-1 [&>button]:h-10 [&>button]:font-normal max-sm:[&>button]:gap-1 max-sm:[&>button]:px-2">
                        <Combobox
                            label="Country"
                            placeholder="Search countries"
                            options={countries}
                            value={data.country_code}
                            onValueChange={(v) => setData('country_code', v)}
                        />
                    </div>
                    <InputError message={errors.country_code} />
                </div>
                {data.country_code !== 'MY' && (
                    <p className="text-xs text-muted-foreground min-[360px]:col-span-2">
                        Check the currency and time zone before going live. New
                        properties start with MYR and Kuala Lumpur time.
                    </p>
                )}
            </div>
            <fieldset className="grid min-w-0 gap-2">
                <legend className="mb-2 text-sm font-medium">
                    Who owns the units?
                </legend>
                <div className="grid grid-cols-2 gap-2">
                    {[false, true].map((multiple) => {
                        const Icon = multiple ? Users : UserRound;
                        return (
                            <label
                                key={String(multiple)}
                                className="flex cursor-pointer items-center gap-2 rounded-lg border px-3 py-2.5 text-xs font-medium transition-colors has-checked:border-primary has-checked:bg-primary/5 has-checked:text-primary has-focus-visible:ring-2 has-focus-visible:ring-ring sm:text-sm"
                            >
                                <Icon className="hidden size-4 sm:block" />
                                {multiple ? 'Multiple owners' : 'One owner'}
                                <input
                                    type="radio"
                                    name="ownership"
                                    className="ml-auto size-4 shrink-0 accent-primary"
                                    checked={multiple === data.unit_owners}
                                    onChange={() =>
                                        setData('unit_owners', multiple)
                                    }
                                />
                            </label>
                        );
                    })}
                </div>
                <p className="text-xs leading-5 text-muted-foreground">
                    {data.unit_owners
                        ? 'Unit owners will be enabled. Add individual owners and their units after setup.'
                        : 'Choose multiple owners if different people own individual rooms or villas.'}
                </p>
                <InputError message={errors.unit_owners} />
            </fieldset>
            <section className="grid gap-3 border-t pt-4">
                <h3 className="flex items-center gap-2 text-sm font-semibold">
                    <UserRound className="size-4 text-primary" />
                    Owner account
                </h3>
                <fieldset className="min-w-0">
                    <legend className="sr-only">Account setup</legend>
                    <div className="grid grid-cols-2 gap-1 rounded-xl bg-muted p-1">
                        {(['invite', 'password'] as const).map((method) => {
                            const Icon = method === 'invite' ? Mail : KeyRound;
                            return (
                                <label
                                    key={method}
                                    className="relative flex cursor-pointer items-center justify-center gap-2 rounded-lg px-2 py-2 text-center text-xs font-medium text-muted-foreground has-checked:bg-background has-checked:text-primary has-checked:shadow-sm has-focus-visible:ring-2 has-focus-visible:ring-ring sm:text-sm"
                                >
                                    <input
                                        type="radio"
                                        name="setup_method"
                                        className="sr-only"
                                        value={method}
                                        checked={data.setup_method === method}
                                        onChange={() => {
                                            form.clearErrors(
                                                'password',
                                                'password_confirmation',
                                                'owner_name',
                                                'setup_method',
                                            );
                                            setData({
                                                ...data,
                                                setup_method: method,
                                                owner_name: '',
                                                password: '',
                                                password_confirmation: '',
                                            });
                                        }}
                                    />
                                    <Icon className="hidden size-4 sm:block" />
                                    {method === 'invite'
                                        ? 'Email setup link'
                                        : 'Set initial password'}
                                </label>
                            );
                        })}
                    </div>
                </fieldset>
                <InputError message={errors.setup_method} />
                <div
                    className={
                        direct ? 'grid gap-3 sm:grid-cols-2' : 'grid gap-3'
                    }
                >
                    {direct && (
                        <label className="grid content-start gap-1.5 text-sm font-medium">
                            Owner name
                            <Input
                                value={data.owner_name}
                                onChange={(e) =>
                                    setData('owner_name', e.target.value)
                                }
                                maxLength={100}
                                required
                                placeholder="Full name"
                            />
                            <InputError message={errors.owner_name} />
                        </label>
                    )}
                    <label className="grid content-start gap-1.5 text-sm font-medium">
                        Owner email
                        <Input
                            required
                            type="email"
                            placeholder="owner@example.com"
                            value={data.owner_email}
                            onChange={(e) =>
                                setData('owner_email', e.target.value)
                            }
                            maxLength={255}
                        />
                        <InputError message={errors.owner_email} />
                    </label>
                </div>
                {direct && (
                    <div className="grid gap-3 sm:grid-cols-2">
                        {(['password', 'password_confirmation'] as const).map(
                            (key) => (
                                <div
                                    className="grid content-start gap-1.5"
                                    key={key}
                                >
                                    <Label htmlFor={'owner-' + key}>
                                        {key === 'password'
                                            ? 'Initial password'
                                            : 'Confirm password'}
                                    </Label>
                                    <PasswordInput
                                        id={'owner-' + key}
                                        required
                                        toggleTabIndex={0}
                                        autoComplete="new-password"
                                        maxLength={72}
                                        value={data[key]}
                                        onChange={(e) =>
                                            setData(key, e.target.value)
                                        }
                                    />
                                    <InputError message={errors[key]} />
                                </div>
                            ),
                        )}
                    </div>
                )}
                <p className="text-xs leading-5 text-muted-foreground">
                    {direct
                        ? 'Share this password privately. It expires in 72 hours. At first sign-in, the owner enters an emailed code and chooses a new password.'
                        : 'The owner has 72 hours to open the single-use link and set their name and password.'}
                </p>
            </section>
            <InputError role="alert" message={form.refusal} />
            <DialogFooter className="min-[360px]:flex-row min-[360px]:justify-end">
                <Button
                    type="button"
                    variant="outline"
                    onClick={close}
                    disabled={form.processing}
                >
                    Cancel
                </Button>
                <Button type="submit" disabled={form.processing || !data.type}>
                    {form.processing
                        ? 'Creating…'
                        : direct
                          ? 'Create property & owner'
                          : 'Create & invite owner'}
                </Button>
            </DialogFooter>
        </form>
    );
}
