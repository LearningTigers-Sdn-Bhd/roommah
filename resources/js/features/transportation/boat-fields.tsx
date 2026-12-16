import { Pick } from '@/components/app/pick';
import { Input } from '@/components/ui/input';
export type Person = { id: number; name: string };
export type Fleet = {
    vehicles: (Person & { seats: number | null })[];
    crew: Person[];
};
export function Crew({
    members,
    selected,
    change,
}: {
    members: Person[];
    selected: number[];
    change: (v: number[]) => void;
}) {
    return (
        <fieldset className="grid gap-2">
            <legend>Crew · first selected leads</legend>
            {!members.length && !selected.length && 'No crew available.'}
            {[
                ...members,
                // Keep inactive crew visible, or the server refuses a save nobody can fix.
                ...selected
                    .filter((id) => !members.some((m) => m.id === id))
                    .map((id) => ({ id, name: 'Unavailable · ' + id })),
            ].map((m) => (
                <label key={m.id}>
                    <input
                        type="checkbox"
                        checked={selected.includes(m.id)}
                        onChange={(e) =>
                            change(
                                e.target.checked
                                    ? [...selected, m.id]
                                    : selected.filter((id) => id !== m.id),
                            )
                        }
                    />{' '}
                    {m.name} {selected[0] === m.id && '(lead)'}
                </label>
            ))}
        </fieldset>
    );
}
type Times = {
    leaves_at: string;
    arrives_at: string;
    direction: string;
    pickup_point: string;
};
export function Times({
    value,
    change,
    scheduled,
    job,
}: {
    value: Times;
    change: (v: Partial<Times>) => void;
    scheduled?: boolean;
    job?: boolean;
}) {
    return (
        <>
            {!scheduled && !job && (
                <Pick
                    label="Direction"
                    value={value.direction}
                    options={[
                        { id: 'in', name: 'Inbound' },
                        { id: 'out', name: 'Outbound' },
                    ]}
                    onChange={(v) => change({ direction: v })}
                />
            )}
            <label>
                Leaves
                <Input
                    type="time"
                    required
                    value={value.leaves_at}
                    onChange={(e) => change({ leaves_at: e.target.value })}
                />
            </label>
            {!job && (
                <label>
                    Arrives
                    <Input
                        type="time"
                        required
                        value={value.arrives_at}
                        onChange={(e) => change({ arrives_at: e.target.value })}
                    />
                </label>
            )}
            {scheduled && (
                <label>
                    Pickup point
                    <Input
                        value={value.pickup_point}
                        onChange={(e) =>
                            change({ pickup_point: e.target.value })
                        }
                    />
                </label>
            )}
        </>
    );
}
