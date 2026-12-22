import { usePage } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { StatusBadge } from '@/components/app/status-badge';
import { download } from '@/routes/guests/mykad-reader';

/** The MyKad Reader program on this computer. It answers only on the loopback address. */
const BRIDGE = 'http://127.0.0.1:9292';
/** Keep in step with `guests.mykad_reader_version`. */
const REQUIRED_VERSION = '2.0.0';

export type MyKadCard = {
    name: string;
    icNumber: string;
    dateOfBirth: string;
    gender: string;
    addressLine1: string;
    addressLine2: string;
    city: string;
    state: string;
    postalCode: string;
    photo: File | null;
};

const errors: Record<string, string> = {
    no_reader: 'Plug the card reader into this computer.',
    no_card: 'Insert the MyKad, chip first and face up.',
    busy: 'Still reading the last card. Try again in a moment.',
    read_failed: "The card couldn't be read. Take it out and insert it again.",
    forbidden: 'MyKad Reader refused this page.',
};

function photoFile(data: unknown): File | null {
    if (typeof data !== 'string' || !data) return null;
    try {
        const [head, body] = data.includes(',')
            ? data.split(',')
            : ['data:image/jpeg;base64', data];
        const bytes = Uint8Array.from(atob(body), (char) => char.charCodeAt(0));
        const type = /:(.*?);/.exec(head)?.[1] ?? 'image/jpeg';
        return new File([bytes], 'mykad_portrait.jpg', { type });
    } catch {
        return null;
    }
}

function toCard(raw: Record<string, any>): MyKadCard {
    const address = raw.address ?? {};
    return {
        name: raw.name ?? '',
        icNumber: String(
            raw.government_id ?? raw.ic_number ?? raw.raw_ic ?? '',
        ).replace(/\D/g, ''),
        dateOfBirth: raw.date_of_birth ?? raw.dob ?? '',
        gender: raw.gender === 'female' ? 'female' : 'male',
        addressLine1:
            raw.address_line1 ?? address.line1 ?? raw.home_address ?? '',
        addressLine2: raw.address_line2 ?? address.line2 ?? '',
        city: raw.city ?? address.city ?? '',
        state: raw.state_name ?? raw.state ?? address.state ?? '',
        postalCode: raw.postal_code ?? raw.postcode ?? address.postcode ?? '',
        photo: photoFile(raw.photo_base64 ?? raw.photo),
    };
}

function isOlder(version: unknown): boolean {
    if (typeof version !== 'string') return true;
    return (
        version.localeCompare(REQUIRED_VERSION, undefined, {
            numeric: true,
        }) < 0
    );
}

async function ask(path: string, timeout: number) {
    const response = await fetch(BRIDGE + path, {
        headers: { Accept: 'application/json' },
        signal: AbortSignal.timeout(timeout),
    });
    return response.json();
}

type Reader =
    | 'checking'
    | 'offline'
    | 'unplugged'
    | 'ready'
    | 'reading'
    | 'read';

/** Polls the reader while mounted and reads each inserted card once. */
export function MyKadScanner({
    onScan,
}: {
    onScan: (card: MyKadCard) => void;
}) {
    const property = usePage().props.currentProperty?.code ?? '';
    const [state, setState] = useState<Reader>('checking');
    const [outdated, setOutdated] = useState(false);
    const [error, setError] = useState('');
    const scan = useRef(onScan);
    scan.current = onScan;

    useEffect(() => {
        let active = true;
        let busy = false;
        let read = false;
        async function poll() {
            if (busy) return;
            busy = true;
            try {
                const status = await ask('/status', 2000);
                if (!active) return;
                setOutdated(isOlder(status.version));
                if (!status.reader_connected || !status.card_present) {
                    read = false;
                    setError('');
                    setState(status.reader_connected ? 'ready' : 'unplugged');
                } else if (!read) {
                    read = true;
                    setState('reading');
                    const result = await ask('/read', 12000);
                    if (!active) return;
                    setState('read');
                    if (result.success && result.data) {
                        scan.current(toCard(result.data));
                    } else {
                        setError(errors[result.code] ?? errors.read_failed);
                    }
                }
            } catch {
                read = false;
                if (active) setState('offline');
            } finally {
                busy = false;
            }
        }
        void poll();
        const timer = setInterval(() => void poll(), 2500);
        return () => {
            active = false;
            clearInterval(timer);
        };
    }, []);

    if (state === 'checking') return null;

    const platform = /Windows/i.test(navigator.userAgent)
        ? 'windows'
        : /Mac OS X|Macintosh/i.test(navigator.userAgent)
          ? 'mac'
          : null;
    const installer =
        platform && (state === 'offline' || outdated)
            ? download({ property, platform }).url
            : null;
    const label = {
        offline: "MyKad Reader isn't running",
        unplugged: 'Plug in the card reader',
        ready: 'Ready for MyKad',
        reading: 'Reading the card…',
        read: 'Take the card out',
    }[state];

    return (
        <div className="flex flex-wrap items-center gap-2 text-sm">
            <StatusBadge tone={state === 'ready' ? 'success' : 'neutral'}>
                {outdated && state !== 'offline' ? 'Update required' : label}
            </StatusBadge>
            {installer && (
                <a href={installer} className="underline underline-offset-4">
                    {state === 'offline' ? 'Install it' : 'Update it'}
                </a>
            )}
            {error && (
                <span role="alert" className="text-destructive">
                    {error}
                </span>
            )}
        </div>
    );
}
