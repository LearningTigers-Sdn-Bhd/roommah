import { useForm } from '@inertiajs/react';
import {
    cancel,
    noShow,
    reinstate,
} from '@/actions/App/Http/Controllers/FrontDesk/UnitCancellationController';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import type { Detail, Unit } from '@/features/reservations/detail-access';
import { DetailDialog } from '@/features/reservations/detail-dialog';
import { DetailField } from '@/features/reservations/detail-field';

export function UnitPolicyDialog({
    detail,
    unit,
    mode,
    onClose,
}: {
    detail: Detail;
    unit: Unit;
    mode: 'cancel' | 'no_show' | 'reinstate';
    onClose: () => void;
}) {
    const unitParams = { ...detail.params, unit: unit.id };
    const form = useForm({
        reason: '',
        do_not_charge: false,
        remove_add_ons: false,
    });
    const config = {
        cancel: {
            title: `Cancel stay #${unit.id}`,
            description: 'Cancel this stay unit and release its room nights.',
            label: 'Cancel stay',
            action: cancel(unitParams),
        },
        no_show: {
            title: `Mark stay #${unit.id} as no-show`,
            description: 'Mark this stay unit as a no-show.',
            label: 'Mark no-show',
            action: noShow(unitParams),
        },
        reinstate: {
            title: `Reinstate stay #${unit.id}`,
            description: 'Restore this stay unit back to confirmed status.',
            label: 'Reinstate stay',
            action: reinstate(unitParams),
        },
    }[mode];

    return (
        <DetailDialog
            title={config.title}
            description={config.description}
            label={config.label}
            form={form}
            action={config.action}
            fields={['reason', 'do_not_charge', 'remove_add_ons']}
            onClose={onClose}
        >
            <DetailField
                id="policy_reason"
                label="Reason"
                error={form.errors.reason}
            >
                <Textarea
                    id="policy_reason"
                    maxLength={500}
                    required={mode === 'reinstate'}
                    value={form.data.reason}
                    onChange={(e) => form.setData('reason', e.target.value)}
                />
            </DetailField>
            {mode !== 'reinstate' && detail.waive && (
                <Label
                    htmlFor="do_not_charge"
                    className="flex items-center gap-2 font-normal"
                >
                    <Checkbox
                        id="do_not_charge"
                        checked={form.data.do_not_charge}
                        onCheckedChange={(checked) =>
                            form.setData('do_not_charge', checked === true)
                        }
                    />
                    Waive policy fee
                </Label>
            )}
            {mode !== 'reinstate' && (
                <Label
                    htmlFor="remove_add_ons"
                    className="flex items-center gap-2 font-normal"
                >
                    <Checkbox
                        id="remove_add_ons"
                        checked={form.data.remove_add_ons}
                        onCheckedChange={(checked) =>
                            form.setData('remove_add_ons', checked === true)
                        }
                    />
                    Remove unposted add-ons
                </Label>
            )}
        </DetailDialog>
    );
}
