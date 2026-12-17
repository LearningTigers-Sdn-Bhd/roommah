import { ArrowLeft, ArrowRight, Pencil } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Switch } from '@/components/ui/switch';
import type { Amenity } from '@/features/admin/amenity-editor';

type Props = {
    amenity: Amenity;
    /** Shown in search results, where cards from several categories mix. */
    showCategory: boolean;
    busy: boolean;
    /** Present while reordering: the arrows replace edit and the switch. */
    move?: { up?: () => void; down?: () => void };
    /** Both absent when this admin cannot make changes. */
    onActive?: (active: boolean) => void;
    onEdit?: () => void;
};

export function AmenityCard({
    amenity,
    showCategory,
    busy,
    move,
    onActive,
    onEdit,
}: Props) {
    const icon = {
        size: 'icon',
        variant: 'ghost',
        className: 'size-8 text-muted-foreground',
    } as const;
    const note = [
        showCategory ? amenity.category : '',
        amenity.active ? '' : 'Retired',
    ]
        .filter(Boolean)
        .join(' · ');

    return (
        <li
            className={`flex min-h-14 items-center gap-2 rounded-xl border py-2 pr-2 pl-3 ${amenity.active ? 'bg-card shadow-xs' : 'border-dashed bg-muted/40'}`}
        >
            <div className="min-w-0 flex-1">
                <p
                    className={`text-sm font-medium wrap-anywhere ${amenity.active ? '' : 'text-muted-foreground'}`}
                >
                    {amenity.name}
                </p>
                {note && (
                    <p className="text-xs text-muted-foreground">{note}</p>
                )}
            </div>
            {move ? (
                <div className="flex">
                    <Button
                        {...icon}
                        aria-label={`Move ${amenity.name} earlier`}
                        disabled={busy || !move.up}
                        onClick={move.up}
                    >
                        <ArrowLeft />
                    </Button>
                    <Button
                        {...icon}
                        aria-label={`Move ${amenity.name} later`}
                        disabled={busy || !move.down}
                        onClick={move.down}
                    >
                        <ArrowRight />
                    </Button>
                </div>
            ) : (
                <>
                    {onEdit && (
                        <Button
                            {...icon}
                            aria-label={`Edit ${amenity.name}`}
                            onClick={onEdit}
                        >
                            <Pencil />
                        </Button>
                    )}
                    <Switch
                        aria-label={`${amenity.name} is available`}
                        title={amenity.active ? 'Available' : 'Retired'}
                        checked={amenity.active}
                        disabled={!onActive || busy}
                        onCheckedChange={onActive}
                    />
                </>
            )}
        </li>
    );
}
