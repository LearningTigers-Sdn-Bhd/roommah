import { Copy, KeyRound } from 'lucide-react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Textarea } from '@/components/ui/textarea';
import { useClipboard } from '@/hooks/use-clipboard';

/** `message` holds new passwords that the server cannot show again. */
export function SignInMessageDialog({
    message,
    onClose,
}: {
    message: string | null;
    onClose: () => void;
}) {
    const [, copy] = useClipboard();

    return (
        <Dialog
            open={message !== null}
            onOpenChange={(open) => !open && onClose()}
        >
            <DialogContent
                className="sm:max-w-[580px]"
                onInteractOutside={(event) => event.preventDefault()}
            >
                <DialogHeader icon={<KeyRound />}>
                    <DialogTitle>Sign-in details</DialogTitle>
                    <DialogDescription>
                        Copy this now. The password is shown only once. Send
                        each partner only their own block.
                    </DialogDescription>
                </DialogHeader>
                <Textarea
                    aria-label="Sign-in message"
                    readOnly
                    rows={10}
                    value={message ?? ''}
                    className="font-mono text-xs"
                />
                <DialogFooter>
                    <Button variant="outline" onClick={onClose}>
                        Close
                    </Button>
                    <Button
                        onClick={async () => {
                            if (await copy(message ?? ''))
                                toast.success('Copied');
                            else toast.error('Select the text and copy it.');
                        }}
                    >
                        <Copy />
                        Copy message
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}

export const signInMessage = (body: string) =>
    (JSON.parse(body) as { message: string }).message;
