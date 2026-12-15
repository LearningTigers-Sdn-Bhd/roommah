import type { HttpExceptionResponse } from '@inertiajs/core';
import { Form } from '@inertiajs/react';
import { REGEXP_ONLY_DIGITS } from 'input-otp';
import { AlertCircle } from 'lucide-react';
import { useEffect, useState } from 'react';
import InputError from '@/components/app/input-error';
import TextLink from '@/components/text-link';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    InputOTP,
    InputOTPGroup,
    InputOTPSlot,
} from '@/components/ui/input-otp';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { useAuthFlash } from '@/features/auth/use-auth-flash';
import { login } from '@/routes';
import { resend, store } from '@/routes/login/otp';

const CODE_LENGTH = 6;

type Props = {
    resendInSeconds: number;
};

function parseRetryAfter(response: HttpExceptionResponse): number | null {
    const header = response.headers['retry-after'];

    if (!header) {
        return null;
    }

    const parsed = Number.parseInt(header, 10);

    return Number.isFinite(parsed) && parsed > 0 ? parsed : null;
}

function formatRateLimitMessage(seconds: number | null): string {
    if (seconds !== null) {
        return `Too many attempts. Wait ${seconds} seconds and try again.`;
    }

    return 'Too many attempts. Wait a minute and try again.';
}

export default function DeviceVerificationForm({ resendInSeconds }: Props) {
    const [code, setCode] = useState('');
    const [secondsLeft, setSecondsLeft] = useState(() =>
        Math.max(0, resendInSeconds),
    );
    const [rateLimitError, setRateLimitError] = useState<string | null>(null);
    const flash = useAuthFlash();

    useEffect(() => {
        setSecondsLeft(Math.max(0, resendInSeconds));
    }, [resendInSeconds]);

    useEffect(() => {
        if (secondsLeft <= 0) {
            return;
        }

        const timer = window.setInterval(() => {
            setSecondsLeft((current) => (current > 1 ? current - 1 : 0));
        }, 1000);

        return () => window.clearInterval(timer);
    }, [secondsLeft > 0]);

    return (
        <div className="space-y-6">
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

            {!rateLimitError && flash?.type === 'success' && (
                <div
                    role="status"
                    aria-live="polite"
                    className="rounded-lg border border-border bg-muted/50 px-4 py-3 text-center text-sm font-medium text-foreground"
                >
                    {flash.message}
                </div>
            )}

            <Form
                {...store.form()}
                className="space-y-4"
                onStart={() => setRateLimitError(null)}
                onError={() => setCode('')}
                onHttpException={(response) => {
                    if (response.status === 429) {
                        setRateLimitError(
                            formatRateLimitMessage(parseRetryAfter(response)),
                        );

                        return false;
                    }
                }}
            >
                {({ errors, processing }) => (
                    <>
                        <div className="flex flex-col items-center justify-center space-y-3 text-center">
                            <Label htmlFor="code" className="sr-only">
                                6-digit verification code
                            </Label>
                            <div className="flex w-full items-center justify-center">
                                <InputOTP
                                    id="code"
                                    name="code"
                                    maxLength={CODE_LENGTH}
                                    value={code}
                                    onChange={(value) => setCode(value)}
                                    disabled={processing}
                                    pattern={REGEXP_ONLY_DIGITS}
                                    inputMode="numeric"
                                    autoComplete="one-time-code"
                                    enterKeyHint="done"
                                    autoFocus
                                    aria-invalid={Boolean(errors.code)}
                                    aria-describedby={
                                        errors.code ? 'code-error' : 'code-hint'
                                    }
                                >
                                    <InputOTPGroup>
                                        {Array.from(
                                            { length: CODE_LENGTH },
                                            (_, index) => (
                                                <InputOTPSlot
                                                    key={index}
                                                    index={index}
                                                />
                                            ),
                                        )}
                                    </InputOTPGroup>
                                </InputOTP>
                            </div>
                            <p
                                id="code-hint"
                                className="text-xs text-muted-foreground"
                            >
                                Enter the 6-digit code from your email. Codes
                                expire after 15 minutes.
                            </p>
                            <InputError
                                id="code-error"
                                role="alert"
                                message={errors.code}
                            />
                        </div>

                        <Button
                            type="submit"
                            className="w-full"
                            disabled={processing}
                            data-test="verify-device-button"
                        >
                            {processing && <Spinner />}
                            Verify and continue
                        </Button>
                    </>
                )}
            </Form>

            <Form
                {...resend.form()}
                onStart={() => setRateLimitError(null)}
                onSuccess={(page) => {
                    const nextSeconds = page.props.resendInSeconds;

                    if (typeof nextSeconds === 'number') {
                        setSecondsLeft(Math.max(0, nextSeconds));
                    }
                }}
                onHttpException={(response) => {
                    if (response.status === 429) {
                        const retryAfter = parseRetryAfter(response);
                        setRateLimitError(formatRateLimitMessage(retryAfter));

                        if (retryAfter !== null) {
                            setSecondsLeft((current) =>
                                Math.max(current, retryAfter),
                            );
                        }

                        return false;
                    }
                }}
            >
                {({ processing }) => (
                    <Button
                        type="submit"
                        variant="outline"
                        className="w-full"
                        disabled={processing || secondsLeft > 0}
                        data-test="resend-device-code-button"
                    >
                        {processing && <Spinner />}
                        {secondsLeft > 0
                            ? `Resend code in ${secondsLeft}s`
                            : 'Send a new code'}
                    </Button>
                )}
            </Form>

            <div className="space-x-1 text-center text-sm text-muted-foreground">
                <span>Use a different account?</span>
                <TextLink href={login()}>Return to log in</TextLink>
            </div>
        </div>
    );
}
