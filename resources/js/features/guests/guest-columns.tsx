import { Columns3 } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuCheckboxItem,
    DropdownMenuContent,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';

const storageKey = 'guests.hidden-columns';

// shortcut: the choice is per browser, not shared per property; use a saved report layout if teams need one.
export function useColumns() {
    const [hidden, setHidden] = useState<string[]>(() => {
        try {
            const saved = window.localStorage.getItem(storageKey);
            return saved ? (JSON.parse(saved) as string[]) : ['created_at'];
        } catch {
            return ['created_at'];
        }
    });
    function toggle(key: string) {
        const next = hidden.includes(key)
            ? hidden.filter((one) => one !== key)
            : [...hidden, key];
        setHidden(next);
        window.localStorage.setItem(storageKey, JSON.stringify(next));
    }
    return { hidden, toggle };
}

export function ColumnsMenu({
    keys,
    labels,
    hidden,
    onToggle,
}: {
    keys: string[];
    labels: Record<string, string>;
    hidden: string[];
    onToggle: (key: string) => void;
}) {
    return (
        <DropdownMenu modal={false}>
            <DropdownMenuTrigger asChild>
                <Button type="button" variant="outline">
                    <Columns3 /> Columns
                </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end">
                {keys.map((key) => (
                    <DropdownMenuCheckboxItem
                        key={key}
                        checked={!hidden.includes(key)}
                        onSelect={(event) => event.preventDefault()}
                        onCheckedChange={() => onToggle(key)}
                    >
                        {labels[key]}
                    </DropdownMenuCheckboxItem>
                ))}
            </DropdownMenuContent>
        </DropdownMenu>
    );
}
