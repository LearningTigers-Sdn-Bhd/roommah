import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { AssignUnitForm } from '@/features/unit-owners/assign-unit-form';
import { OwnershipRow } from '@/features/unit-owners/ownership-row';
import type { OwnableRoom, UnitOwnerRow } from '@/features/unit-owners/types';

export function OwnerUnitsDialog({
    property,
    owner,
    rooms,
    defaultShare,
    today,
    onClose,
}: {
    property: string;
    owner: UnitOwnerRow;
    rooms: OwnableRoom[];
    defaultShare: string | null;
    today: string;
    onClose: () => void;
}) {
    return (
        <Dialog
            open
            onOpenChange={(open) => {
                if (!open) onClose();
            }}
        >
            <DialogContent className="max-h-[92dvh] gap-5 overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Units of {owner.name}</DialogTitle>
                    <DialogDescription>
                        The rooms this owner is paid for, the dates and the
                        owner's share of revenue.
                    </DialogDescription>
                </DialogHeader>
                {owner.units.length > 0 ? (
                    <ul className="divide-y rounded-lg border">
                        {owner.units.map((unit) => (
                            <OwnershipRow
                                key={unit.contractId}
                                property={property}
                                ownerId={owner.id}
                                unit={unit}
                                today={today}
                            />
                        ))}
                    </ul>
                ) : (
                    <p className="text-sm text-muted-foreground">
                        No units yet. Assign the first one below.
                    </p>
                )}
                <AssignUnitForm
                    // Starts empty again once a unit is assigned.
                    key={owner.units.length}
                    property={property}
                    ownerId={owner.id}
                    rooms={rooms}
                    defaultShare={defaultShare}
                    today={today}
                />
            </DialogContent>
        </Dialog>
    );
}
