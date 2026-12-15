import { ExternalLink } from 'lucide-react';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { scan } from '@/routes/guests/documents';

type Props = {
    documents: App.Data.Guests.GuestIdentityDocumentData[];
    property: string;
    guest: number;
};

export function GuestDocuments({ documents, property, guest }: Props) {
    if (!documents.length) return <EmptyState title="No identity documents" />;
    return (
        <ul
            aria-label="Identity documents"
            className="divide-y rounded-xl border bg-card text-sm shadow-xs"
        >
            {documents.map((doc) => (
                <li
                    key={doc.id}
                    className="flex flex-wrap items-center justify-between gap-4 p-5"
                >
                    <div className="space-y-2">
                        <div className="flex flex-wrap items-center gap-2">
                            <h2 className="font-medium">
                                {doc.typeLabel} {doc.maskedNumber}
                            </h2>
                            {doc.isExpired && (
                                <StatusBadge tone="danger">Expired</StatusBadge>
                            )}
                        </div>
                        <div className="flex flex-wrap gap-x-4 gap-y-1 text-muted-foreground">
                            {doc.issuingCountryName && (
                                <span>Issued by {doc.issuingCountryName}</span>
                            )}
                            {doc.expiresOn && (
                                <span>
                                    Expiry: <DateText value={doc.expiresOn} />
                                </span>
                            )}
                        </div>
                    </div>
                    {(doc.hasFrontScan || doc.hasBackScan) && (
                        <div className="flex flex-wrap gap-2">
                            {['front', 'back'].map(
                                (side) =>
                                    (side === 'front'
                                        ? doc.hasFrontScan
                                        : doc.hasBackScan) && (
                                        <Button
                                            asChild
                                            key={side}
                                            variant="outline"
                                            size="sm"
                                        >
                                            <a
                                                href={scan.url({
                                                    property,
                                                    guest,
                                                    document: doc.id,
                                                    scan: side,
                                                })}
                                                target="_blank"
                                                rel="noopener noreferrer"
                                            >
                                                {side === 'front'
                                                    ? 'Front scan'
                                                    : 'Back scan'}
                                                <ExternalLink aria-hidden />
                                                <span className="sr-only">
                                                    {' '}
                                                    for {doc.typeLabel}{' '}
                                                    {doc.maskedNumber} (opens in
                                                    a new tab)
                                                </span>
                                            </a>
                                        </Button>
                                    ),
                            )}
                        </div>
                    )}
                </li>
            ))}
        </ul>
    );
}
