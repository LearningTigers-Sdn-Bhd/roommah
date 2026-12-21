import { useState } from 'react';
import InputError from '@/components/app/input-error';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import type { AuditPanel } from '@/features/night-audit/types';
import { useJsonForm } from '@/hooks/use-json-form';
import { run } from '@/routes/night-audit';

/** The sheet's footer button. Key it by date, attempt and force, so the request body stays current. */
export function RunAudit({
    code,
    panel,
    force,
    onAccepted,
}: {
    code: string;
    panel: AuditPanel;
    force: boolean;
    onAccepted: () => void;
}) {
    const form = useJsonForm<Record<string, string | number | boolean>>({
        business_date_id: panel.business_date!.id,
        ...(panel.can_resume && panel.audit
            ? { resume_attempt: panel.audit.attempt }
            : force
              ? { force: true, reason: '' }
              : {}),
    });
    const [sent, setSent] = useState(false);
    const reason = String(form.data.reason ?? '');

    return (
        <form
            className="grid gap-3"
            onSubmit={(event) => {
                event.preventDefault();
                form.send(run(code), () => {
                    setSent(true);
                    onAccepted();
                });
            }}
        >
            {force && (
                <label className="grid gap-2 text-sm font-medium">
                    Reason
                    <Textarea
                        required
                        maxLength={500}
                        placeholder="Why the audit runs before it is ready"
                        value={reason}
                        onChange={(event) =>
                            form.setData('reason', event.target.value)
                        }
                        aria-invalid={!!form.errors.reason}
                    />
                </label>
            )}
            <InputError
                role="alert"
                message={form.refusal || Object.values(form.errors).join(' ')}
            />
            <Button
                variant={force ? 'destructive' : 'default'}
                className="justify-self-end"
                disabled={
                    form.processing ||
                    sent ||
                    (!panel.can_run && !panel.can_resume && !force) ||
                    (force && !reason.trim())
                }
            >
                {form.processing && <Spinner />}
                {panel.can_resume
                    ? 'Resume audit'
                    : force
                      ? 'Force close'
                      : 'Run audit'}
            </Button>
        </form>
    );
}
