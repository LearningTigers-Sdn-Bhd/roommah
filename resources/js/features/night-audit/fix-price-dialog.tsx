import { HttpResponseError } from '@inertiajs/core';
import { http } from '@inertiajs/react';
import { useState } from 'react';
import { DateText } from '@/components/app/date-text';
import InputError from '@/components/app/input-error';
import { PropertyMoney } from '@/components/app/property-money';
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
import { Spinner } from '@/components/ui/spinner';
import { useJsonForm } from '@/hooks/use-json-form';
import { fixPrice, previewPrice } from '@/routes/night-audit/exceptions';

type Night = {
    date: string;
    old_amount: string;
    new_amount: string | null;
    charged: boolean;
};
type Preview = {
    total: string;
    whole_stay: boolean;
    can_apply: boolean;
    nights: Night[];
    kept: Night[];
};

/** A package night priced below its inclusions: shows the new nightly prices before applying them. */
export function FixPriceDialog({
    property,
    exception,
    onDone,
}: {
    property: string;
    exception: number;
    onDone: () => void;
}) {
    const [open, setOpen] = useState(false);
    const [preview, setPreview] = useState<Preview>();
    const [error, setError] = useState<string>();
    const form = useJsonForm<Record<string, string>>({});

    const load = () => {
        setPreview(undefined);
        setError(undefined);
        http.getClient()
            .request({
                ...previewPrice({ property, exception }),
                headers: { Accept: 'application/json' },
            })
            .then((response) =>
                setPreview(JSON.parse(response.data) as Preview),
            )
            .catch((failure: unknown) => {
                const body =
                    failure instanceof HttpResponseError
                        ? (JSON.parse(failure.response.data || '{}') as {
                              error?: { message?: string };
                              message?: string;
                          })
                        : {};
                setError(
                    body.error?.message ??
                        body.message ??
                        'The new prices could not be loaded. Close and try again.',
                );
            });
    };

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                if (form.processing) return;
                setOpen(next);
                if (next) load();
            }}
        >
            <DialogTrigger asChild>
                <Button size="sm">Fix price</Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Fix package price</DialogTitle>
                    <DialogDescription>
                        Each night gets enough to cover its inclusions. The stay
                        total does not change.
                    </DialogDescription>
                </DialogHeader>
                {!preview && !error && <Spinner className="mx-auto size-6" />}
                <InputError role="alert" message={error ?? form.refusal} />
                {preview && (
                    <div className="grid gap-2 text-sm">
                        {preview.whole_stay && (
                            <p>
                                Charged nights are reversed and charged again at
                                the new price.
                            </p>
                        )}
                        <ul className="divide-y">
                            {[...preview.kept, ...preview.nights].map(
                                (night) => (
                                    <li
                                        key={night.date}
                                        className="flex justify-between gap-3 py-2"
                                    >
                                        <span>
                                            <DateText value={night.date} />
                                            {night.charged && ' · charged'}
                                        </span>
                                        <span>
                                            <PropertyMoney
                                                amount={night.old_amount}
                                            />
                                            {night.new_amount && (
                                                <>
                                                    {' → '}
                                                    <PropertyMoney
                                                        amount={
                                                            night.new_amount
                                                        }
                                                    />
                                                </>
                                            )}
                                        </span>
                                    </li>
                                ),
                            )}
                        </ul>
                        <p className="font-medium">
                            Stay total <PropertyMoney amount={preview.total} />
                        </p>
                        {!preview.can_apply && (
                            <p className="text-muted-foreground">
                                Changing charged or hand-set night prices needs
                                the Change price permission.
                            </p>
                        )}
                    </div>
                )}
                <DialogFooter>
                    <Button
                        variant="outline"
                        disabled={form.processing}
                        onClick={() => setOpen(false)}
                    >
                        Cancel
                    </Button>
                    <Button
                        disabled={!preview?.can_apply || form.processing}
                        onClick={() =>
                            form.send(fixPrice({ property, exception }), () => {
                                setOpen(false);
                                onDone();
                            })
                        }
                    >
                        {form.processing ? 'Saving…' : 'Fix price and charge'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
