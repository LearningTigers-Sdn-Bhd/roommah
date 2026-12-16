import { ArrowDown } from 'lucide-react';
import poolSmall from '../../../images/horizon/pool-small.webp';
import pool from '../../../images/horizon/pool.webp';
import { Button } from '@/components/ui/button';

export function HospitalityHero() {
    return (
        <section
            id="overview"
            className="horizon-wrap grid items-center gap-12 pt-12 pb-14 md:grid-cols-[1.1fr_1fr] md:gap-8 md:py-16 lg:py-20"
        >
            <div>
                <p className="horizon-label">Property management software</p>
                <h1 className="mt-6 font-serif text-[clamp(2.65rem,5.45vw,5.5rem)] leading-[1.04] tracking-[-0.055em] text-primary">
                    Less desk work.
                    <br />
                    <em>More hospitality.</em>
                </h1>
                <p className="mt-6 max-w-md text-lg leading-relaxed text-muted-foreground lg:text-xl lg:leading-relaxed">
                    Roommah brings reservations, housekeeping and guest folios
                    together so your team can focus on the people checking in.
                </p>
                <div className="mt-8 flex flex-wrap items-center gap-x-6 gap-y-4">
                    <Button
                        asChild
                        className="h-12 rounded-full text-base has-[>svg]:px-6"
                    >
                        <a href="#features">
                            Explore Roommah <ArrowDown aria-hidden />
                        </a>
                    </Button>
                    <a
                        href="#faq"
                        className="py-2 font-medium text-primary underline underline-offset-4 hover:no-underline"
                    >
                        How to join
                    </a>
                </div>
            </div>
            <div className="relative mx-auto w-[95%] max-w-xl md:mr-0">
                <img
                    src={pool}
                    srcSet={poolSmall + ' 720w, ' + pool + ' 1440w'}
                    sizes="(min-width: 768px) 46vw, 92vw"
                    fetchPriority="high"
                    alt="Poolside loungers beside a timber resort at dusk"
                    width="1440"
                    height="960"
                    className="aspect-[1.08] w-full rounded-t-[50%] rounded-b-2xl object-cover md:aspect-[0.95]"
                />
                <svg
                    aria-hidden="true"
                    viewBox="0 0 100 100"
                    className="absolute top-2/3 -left-[8%] w-[19%] -rotate-12 text-primary"
                    stroke="currentColor"
                    strokeWidth="2"
                    strokeLinecap="round"
                    fill="none"
                >
                    <circle
                        cx="50"
                        cy="50"
                        r="50"
                        fill="var(--color-horizon-sand)"
                        stroke="none"
                    />
                    <circle cx="50" cy="50" r="43" strokeWidth="1" />
                    <path d="M25 62h50M29 57a21 21 0 0 1 42 0H29ZM36 52q1-6 7-9M46 31h8M50 31v5M29 68h42M70 24v10m-5-5h10M26 32v6m-3-3h6" />
                </svg>
            </div>
        </section>
    );
}
