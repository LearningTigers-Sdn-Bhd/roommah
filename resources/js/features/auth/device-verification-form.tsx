import PasswordInput from '@/components/password-input';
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
import {
    rateLimitMessage,
    retryAfterSeconds,
} from '@/features/auth/rate-limit';
import { login } from '@/routes';
import { resend, store } from '@/routes/login/otp';

const CODE_LENGTH = 6;

type Props = {
    resendInSeconds: number;
    initialPassword?: boolean;
};

export default function DeviceVerificationForm({
    resendInSeconds,
    initialPassword,
}: Props) {
    const [code, setCode] = useState('');
    const [secondsLeft, setSecondsLeft] = useState(() =>
        Math.max(0, resendInSeconds),
    );
    const [rateLimitError, setRateLimitError] = useState<string | null>(null);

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

            <Form
                {...store.form()}
                className="space-y-4"
                onStart={() => setRateLimitError(null)}
                onError={(errors) => {
                    if (errors.code) setCode('');
                }}
                onHttpException={(response) => {
                    if (response.status === 429) {
                        setRateLimitError(
                            rateLimitMessage(retryAfterSeconds(response)),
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

                        {initialPassword && (
                            <>
                                <div className="grid gap-2">
                                    <Label htmlFor="password">
                                        New password
                                    </Label>
                                    <PasswordInput
                                        id="password"
                                        name="password"
                                        autoComplete="new-password"
                                        toggleTabIndex={0}
                                        required
                                    />
                                    <InputError message={errors.password} />
                                </div>
                                <div className="grid gap-2">
                                    <Label htmlFor="password_confirmation">
                                        Confirm new password
                                    </Label>
                                    <PasswordInput
                                        id="password_confirmation"
                                        name="password_confirmation"
                                        autoComplete="new-password"
                                        toggleTabIndex={0}
                                        required
                                    />
                                </div>
                            </>
                        )}
                        <Button
                            type="submit"
                            className="w-full"
                            disabled={processing}
                            data-test="verify-device-button"
                        >
                            {processing && <Spinner />}
                            {initialPassword
                                ? 'Save password and sign in'
                                : 'Verify and continue'}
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
                        const retryAfter = retryAfterSeconds(response);
                        setRateLimitError(rateLimitMessage(retryAfter));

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
