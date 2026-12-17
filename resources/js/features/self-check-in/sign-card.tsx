import { SelectBox } from '@/components/app/select-box';
import { useRef, useState } from 'react';
import type { PointerEvent } from 'react';
import { Button } from '@/components/ui/button';
import InputError from '@/components/app/input-error';
import { sign } from '@/routes/self-check-in/registration';
import { GuestField } from './guest-field';
import { useGuestRequest } from '@/hooks/use-guest-request';
export function SignCard({
    property,
    terms,
    marketing,
    disabled,
    onSigned,
    onLanguage,
}: {
    property: string;
    terms: App.Data.SelfCheckIn.GuestRegistrationTermsData;
    marketing: boolean;
    disabled: boolean;
    onSigned: (value: App.Data.SelfCheckIn.GuestRegistrationData) => void;
    onLanguage: (locale: string) => void;
}) {
    const canvas = useRef<HTMLCanvasElement>(null);
    const [drawn, setDrawn] = useState(false);
    const { send, pending, message, errors } = useGuestRequest();
    function stroke(event: PointerEvent<HTMLCanvasElement>) {
        const pad = event.currentTarget;
        const ctx = pad.getContext('2d');
        if (!ctx) return;
        const rect = pad.getBoundingClientRect();
        const x = ((event.clientX - rect.left) * pad.width) / rect.width;
        const y = ((event.clientY - rect.top) * pad.height) / rect.height;
        if (event.type === 'pointerdown') {
            pad.setPointerCapture(event.pointerId);
            ctx.beginPath();
            ctx.moveTo(x, y);
        } else if (pad.hasPointerCapture(event.pointerId)) {
            ctx.lineWidth = 3;
            ctx.lineCap = 'round';
            ctx.lineTo(x, y);
            ctx.stroke();
            setDrawn(true);
        }
    }
    return (
        <form
            className="border-t pt-4"
            autoComplete="off"
            onSubmit={async (e) => {
                e.preventDefault();
                if (
                    !canvas.current ||
                    !drawn ||
                    !window.confirm(
                        'Sign this registration? Only the front desk can make changes afterwards.',
                    )
                )
                    return;
                const data = new FormData(e.currentTarget);
                const result =
                    await send<App.Data.SelfCheckIn.GuestRegistrationData>(
                        sign(property),
                        {
                            locale: terms.locale,
                            expected_terms_id: terms.id,
                            ticks: data.getAll('ticks'),
                            consent: data.has('consent'),
                            marketing_consent: data.has('marketing'),
                            signature: canvas.current.toDataURL(),
                            signer_name: data.get('signer_name'),
                        },
                    );
                if (result) onSigned(result);
            }}
        >
            <fieldset className="grid min-w-0 gap-4" disabled={pending}>
                <legend className="mb-3 font-semibold">
                    Terms and signature · version {terms.version}
                </legend>
                {terms.locales.length > 1 && (
                    <label className="grid gap-2">
                        Language
                        <SelectBox
                            className="rounded-md border bg-background px-3"
                            value={terms.locale}
                            onChange={(e) => onLanguage(e.target.value)}
                        >
                            {terms.locales.map((l) => (
                                <option key={l} value={l}>
                                    {l === 'ms' ? 'Bahasa Malaysia' : 'English'}
                                </option>
                            ))}
                        </SelectBox>
                    </label>
                )}
                {/* TermsRenderer strips raw HTML and unsafe links before publishing. */}
                <div
                    className="space-y-2 text-muted-foreground [&_a]:underline [&_li]:ml-5 [&_li]:list-disc"
                    dangerouslySetInnerHTML={{ __html: terms.html }}
                />
                {terms.items.map((item) => (
                    <label
                        key={item.position}
                        className="flex items-start gap-2"
                    >
                        <input
                            className="mt-1 size-4 shrink-0"
                            type="checkbox"
                            required
                            name="ticks"
                            value={item.position}
                        />
                        {item.text}
                    </label>
                ))}
                <label>
                    <input type="checkbox" name="consent" required /> I agree to
                    these terms and confirm my details are correct.
                </label>
                {marketing && (
                    <label>
                        <input type="checkbox" name="marketing" /> Send me
                        offers and news (optional).
                    </label>
                )}
                <GuestField
                    label="Signer’s full name"
                    name="signer_name"
                    required
                    errors={errors}
                />
                <p>
                    Draw your signature below. If you cannot draw here, ask the
                    front desk to help you sign.
                </p>
                <canvas
                    ref={canvas}
                    width={720}
                    height={260}
                    className="w-full touch-none rounded-lg border bg-white"
                    aria-label="Draw signature"
                    onPointerDown={stroke}
                    onPointerMove={stroke}
                />
                <Button
                    type="button"
                    variant="outline"
                    onClick={() => {
                        canvas.current
                            ?.getContext('2d')
                            ?.clearRect(0, 0, 720, 260);
                        setDrawn(false);
                    }}
                >
                    Clear signature
                </Button>
                <InputError role="alert" message={message} />
                {disabled && <p>Save your identification before signing.</p>}
                <Button disabled={disabled || !drawn}>Sign registration</Button>
            </fieldset>
        </form>
    );
}
