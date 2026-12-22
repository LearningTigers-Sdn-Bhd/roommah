import { http } from '@inertiajs/react';
import {
    Ellipsis,
    Eye,
    EyeOff,
    IdCard,
    Pencil,
    Plus,
    Trash2,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { CountryFlag } from '@/components/app/country-flag';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { ConfirmDialog } from '@/features/guests/confirm-dialog';
import {
    DocumentDialog,
    type DocumentFormOptions,
} from '@/features/guests/document-dialog';
import { ScanThumbnail } from '@/features/guests/scan-thumbnail';
import routes from '@/routes/guests/documents';

type Doc = App.Data.Guests.GuestIdentityDocumentData;

type Props = {
    documents: Doc[];
    property: string;
    guest: App.Data.Guests.GuestData;
    /** Null when the user may only look. */
    formOptions: DocumentFormOptions | null;
    retentionDays: number | null;
};

export function GuestDocuments({
    documents,
    property,
    guest,
    formOptions,
    retentionDays,
}: Props) {
    const [shown, setShown] = useState<Record<number, string>>({});
    const [editing, setEditing] = useState<{
        document: Doc | null;
        number: string;
    } | null>(null);
    const [removing, setRemoving] = useState<Doc | null>(null);
    const params = (document: Doc) => ({
        property,
        guest: guest.id,
        document: document.id,
    });

    /** Each look at a full number is logged by the server. */
    async function reveal(document: Doc): Promise<string | null> {
        try {
            const response = await http.getClient().request({
                ...routes.reveal(params(document)),
                headers: { Accept: 'application/json' },
            });
            return JSON.parse(response.data).number;
        } catch {
            toast.error('The ID number could not be loaded. Try again.');
            return null;
        }
    }
    async function toggle(document: Doc) {
        if (shown[document.id]) {
            const { [document.id]: _hidden, ...rest } = shown;
            setShown(rest);
            return;
        }
        const number = await reveal(document);
        if (number) setShown({ ...shown, [document.id]: number });
    }
    async function edit(document: Doc) {
        const number = await reveal(document);
        if (number !== null) setEditing({ document, number });
    }
    const add = formOptions && (
        <Button onClick={() => setEditing({ document: null, number: '' })}>
            <Plus /> Add ID document
        </Button>
    );

    return (
        <div className="space-y-4">
            {documents.length > 0 && (
                <div className="flex flex-wrap items-center justify-between gap-2">
                    <p className="text-sm text-muted-foreground">
                        {retentionDays !== null &&
                            `Scans are deleted ${retentionDays} days after upload. The number stays.`}
                    </p>
                    {add}
                </div>
            )}
            {documents.length === 0 ? (
                <EmptyState
                    icon={IdCard}
                    title="No ID documents yet"
                    description="Type an IC or passport number. Scans are optional."
                >
                    {add}
                </EmptyState>
            ) : (
                <ul aria-label="Identity documents" className="grid gap-3">
                    {documents.map((doc) => (
                        <li
                            key={doc.id}
                            className="grid gap-4 rounded-xl border bg-card p-5 text-sm shadow-xs md:grid-cols-[minmax(0,1fr)_auto] md:gap-x-6"
                        >
                            <div className="flex items-center gap-3 md:col-start-1">
                                <span className="grid size-9 shrink-0 place-items-center rounded-xl bg-primary/10 text-primary">
                                    <IdCard aria-hidden className="size-4.5" />
                                </span>
                                <h2 className="flex min-w-0 flex-1 flex-wrap items-center gap-2 text-base font-semibold">
                                    {doc.typeLabel}
                                    {doc.isExpired && (
                                        <StatusBadge tone="danger">
                                            Expired
                                        </StatusBadge>
                                    )}
                                </h2>
                                {formOptions && (
                                    <DropdownMenu modal={false}>
                                        <DropdownMenuTrigger asChild>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                aria-label={
                                                    'Actions for ' +
                                                    doc.typeLabel
                                                }
                                            >
                                                <Ellipsis />
                                            </Button>
                                        </DropdownMenuTrigger>
                                        <DropdownMenuContent align="end">
                                            <DropdownMenuItem
                                                onSelect={() => edit(doc)}
                                            >
                                                <Pencil /> Edit
                                            </DropdownMenuItem>
                                            <DropdownMenuItem
                                                variant="destructive"
                                                onSelect={() =>
                                                    setRemoving(doc)
                                                }
                                            >
                                                <Trash2 /> Remove…
                                            </DropdownMenuItem>
                                        </DropdownMenuContent>
                                    </DropdownMenu>
                                )}
                            </div>
                            <dl className="grid divide-y rounded-lg border bg-muted/40 sm:grid-cols-[2fr_1fr_1fr] sm:divide-x sm:divide-y-0 md:col-start-1">
                                <div className="space-y-1 p-3">
                                    <dt className="text-xs text-muted-foreground">
                                        ID number
                                    </dt>
                                    <dd className="flex flex-wrap items-center justify-between gap-2 text-lg font-semibold tracking-tight tabular-nums">
                                        {shown[doc.id] ?? doc.maskedNumber}
                                        <Button
                                            size="sm"
                                            variant="outline"
                                            onClick={() => toggle(doc)}
                                        >
                                            {shown[doc.id] ? (
                                                <EyeOff />
                                            ) : (
                                                <Eye />
                                            )}
                                            {shown[doc.id] ? 'Hide' : 'Show'}
                                        </Button>
                                    </dd>
                                </div>
                                <div className="space-y-1 p-3">
                                    <dt className="text-xs text-muted-foreground">
                                        Issued by
                                    </dt>
                                    <dd className="flex items-center gap-1.5 font-medium">
                                        <CountryFlag
                                            code={doc.issuingCountryCode}
                                        />
                                        {doc.issuingCountryName ?? '—'}
                                    </dd>
                                </div>
                                <div className="space-y-1 p-3">
                                    <dt className="text-xs text-muted-foreground">
                                        Expires
                                    </dt>
                                    <dd className="font-medium">
                                        {doc.expiresOn ? (
                                            <DateText value={doc.expiresOn} />
                                        ) : (
                                            '—'
                                        )}
                                    </dd>
                                </div>
                            </dl>
                            <div className="flex flex-wrap content-start gap-3 border-t pt-4 md:col-start-2 md:row-span-2 md:row-start-1 md:border-t-0 md:border-l md:pt-0 md:pl-6">
                                {!doc.hasFrontScan && !doc.hasBackScan && (
                                    <p className="text-muted-foreground">
                                        No scans
                                    </p>
                                )}
                                {(['front', 'back'] as const)
                                    .filter((side) =>
                                        side === 'front'
                                            ? doc.hasFrontScan
                                            : doc.hasBackScan,
                                    )
                                    .map((side) => (
                                        <ScanThumbnail
                                            key={side}
                                            url={
                                                routes.scan({
                                                    ...params(doc),
                                                    scan: side,
                                                }).url
                                            }
                                            label={
                                                side === 'front'
                                                    ? 'Front'
                                                    : 'Back'
                                            }
                                        />
                                    ))}
                            </div>
                        </li>
                    ))}
                </ul>
            )}
            {editing && formOptions && (
                <DocumentDialog
                    property={property}
                    guest={guest}
                    options={formOptions}
                    {...editing}
                    onClose={() => {
                        setShown({});
                        setEditing(null);
                    }}
                />
            )}
            {removing && (
                <ConfirmDialog
                    open
                    destructive
                    onClose={() => setRemoving(null)}
                    title={
                        'Remove ' +
                        removing.typeLabel +
                        ' ' +
                        removing.maskedNumber +
                        '?'
                    }
                    description="The number and both scans are deleted. This cannot be undone."
                    route={routes.destroy(params(removing))}
                    confirm="Remove document"
                />
            )}
        </div>
    );
}
