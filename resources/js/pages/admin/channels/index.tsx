import { Head, router, usePage } from '@inertiajs/react';
import type { ColumnDef } from '@tanstack/react-table';
import { ArrowDown, ArrowUp, Network, Pencil, Plus } from 'lucide-react';
import { useState } from 'react';
import { DataTable } from '@/components/app/data-table';
import { EmptyState } from '@/components/app/empty-state';
import { Hint } from '@/components/app/hint';
import { StatusBadge } from '@/components/app/status-badge';
import { Button } from '@/components/ui/button';
import { Switch } from '@/components/ui/switch';
import { ChannelDialog } from '@/features/admin/channel-dialog';
import { reorder } from '@/routes/admin/channels';
import { update as setActive } from '@/routes/admin/channels/active';

type OtaChannel = {
    id: number;
    code: string;
    name: string;
    channexCode: string | null;
    isConnectable: boolean;
    sortOrder: number;
    isActive: boolean;
    isOther: boolean;
};

export default function AdminChannelsIndex({
    channels,
}: {
    channels: OtaChannel[];
}) {
    const locked = Boolean(usePage().props.adminRequiresTwoFactor);
    // null is closed, 'new' adds, a channel edits it.
    const [editing, setEditing] = useState<OtaChannel | 'new' | null>(null);
    const [busy, setBusy] = useState(false);
    const visit = {
        preserveScroll: true,
        onStart: () => setBusy(true),
        onFinish: () => setBusy(false),
    };

    function move(index: number, delta: number) {
        const ids = channels.map((channel) => channel.id);
        [ids[index], ids[index + delta]] = [ids[index + delta], ids[index]];
        router.put(reorder.url(), { order: ids }, visit);
    }

    const columns: ColumnDef<OtaChannel>[] = [
        {
            accessorKey: 'name',
            header: 'Channel',
            cell: ({ row: { original: channel } }) => (
                <div className="flex items-center gap-3">
                    <span
                        aria-hidden="true"
                        className="grid size-9 shrink-0 place-items-center rounded-lg bg-primary/10 font-semibold text-primary"
                    >
                        {channel.name.charAt(0).toUpperCase()}
                    </span>
                    <div className="min-w-0">
                        <p className="font-medium">{channel.name}</p>
                        <p className="font-mono text-xs text-muted-foreground">
                            {channel.code}
                        </p>
                    </div>
                </div>
            ),
        },
        {
            accessorKey: 'channexCode',
            header: 'Connection',
            cell: ({ row }) =>
                row.original.channexCode ? (
                    <StatusBadge tone="success">
                        Channex · {row.original.channexCode}
                    </StatusBadge>
                ) : (
                    <StatusBadge tone="neutral">Manual</StatusBadge>
                ),
        },
        {
            id: 'active',
            header: 'Available',
            cell: ({ row: { original: channel } }) => (
                <Switch
                    checked={channel.isActive}
                    disabled={busy || locked}
                    aria-label={`Offer ${channel.name} to properties`}
                    onCheckedChange={(active) =>
                        router.put(setActive.url(channel.id), { active }, visit)
                    }
                />
            ),
        },
        ...(locked
            ? []
            : [
                  {
                      id: 'actions',
                      header: () => (
                          <span className="block text-right">Actions</span>
                      ),
                      cell: ({ row: { original: channel, index } }) => (
                          <div className="flex justify-end gap-2">
                              <Button
                                  size="icon"
                                  variant="ghost"
                                  className="size-8"
                                  aria-label={`Move ${channel.name} up`}
                                  disabled={busy || index === 0}
                                  onClick={() => move(index, -1)}
                              >
                                  <ArrowUp />
                              </Button>
                              <Button
                                  size="icon"
                                  variant="ghost"
                                  className="size-8"
                                  aria-label={`Move ${channel.name} down`}
                                  disabled={
                                      busy || index === channels.length - 1
                                  }
                                  onClick={() => move(index, 1)}
                              >
                                  <ArrowDown />
                              </Button>
                              <Hint label="Edit">
                                  <Button
                                      size="icon"
                                      variant="outline"
                                      className="size-8"
                                      aria-label={`Edit ${channel.name}`}
                                      disabled={channel.isOther}
                                      onClick={() => setEditing(channel)}
                                  >
                                      <Pencil />
                                  </Button>
                              </Hint>
                          </div>
                      ),
                  } satisfies ColumnDef<OtaChannel>,
              ]),
    ];

    return (
        <div className="grid min-w-0 grid-cols-1 gap-3 py-4">
            <Head title="OTA channels" />
            <header className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 className="text-[22px] font-semibold tracking-tight">
                        OTA channels
                    </h1>
                    <p className="text-[13px] text-muted-foreground">
                        The travel agencies properties can connect to, in the
                        order they see them.
                    </p>
                </div>
                {!locked && (
                    <Button
                        className="h-9 rounded-lg"
                        onClick={() => setEditing('new')}
                    >
                        <Plus />
                        Add channel
                    </Button>
                )}
            </header>
            <DataTable
                label="OTA channels"
                columns={columns}
                data={channels}
                getRowId={(row) => String(row.id)}
                empty={
                    <EmptyState
                        icon={Network}
                        title="No OTA channels yet"
                        description="Add one to make it available to properties."
                    />
                }
            />
            <ChannelDialog
                key={editing === 'new' ? 'new' : editing?.id}
                open={editing !== null}
                channel={editing === 'new' ? undefined : (editing ?? undefined)}
                onClose={() => setEditing(null)}
            />
        </div>
    );
}
