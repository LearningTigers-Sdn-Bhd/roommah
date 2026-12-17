import { usePage } from '@inertiajs/react';
import { Check, Copy, KeyRound } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useClipboard } from '@/hooks/use-clipboard';

/** Shows a new signing secret once. It comes as flash data, so Back cannot bring it up again. */
export function WebhookSecretDialog() {
    const secret = usePage().flash.webhookSecret as string | undefined;
    const [closed, setClosed] = useState<string>();
    const [copied, copy] = useClipboard();

    return (
        <Dialog
            open={Boolean(secret) && secret !== closed}
            onOpenChange={(open) => !open && setClosed(secret)}
        >
            <DialogContent>
                <DialogHeader icon={<KeyRound />}>
                    <DialogTitle>Copy the signing secret</DialogTitle>
                    <DialogDescription>
                        It is not shown again. Put it in the receiving system
                        now.
                    </DialogDescription>
                </DialogHeader>
                <code className="rounded-lg border bg-muted/40 p-3 font-mono text-xs break-all">
                    {secret}
                </code>
                <DialogFooter>
                    <Button
                        type="button"
                        variant="outline"
                        onClick={() => setClosed(secret)}
                    >
                        Done
                    </Button>
                    <Button
                        type="button"
                        onClick={() => void copy(secret ?? '')}
                    >
                        {copied === secret ? <Check /> : <Copy />}
                        {copied === secret ? 'Copied' : 'Copy'}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
