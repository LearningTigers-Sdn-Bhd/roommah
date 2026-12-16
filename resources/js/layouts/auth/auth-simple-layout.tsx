import suite from '../../../images/horizon/suite.webp';
import { RoommahWordmark } from '@/components/app/roommah-wordmark';
import type { AuthLayoutProps } from '@/types/ui';

export default function AuthSimpleLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    return (
        <div
            data-brand="horizon"
            className="grid min-h-svh bg-background text-foreground lg:grid-cols-2"
        >
            <div className="flex min-w-0 flex-col px-6 py-7 sm:px-12 sm:py-10 lg:px-14">
                <header className="text-primary">
                    <RoommahWordmark />
                </header>
                <main
                    data-auth
                    className="mx-auto my-auto w-full max-w-[25rem] py-12"
                >
                    <div className="mb-8">
                        <h1 className="font-serif text-[2.65rem] leading-[1.06] tracking-[-0.045em] text-balance text-primary sm:text-5xl">
                            {title}
                        </h1>
                        <p className="mt-3 leading-relaxed text-muted-foreground">
                            {description}
                        </p>
                    </div>
                    {children}
                </main>
            </div>
            <aside
                aria-hidden="true"
                className="relative m-5 ml-0 hidden overflow-hidden rounded-3xl bg-primary lg:block"
            >
                <img
                    src={suite}
                    alt=""
                    width="1050"
                    height="1260"
                    loading="lazy"
                    className="absolute inset-0 h-full w-full object-cover"
                />
                <div className="absolute inset-x-0 bottom-0 bg-linear-to-t from-horizon-ink via-horizon-ink/80 to-transparent px-12 pt-36 pb-14 xl:px-16">
                    <p className="horizon-label text-secondary">Roommah</p>
                    <p className="horizon-heading text-primary-foreground">
                        Less desk work.
                        <br />
                        <em>More hospitality.</em>
                    </p>
                </div>
            </aside>
        </div>
    );
}
