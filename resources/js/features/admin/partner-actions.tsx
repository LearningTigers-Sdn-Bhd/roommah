import { router } from '@inertiajs/react';
import { CirclePause, CirclePlay, RotateCcw, Send } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { ReactNode } from 'react';
import { ConfirmButton } from '@/components/app/confirm-button';
import { Button } from '@/components/ui/button';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { toast } from 'sonner';
import { reset } from '@/routes/admin/partners/passwords';
import { useJsonForm } from '@/hooks/use-json-form';
import { signInMessage } from '@/features/admin/sign-in-message-dialog';
import { resend, status as setStatus } from '@/routes/admin/partners';

export type PartnerRow = {
    id: number;
    name: string;
    status: 'invited' | 'active' | 'suspended' | 'revoked';
    email: string | null;
    propertyCount: number;
    invitationExpiresAt: string | null;
};

export function PartnerActions({
    partner,
    onShowSignIn,
}: {
    partner: PartnerRow;
    onShowSignIn: (message: string) => void;
}) {
    const [busy, setBusy] = useState(false);
    const options = {
        preserveScroll: true,
        onStart: () => setBusy(true),
        onFinish: () => setBusy(false),
    };
    const change = (next: string) =>
        router.put(
            setStatus.url({ partner: partner.id, status: next }),
            {},
            options,
        );

    const form = useJsonForm({});
    const resetPassword = () =>
        form.send(reset(partner.id), (body) =>
            onShowSignIn(signInMessage(body)),
        );
    useEffect(() => {
        if (form.refusal) toast.error(form.refusal);
    }, [form.refusal]);
    const icon = {
        size: 'icon',
        variant: 'outline',
        className: 'size-8',
        disabled: busy,
    } as const;

    return (
        <div className="flex justify-end gap-2">
            {partner.status === 'invited' && (
                <Hint label="Resend invite">
                    <Button
                        {...icon}
                        aria-label={`Resend invite to ${partner.name}`}
                        onClick={() =>
                            router.post(resend.url(partner.id), {}, options)
                        }
                    >
                        <Send />
                    </Button>
                </Hint>
            )}
            {partner.status === 'active' && (
                <Hint label="New temporary password">
                    <ConfirmButton
                        {...icon}
                        aria-label={`New temporary password for ${partner.name}`}
                        title={`Reset the password of ${partner.name}?`}
                        description="Their current password stops working and they are signed out. You get a new sign-in message, shown once."
                        confirmLabel="Reset password"
                        onConfirm={resetPassword}
                    >
                        <RotateCcw />
                    </ConfirmButton>
                </Hint>
            )}
            {partner.status === 'active' && (
                <Hint label="Suspend">
                    <ConfirmButton
                        {...icon}
                        className="size-8 text-destructive hover:text-destructive"
                        aria-label={`Suspend ${partner.name}`}
                        title={`Suspend ${partner.name}?`}
                        description="Suspends partner portal access and blocks support access until reactivated."
                        confirmLabel="Suspend"
                        onConfirm={() => change('suspended')}
                    >
                        <CirclePause />
                    </ConfirmButton>
                </Hint>
            )}
            {partner.status === 'suspended' && (
                <Hint label="Activate">
                    <ConfirmButton
                        {...icon}
                        aria-label={`Activate ${partner.name}`}
                        title={`Reactivate ${partner.name}?`}
                        description="Restores partner portal access."
                        confirmLabel="Activate"
                        onConfirm={() => change('active')}
                    >
                        <CirclePlay />
                    </ConfirmButton>
                </Hint>
            )}
        </div>
    );
}

function Hint({ label, children }: { label: string; children: ReactNode }) {
    return (
        <Tooltip>
            <TooltipTrigger asChild>{children}</TooltipTrigger>
            <TooltipContent>{label}</TooltipContent>
        </Tooltip>
    );
}
