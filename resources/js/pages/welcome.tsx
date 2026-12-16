import { Head } from '@inertiajs/react';
import { ArrowUp } from 'lucide-react';
import { RoommahWordmark } from '@/components/app/roommah-wordmark';
import { AccountLink } from '@/features/welcome/account-link';
import { ChannelManagement } from '@/features/welcome/channel-management';
import { CommonQuestions } from '@/features/welcome/common-questions';
import { HospitalityHero } from '@/features/welcome/hospitality-hero';
import { ProductPreview } from '@/features/welcome/product-preview';
import { PropertyTypes } from '@/features/welcome/property-types';
import { SiteHeader } from '@/features/welcome/site-header';

export default function Welcome() {
    return (
        <div
            data-brand="horizon"
            id="top"
            className="bg-background text-foreground"
        >
            <Head title="Property management for independent stays">
                <meta
                    name="description"
                    content="Manage reservations, housekeeping, guest folios and booking channels for homestays, villas, resorts and independent hotels with Roommah."
                />
            </Head>
            <SiteHeader />
            <main>
                <HospitalityHero />
                <PropertyTypes />
                <ProductPreview />
                <ChannelManagement />
                <CommonQuestions />
                <section className="bg-primary text-primary-foreground">
                    <div className="horizon-wrap flex flex-wrap items-center justify-between gap-8 py-14 lg:py-20">
                        <div>
                            <h2 className="horizon-heading">
                                Ready for your next arrival?
                            </h2>
                            <p className="mt-4">
                                Open your workspace, or use your invitation
                                email to join your team.
                            </p>
                        </div>
                        <AccountLink onNavy />
                    </div>
                </section>
            </main>
            <footer className="bg-primary text-primary-foreground">
                <div className="horizon-wrap flex flex-wrap items-center justify-between gap-6 border-t border-primary-foreground/30 py-8">
                    <RoommahWordmark />
                    <nav
                        aria-label="Footer"
                        className="flex flex-wrap items-center gap-6 text-sm [&_a:hover]:underline"
                    >
                        <a href="#features">Features</a>
                        <a href="#channels">Channels</a>
                        <a href="#faq">FAQ</a>
                        <a href="#top" className="flex items-center gap-1">
                            Back to top{' '}
                            <ArrowUp aria-hidden className="size-4" />
                        </a>
                    </nav>
                </div>
            </footer>
        </div>
    );
}
