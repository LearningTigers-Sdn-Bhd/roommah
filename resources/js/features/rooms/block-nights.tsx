import { addDays, differenceInCalendarDays, format, parseISO } from 'date-fns';
import { DatePicker } from '@/components/app/date-picker';
import { DateText } from '@/components/app/date-text';
import { FormSection } from '@/components/app/form-section';
import InputError from '@/components/app/input-error';
import { Button } from '@/components/ui/button';
import { Field, FieldTitle } from '@/components/ui/field';

const lengths = [1, 3, 7, 14];

function plusDays(date: string, days: number) {
    return format(addDays(parseISO(date), days), 'yyyy-MM-dd');
}

export function BlockNights({
    startsOn,
    endsOn,
    today,
    maxNights,
    startLocked,
    errors,
    onChange,
}: {
    startsOn: string;
    endsOn: string;
    today: string;
    maxNights: number;
    startLocked: boolean;
    errors: { starts_on?: string; ends_on?: string };
    onChange: (startsOn: string, endsOn: string) => void;
}) {
    const nights =
        startsOn && endsOn
            ? differenceInCalendarDays(parseISO(endsOn), parseISO(startsOn)) + 1
            : 0;
    return (
        <FormSection
            title="Blocked nights"
            description={
                'Both nights are included. Maximum: ' + maxNights + ' nights.'
            }
        >
            <div className="grid gap-3 sm:grid-cols-2">
                <Field>
                    <FieldTitle>First night</FieldTitle>
                    <DatePicker
                        label="First night"
                        businessDate={today}
                        disabled={startLocked}
                        className="justify-start"
                        value={startsOn}
                        onValueChange={(date) =>
                            onChange(
                                date ?? '',
                                date && date > endsOn ? date : endsOn,
                            )
                        }
                    />
                    <InputError role="alert" message={errors.starts_on} />
                </Field>
                <Field>
                    <FieldTitle>Last night</FieldTitle>
                    <DatePicker
                        label="Last night"
                        businessDate={today}
                        className="justify-start"
                        value={endsOn}
                        onValueChange={(date) => onChange(startsOn, date ?? '')}
                    />
                    <InputError role="alert" message={errors.ends_on} />
                </Field>
            </div>
            {startsOn && (
                <div className="flex flex-wrap items-center gap-2">
                    {lengths.map((length) => (
                        <Button
                            key={length}
                            type="button"
                            size="sm"
                            variant={nights === length ? 'default' : 'outline'}
                            aria-pressed={nights === length}
                            onClick={() =>
                                onChange(
                                    startsOn,
                                    plusDays(startsOn, length - 1),
                                )
                            }
                        >
                            {length} {length === 1 ? 'night' : 'nights'}
                        </Button>
                    ))}
                </div>
            )}
            {nights > 0 && (
                <p
                    role="status"
                    className="rounded-lg bg-muted px-3 py-2 text-sm"
                >
                    <span className="font-medium">
                        {nights} {nights === 1 ? 'night' : 'nights'}
                    </span>{' '}
                    off sale. Back on sale{' '}
                    <DateText value={plusDays(endsOn, 1)} />.
                </p>
            )}
        </FormSection>
    );
}
