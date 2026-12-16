import { House, Hotel, Palmtree, Warehouse } from 'lucide-react';

const properties = [
    {
        name: 'Homestays',
        icon: House,
        detail: 'Keep arrivals and departures in view, even when you run the desk yourself.',
    },
    {
        name: 'Villas',
        icon: Warehouse,
        detail: 'See stays on a timeline and block out dates for maintenance.',
    },
    {
        name: 'Resorts',
        icon: Palmtree,
        detail: 'Coordinate transfers, activities and guest requests alongside each stay.',
    },
    {
        name: 'Independent hotels',
        icon: Hotel,
        detail: 'Share room status across reception and housekeeping, shift by shift.',
    },
];

export function PropertyTypes() {
    return (
        <section
            id="properties"
            className="horizon-wrap border-y border-primary/20 py-10 lg:py-14"
        >
            <h2 className="sr-only">Who Roommah is for</h2>
            <ul className="grid gap-8 sm:grid-cols-2 lg:grid-cols-4 lg:gap-12">
                {properties.map(({ name, icon: Icon, detail }) => (
                    <li key={name}>
                        <h3 className="flex items-center gap-3 text-lg font-semibold tracking-tight text-primary">
                            <Icon
                                aria-hidden
                                strokeWidth={1.5}
                                className="size-7"
                            />
                            {name}
                        </h3>
                        <p className="mt-3 text-sm leading-relaxed text-muted-foreground">
                            {detail}
                        </p>
                    </li>
                ))}
            </ul>
        </section>
    );
}
