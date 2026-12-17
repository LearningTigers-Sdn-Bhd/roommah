import { useState } from 'react';
import { Globe, Code2, ArrowRight } from 'lucide-react';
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

const modes = [
    {
        value: 'microsite',
        label: 'Booking site',
        note: 'A booking page hosted by Roommah',
        icon: Globe,
    },
    {
        value: 'api-only',
        label: 'API only',
        note: 'Bookings through the owner’s own website',
        icon: Code2,
    },
] as const;
type Mode = (typeof modes)[number];
export function BookingModeChoices({
    mode,
    disabled,
    onChange,
}: {
    mode: string | null;
    disabled: boolean;
    onChange: (mode: Mode['value']) => void;
}) {
    const [target, setTarget] = useState<Mode | null>(null);
    const current = modes.find((item) => item.value === mode) ?? modes[0];
    return (
        <fieldset disabled={disabled}>
            <legend className="mb-2 text-sm font-medium">Booking mode</legend>
            <div className="grid gap-2 @2xl:grid-cols-2">
                {modes.map((item) => (
                    <label
                        key={item.value}
                        className="flex cursor-pointer items-center gap-3 rounded-xl border bg-card px-3 py-2.5 transition-colors hover:bg-muted/50 has-checked:border-primary has-checked:bg-primary/5 has-focus-visible:ring-2 has-focus-visible:ring-ring has-disabled:cursor-not-allowed"
                    >
                        <input
                            type="radio"
                            className="sr-only"
                            name="booking-mode"
                            value={item.value}
                            checked={current === item}
                            onChange={() => setTarget(item)}
                        />
                        <item.icon
                            aria-hidden
                            className="size-4 shrink-0 text-muted-foreground"
                        />
                        <span className="grid gap-0.5">
                            <span className="text-sm font-medium">
                                {item.label}
                            </span>
                            <span className="text-xs text-muted-foreground">
                                {item.note}
                            </span>
                        </span>
                    </label>
                ))}
            </div>
            <AlertDialog
                open={target !== null}
                onOpenChange={(open) => {
                    if (!open) setTarget(null);
                }}
            >
                <AlertDialogContent>
                    <AlertDialogHeader>
                        <AlertDialogTitle>
                            Switch to {target?.label}?
                        </AlertDialogTitle>
                        <AlertDialogDescription>
                            {target?.value === 'api-only'
                                ? 'Switching unpublishes the Roommah booking site. Make sure the owner’s website is ready to take bookings.'
                                : 'Switching revokes the API-only booking tokens. The owner’s website will stop accepting bookings through those tokens.'}{' '}
                            Existing bookings stay unchanged.
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <div className="grid grid-cols-[1fr_auto_1fr] items-center gap-2 text-sm">
                        <div className="rounded-lg border bg-muted/50 p-3">
                            <p className="text-xs text-muted-foreground">Now</p>
                            {current.label}
                        </div>
                        <ArrowRight className="size-4" />
                        <div className="rounded-lg border border-primary/40 bg-primary/5 p-3">
                            <p className="text-xs text-muted-foreground">
                                After
                            </p>
                            {target?.label}
                        </div>
                    </div>
                    <AlertDialogFooter>
                        <AlertDialogCancel>Cancel</AlertDialogCancel>
                        <AlertDialogAction
                            disabled={disabled}
                            onClick={() => {
                                if (target) onChange(target.value);
                            }}
                        >
                            Switch mode
                        </AlertDialogAction>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </fieldset>
    );
}
