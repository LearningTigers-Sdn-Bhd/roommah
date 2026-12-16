import { Maximize2 } from 'lucide-react';
import dashboard from '../../../images/horizon/front-desk.webp';

const steps = [
    [
        'Start with the front desk',
        'Check today’s arrivals and departures. Open a reservation to assign a room or check a guest in.',
    ],
    [
        'Get rooms ready',
        'Assign housekeeping tasks, check room status and follow up on open guest requests.',
    ],
    [
        'Settle each stay',
        'Review charges and payments on the guest folio before check-out. Run night audit checks before closing the business day.',
    ],
];

export function ProductPreview() {
    return (
        <section
            id="features"
            className="horizon-wrap grid items-center gap-10 py-16 lg:grid-cols-[2fr_3fr] lg:gap-16 lg:py-28"
        >
            <div>
                <p className="horizon-label">Daily operations</p>
                <h2 className="horizon-heading text-primary">
                    A day at the desk
                </h2>
                <ol className="mt-8 grid gap-6">
                    {steps.map(([title, description], index) => (
                        <li key={title} className="flex gap-4">
                            <span
                                aria-hidden
                                className="font-serif text-xl text-primary italic"
                            >
                                0{index + 1}
                            </span>
                            <div>
                                <h3 className="text-lg font-semibold tracking-tight">
                                    {title}
                                </h3>
                                <p className="mt-1 leading-relaxed text-muted-foreground">
                                    {description}
                                </p>
                            </div>
                        </li>
                    ))}
                </ol>
            </div>
            <figure className="min-w-0">
                <a
                    href={dashboard}
                    className="group block rounded-xl text-primary"
                >
                    <img
                        src={dashboard}
                        loading="lazy"
                        width="1700"
                        height="1088"
                        alt="Front desk dashboard with arrivals, departures, in-house units, available rooms and today’s actions"
                        className="rounded-xl border shadow-xl shadow-primary/10"
                    />
                    <span className="mt-5 flex items-center justify-center gap-2 text-sm font-medium group-hover:underline">
                        <Maximize2 aria-hidden className="size-4" /> Enlarge
                        preview · Sample data
                    </span>
                </a>
            </figure>
        </section>
    );
}
