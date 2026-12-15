import InputError from '@/components/app/input-error';

/** Shows the server's refusals for one row of a list, such as `groups.0.label`. */
export function RowErrors({
    errors,
    row,
}: {
    errors: Partial<Record<string, string>>;
    row: string;
}) {
    return Object.entries(errors)
        .filter(([key]) => key === row || key.startsWith(`${row}.`))
        .map(([key, message]) => (
            <InputError
                key={key}
                className="col-span-full basis-full"
                message={message
                    ?.replaceAll(`${row}.`, '')
                    .replaceAll('_', ' ')}
            />
        ));
}
