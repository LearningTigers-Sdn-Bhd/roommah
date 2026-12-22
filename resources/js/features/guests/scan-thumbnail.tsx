import { FileText } from 'lucide-react';
import { useState } from 'react';

/** A scan preview that opens the full file in a new tab. PDF scans show an icon. */
export function ScanThumbnail({ url, label }: { url: string; label: string }) {
    const [failed, setFailed] = useState(false);

    return (
        <a
            href={url}
            target="_blank"
            rel="noopener noreferrer"
            aria-label={`Open the ${label.toLowerCase()} scan in a new tab`}
            className="grid w-36 overflow-hidden rounded-lg border bg-muted/40 text-center text-xs focus-visible:ring-2 focus-visible:ring-ring"
        >
            {failed ? (
                <span className="grid h-24 place-items-center">
                    <FileText
                        aria-hidden
                        className="size-8 text-muted-foreground"
                    />
                </span>
            ) : (
                <img
                    src={url}
                    alt=""
                    loading="lazy"
                    className="h-24 w-full object-cover"
                    onError={() => setFailed(true)}
                />
            )}
            <span className="border-t bg-card py-1 font-medium">{label}</span>
        </a>
    );
}
