import type { HttpExceptionResponse } from '@inertiajs/core';
import { Form } from '@inertiajs/react';
import { AlertCircle } from 'lucide-react';
import { useState } from 'react';
import InputError from '@/components/app/input-error';
import PasswordInput from '@/components/password-input';
import TextLink from '@/components/text-link';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useAuthFlash } from '@/features/auth/use-auth-flash';
import { login } from '@/routes';
import type { RouteFormDefinition } from '@/wayfinder';

export type InvitationContextItem = {
    label: string;
    value: string;
};

type Props = {
    email: string;
    action: RouteFormDefinition<'post'>;
    submitLabel: string;
    contextItems: InvitationContextItem[];
};

function formatRateLimitMessage(response: HttpExceptionResponse): string {
    const retryAfter = response.headers['retry-after'];
    const seconds = retryAfter ? Number.parseInt(retryAfter, 10) : Number.NaN;

    if (Number.isFinite(seconds) && seconds > 0) {
        return `Too many attempts. Wait ${seconds} seconds and try again.`;
    }

    return 'Too many attempts. Wait a minute and try again.';
}

export default function InvitationAcceptForm({
    email,
    action,
    submitLabel,
    contextItems,
}: Props) {
    const [rateLimitError, setRateLimitError] = useState<string | null>(null);
    const flash = useAuthFlash();

    return (
        <div className="space-y-6">
            {contextItems.length > 0 && (
                <dl className="grid gap-2 rounded-lg border border-border bg-muted/50 px-4 py-3 text-sm">
                    {contextItems.map((item) => (
                        <div
                            key={item.label}
                            className="flex items-baseline justify-between gap-4"
                        >
                            <dt className="text-muted-foreground">
                                {item.label}
                            </dt>
                            <dd className="text-right font-medium text-foreground">
                                {item.value}
                            </dd>
                        </div>
                    ))}
                </dl>
            )}

            {rateLimitError && (
                <Alert variant="destructive">
                    <AlertCircle className="size-4" />
                    <AlertDescription>{rateLimitError}</AlertDescription>
                </Alert>
            )}

            {!rateLimitError && flash?.type === 'error' && (
                <Alert variant="destructive">
                    <AlertCircle className="size-4" />
                    <AlertDescription>{flash.message}</AlertDescription>
                </Alert>
            )}

            <Form
                {...action}
                resetOnError={['password', 'password_confirmation']}
                resetOnSuccess={['password', 'password_confirmation']}
                onStart={() => setRateLimitError(null)}
                onHttpException={(response) => {
                    if (response.status === 429) {
                        setRateLimitError(formatRateLimitMessage(response));

                        return false;
                    }
                }}
            >
                {({ processing, errors }) => (
                    <div className="grid gap-6">
                        <div className="grid gap-2">
                            <Label htmlFor="email">Email address</Label>
                            <Input
                                id="email"
                                type="email"
                                value={email}
                                readOnly
                                autoComplete="username"
                                spellCheck={false}
                                className="bg-muted/50 text-muted-foreground"
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="name">Full name</Label>
                            <Input
                                id="name"
                                name="name"
                                type="text"
                                required
                                autoFocus
                                autoComplete="name"
                                enterKeyHint="next"
                                placeholder="Your full name"
                                aria-invalid={Boolean(errors.name)}
                                aria-describedby={
                                    errors.name ? 'name-error' : undefined
                                }
                            />
                            <InputError id="name-error" message={errors.name} />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="password">Password</Label>
                            <PasswordInput
                                id="password"
                                name="password"
                                required
                                autoComplete="new-password"
                                enterKeyHint="next"
                                placeholder="Create a password"
                                aria-invalid={Boolean(errors.password)}
                                aria-describedby={
                                    errors.password
                                        ? 'password-error'
                                        : undefined
                                }
                            />
                            <InputError
                                id="password-error"
                                message={errors.password}
                            />
                        </div>

                        <div className="grid gap-2">
                            <Label htmlFor="password_confirmation">
                                Confirm password
                            </Label>
                            <PasswordInput
                                id="password_confirmation"
                                name="password_confirmation"
                                required
                                autoComplete="new-password"
                                enterKeyHint="done"
                                placeholder="Confirm your password"
                                aria-invalid={Boolean(
                                    errors.password_confirmation,
                                )}
                                aria-describedby={
                                    errors.password_confirmation
                                        ? 'password-confirmation-error'
                                        : undefined
                                }
                            />
                            <InputError
                                id="password-confirmation-error"
                                message={errors.password_confirmation}
                            />
                        </div>

                        <Button
                            type="submit"
                            className="mt-2 w-full"
                            disabled={processing}
                            data-test="accept-invitation-button"
                        >
                            {processing && <Spinner />}
                            {submitLabel}
                        </Button>
                    </div>
                )}
            </Form>

            <div className="space-x-1 text-center text-sm text-muted-foreground">
                <span>Already have an account?</span>
                <TextLink href={login()}>Log in</TextLink>
            </div>
        </div>
    );
}
