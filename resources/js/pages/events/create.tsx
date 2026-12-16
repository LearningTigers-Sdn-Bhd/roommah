import { Head, Link, usePage } from '@inertiajs/react';
import { PageHeader } from '@/components/app/page-header';
import { EventEditor, type Options } from '@/features/events/editor';
import { index } from '@/routes/events';
export default function Create(props: Options) {
    const { currentProperty, supportAccess } = usePage().props;
    return (
        <div className="mx-auto grid w-full max-w-4xl gap-5 p-4 sm:p-8">
            <Head title="New event" />
            <Link className="underline" href={index(currentProperty!.code)}>
                Events
            </Link>
            <PageHeader title="New event" />
            {!supportAccess && <EventEditor {...props} />}
        </div>
    );
}
