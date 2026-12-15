import { OfficePage } from '@/components/app/office-page';
import { AuditControls } from '@/features/night-audit/audit-controls';
import { Readiness } from '@/features/night-audit/readiness';
import { RunSummary } from '@/features/night-audit/run-summary';
import type { AuditPanel } from '@/features/night-audit/types';
import { useSetupAccess } from '@/hooks/use-setup-access';
export default function Panel({ panel }: { panel: AuditPanel }) {
    const { editable } = useSetupAccess('night-audit.run');
    return (
        <OfficePage
            title="Night audit"
            description="Review stays and charges before closing the business date."
        >
            <AuditControls
                key={
                    panel.business_date?.id +
                    ':' +
                    panel.audit?.attempt +
                    ':' +
                    panel.status
                }
                panel={panel}
            />
            {panel.audit && <RunSummary run={panel.audit} />}
            {panel.business_date && (
                <Readiness
                    groups={panel.groups}
                    editable={editable && panel.business_date.status === 'open'}
                />
            )}
            {panel.previous_result && (
                <details className="grid gap-3">
                    <summary className="cursor-pointer font-semibold">
                        Last completed audit ·{' '}
                        {panel.previous_result.business_date}
                    </summary>
                    <RunSummary run={panel.previous_result} />
                </details>
            )}
        </OfficePage>
    );
}
