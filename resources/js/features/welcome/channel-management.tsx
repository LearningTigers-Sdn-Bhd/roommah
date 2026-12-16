import garden from '../../../images/horizon/garden.webp';

export function ChannelManagement() {
    return (
        <section id="channels" className="bg-primary text-primary-foreground">
            <div className="horizon-wrap grid items-center gap-10 py-14 md:grid-cols-2 md:gap-16 lg:gap-24 lg:py-20">
                <img
                    src={garden}
                    width="1000"
                    height="820"
                    loading="lazy"
                    alt="Garden villas overlooking a tropical pool"
                    className="w-full rounded-2xl object-cover max-md:aspect-video"
                />
                <div>
                    <p className="horizon-label text-secondary">
                        Channel management
                    </p>
                    <h2 className="horizon-heading">
                        Keep bookings in step with your rooms.
                    </h2>
                    <p className="mt-6 text-lg leading-relaxed">
                        Roommah connects through Channex to send availability,
                        rates and restrictions for mapped rooms and rate plans.
                    </p>
                    <p className="mt-4 leading-relaxed">
                        New reservations, changes and cancellations come back
                        into Roommah. Check connection status and recent
                        bookings in Channels. Platform administrators handle
                        setup and mapping.
                    </p>
                </div>
            </div>
        </section>
    );
}
