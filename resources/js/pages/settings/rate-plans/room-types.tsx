import { Head, Link, useForm, usePage } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { index } from '@/actions/App/Http/Controllers/Rates/RatePlanController';
import { update } from '@/actions/App/Http/Controllers/Rates/RatePlanRoomTypeController';
import InputError from '@/components/app/input-error';
import { PageHeader } from '@/components/app/page-header';
import { SaveBar } from '@/components/app/save-bar';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { RatePlanTabs } from '@/features/rates/rate-plan-tabs';
import type {
    RatePlanItem,
    RatePlanRoomTypeChoice,
} from '@/features/rates/rate-plan-types';
import { usePermissions } from '@/hooks/use-permissions';

type Props = {
    ratePlan: RatePlanItem;
    roomTypes: RatePlanRoomTypeChoice[];
};

export default function RatePlanRoomTypes({ ratePlan, roomTypes }: Props) {
    const { currentProperty, supportAccess } = usePage().props;
    const { can } = usePermissions();

    const form = useForm({
        room_type_ids: roomTypes.filter((r) => r.selected).map((r) => r.id),
    });

    if (!currentProperty || !can('settings.manage')) return null;

    const property = currentProperty.code;
    const editable =
        !supportAccess && currentProperty.status !== 'pending_approval';

    return (
        <div className="mx-auto grid w-full max-w-5xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title={`Room types · ${ratePlan.name}`} />
            <PageHeader
                title={ratePlan.name}
                description="Choose which room types this rate plan sells."
                actions={
                    <Button asChild size="sm" variant="outline">
                        <Link href={index(property)}>
                            <ArrowLeft />
                            All rate plans
                        </Link>
                    </Button>
                }
            />
            <RatePlanTabs
                property={property}
                ratePlanId={ratePlan.id}
                usesChildPrices={ratePlan.usesChildPrices}
                isDayUse={ratePlan.pricingBasis === 'day_use'}
            />

            <form
                className="grid min-w-0 gap-6"
                onSubmit={(e) => {
                    e.preventDefault();
                    if (!editable || form.processing) return;
                    form.submit(update({ property, ratePlan: ratePlan.id }), {
                        preserveScroll: true,
                    });
                }}
            >
                <Card className="min-w-0 divide-y p-0 text-sm">
                    {roomTypes.map((rt) => {
                        const checked = form.data.room_type_ids.includes(rt.id);
                        return (
                            <Label
                                key={rt.id}
                                htmlFor={`rt-${rt.id}`}
                                className="flex items-start justify-between gap-3 p-4 font-normal"
                            >
                                <span className="flex items-start gap-3">
                                    <Checkbox
                                        id={`rt-${rt.id}`}
                                        disabled={!editable || !rt.eligible}
                                        checked={checked}
                                        onCheckedChange={(on) =>
                                            form.setData(
                                                'room_type_ids',
                                                on === true
                                                    ? [
                                                          ...form.data
                                                              .room_type_ids,
                                                          rt.id,
                                                      ]
                                                    : form.data.room_type_ids.filter(
                                                          (id) => id !== rt.id,
                                                      ),
                                            )
                                        }
                                    />
                                    <span className="space-y-0.5">
                                        <span className="block font-medium">
                                            {rt.name}
                                        </span>
                                        {rt.reason && (
                                            <span className="block text-xs text-muted-foreground">
                                                {rt.reason}
                                            </span>
                                        )}
                                    </span>
                                </span>
                                <span className="text-xs text-muted-foreground capitalize">
                                    {rt.sellUnit}
                                </span>
                            </Label>
                        );
                    })}
                </Card>
                <InputError role="alert" message={form.errors.room_type_ids} />
                {editable && (
                    <SaveBar
                        processing={form.processing}
                        disabled={!form.isDirty}
                        label="Save room types"
                        onCancel={() => form.reset()}
                    />
                )}
            </form>
        </div>
    );
}
