import { ChevronDown, Download } from 'lucide-react';
import { DateText } from '@/components/app/date-text';
import { PageHeader } from '@/components/app/page-header';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuTrigger,
    DropdownMenuContent,
    DropdownMenuLabel,
    DropdownMenuItem,
} from '@/components/ui/dropdown-menu';
import { print, exportMethod } from '@/routes/housekeeping';
import type { HousekeepingBoard } from './room-board';
export function BoardHeader({
    board,
    property,
    locked,
    room_ids,
    selected,
    count,
}: {
    board: HousekeepingBoard;
    property: string;
    locked: boolean;
    room_ids: number[] | undefined;
    selected: boolean;
    count: number;
}) {
    return (
        <>
            <PageHeader
                actions={
                    <DropdownMenu>
                        <DropdownMenuTrigger asChild>
                            <Button
                                variant="outline"
                                disabled={
                                    !count ||
                                    (!!room_ids && room_ids.length > 500)
                                }
                            >
                                <Download />
                                Export
                                <ChevronDown />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                            <DropdownMenuLabel>
                                {count} {selected ? 'selected' : 'visible'}{' '}
                                rooms
                            </DropdownMenuLabel>
                            <DropdownMenuItem asChild>
                                <a
                                    target="_blank"
                                    rel="noreferrer"
                                    href={print.url(property, {
                                        query: { room_ids },
                                    })}
                                >
                                    Print PDF
                                </a>
                            </DropdownMenuItem>
                            {(['xlsx', 'csv'] as const).map((format) => (
                                <DropdownMenuItem key={format} asChild>
                                    <a
                                        href={exportMethod.url(property, {
                                            query: { room_ids, format },
                                        })}
                                    >
                                        {format === 'xlsx'
                                            ? 'Excel workbook'
                                            : 'CSV file'}
                                    </a>
                                </DropdownMenuItem>
                            ))}
                        </DropdownMenuContent>
                    </DropdownMenu>
                }
                title="Housekeeping"
                description={
                    <>
                        <DateText value={board.date} /> · {board.counts.total}{' '}
                        {board.counts.total === 1 ? 'room' : 'rooms'}
                    </>
                }
            />
            {locked && (
                <p role="status" className="text-sm text-muted-foreground">
                    Withdraw the go-live request before changing setup.
                </p>
            )}
        </>
    );
}
