import { CalendarDays, Percent } from 'lucide-react';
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
} from '@/components/ui/dialog';
import { PartnerField as IconField } from '@/features/admin/partner-field';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { malaysiaToday } from '@/lib/format-date';
import { store } from '@/routes/admin/commissions/rates';

type Service = { value: string; label: string };

export function AddRateDialog({ services }: { services: Service[] }) {
    const [open, setOpen] = useState(false);

    return (
        <>
            <Button className="h-9 rounded-lg" onClick={() => setOpen(true)}>
                <Percent />
                Set new rate
            </Button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent>
                    <DialogHeader icon={<Percent />}>
                        <DialogTitle>Set new rate</DialogTitle>
                        <DialogDescription>
                            It applies from the date you choose.
                        </DialogDescription>
                    </DialogHeader>
                    <RateForm
                        services={services}
                        close={() => setOpen(false)}
                    />
                </DialogContent>
            </Dialog>
        </>
    );
}

function RateForm({
    services,
    close,
}: {
    services: Service[];
    close: () => void;
}) {
    const form = useRefusableForm({
        service: services[0]?.value ?? '',
        rate: '',
        effective_from: malaysiaToday(),
    });

    return (
        <form
            className="grid gap-4"
            onSubmit={(event) => {
                event.preventDefault();
                form.send(store(), close);
            }}
        >
            <fieldset className="grid gap-1.5" disabled={form.processing}>
                <legend className="mb-1.5 text-sm font-medium">Service</legend>
                <div className="grid grid-cols-2 gap-1 rounded-xl bg-muted p-1">
                    {services.map((service) => (
                        <label
                            key={service.value}
                            className="cursor-pointer rounded-lg px-2 py-2 text-center text-sm font-medium text-muted-foreground has-checked:bg-background has-checked:text-primary has-checked:shadow-sm has-focus-visible:ring-2 has-focus-visible:ring-ring"
                        >
                            <input
                                type="radio"
                                name="service"
                                className="sr-only"
                                checked={form.data.service === service.value}
                                onChange={() =>
                                    form.setData('service', service.value)
                                }
                            />
                            {service.label}
                        </label>
                    ))}
                </div>
                <InputError message={form.errors.service} />
            </fieldset>
            <div className="grid gap-3 sm:grid-cols-2">
                <IconField
                    id="rate-value"
                    label="Rate (%)"
                    icon={Percent}
                    inputMode="decimal"
                    placeholder="e.g. 3.50"
                    value={form.data.rate}
                    onChange={(event) =>
                        form.setData('rate', event.target.value)
                    }
                    disabled={form.processing}
                    error={form.errors.rate}
                />
                <IconField
                    id="rate-effective"
                    label="Effective from"
                    icon={CalendarDays}
                    type="date"
                    value={form.data.effective_from}
                    onChange={(event) =>
                        form.setData('effective_from', event.target.value)
                    }
                    disabled={form.processing}
                    error={form.errors.effective_from}
                />
            </div>
            <InputError role="alert" message={form.refusal} />
            <DialogFooter>
                <Button type="button" variant="outline" onClick={close}>
                    Cancel
                </Button>
                <Button type="submit" disabled={form.processing}>
                    {form.processing ? 'Saving…' : 'Save rate'}
                </Button>
            </DialogFooter>
        </form>
    );
}
