import { Head, Link, router, useForm } from '@inertiajs/react';
import { RefreshCw, RotateCcw, ShieldCheck } from 'lucide-react';
import {
    connect,
    enabled as setEnabledAction,
    map as mapLockAction,
    retry as retryAction,
    sync as syncAction,
    test as testAction,
} from '@/actions/App/Http/Controllers/DoorLocks/DoorLockSettingsController';
import { DateText } from '@/components/app/date-text';
import { EmptyState } from '@/components/app/empty-state';
import { EnumSelect } from '@/components/app/enum-select';
import { FormSection } from '@/components/app/form-section';
import InputError from '@/components/app/input-error';
import { index as doorLocksRoute } from '@/routes/property/settings/door-locks';
import { PageHeader } from '@/components/app/page-header';
import { PropertySettingsNav } from '@/components/app/property-settings-nav';
import { StatusBadge } from '@/components/app/status-badge';
import PasswordInput from '@/components/password-input';
import { Button } from '@/components/ui/button';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Switch } from '@/components/ui/switch';
import { useSetupAccess } from '@/hooks/use-setup-access';

type ConnectionInfo = {
    username: string;
    enabled: boolean;
    lastSyncedAt: string | null;
};

type LockRow = {
    id: number;
    roomId: number | null;
    name: string;
    batteryPercent: number | null;
    hasGateway: boolean;
    available: boolean;
};

type RoomOption = {
    id: number;
    number: string;
};

type PasscodeRow = {
    id: number;
    doorLockId: number;
    reservationId: number;
    reservationUnitId: number;
    status: string;
    failure: string | null;
    validFrom: string;
    validUntil: string;
};

type Props = {
    connection: ConnectionInfo | null;
    locks: LockRow[];
    rooms: RoomOption[];
    passcodes: {
        data: PasscodeRow[];
        currentPage: number;
        lastPage: number;
        total: number;
    };
};

export default function PropertySettingsDoorLocks({
    connection,
    locks,
    rooms,
    passcodes,
}: Props) {
    const { propertyCode, locked, editable } =
        useSetupAccess('settings.manage');
    const connectForm = useForm({
        username: connection?.username ?? '',
        password: '',
    });

    const roomOptions = [
        { value: '__none__', label: 'Unassigned' },
        ...rooms.map((r) => ({
            value: String(r.id),
            label: `Room ${r.number}`,
        })),
    ];

    return (
        <div className="mx-auto grid w-full max-w-6xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Door locks" />
            <PropertySettingsNav />
            <PageHeader
                title="Door locks (TTLock)"
                description="Connect TTLock, map locks to rooms and monitor automatic stay PINs. Stored passwords are never shown back."
                actions={
                    editable &&
                    connection && (
                        <div className="flex flex-wrap gap-2">
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={() =>
                                    router.post(
                                        testAction.url(propertyCode),
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                <ShieldCheck className="size-4" />
                                Test connection
                            </Button>
                            <Button
                                type="button"
                                size="sm"
                                onClick={() =>
                                    router.post(
                                        syncAction.url(propertyCode),
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                <RefreshCw className="size-4" />
                                Sync locks
                            </Button>
                        </div>
                    )
                }
            />
            {locked && (
                <p role="status" className="text-sm text-muted-foreground">
                    Withdraw the go-live request before changing setup.
                </p>
            )}

            <FormSection
                title="TTLock account"
                description={
                    connection
                        ? `Connected as ${connection.username}. Enter credentials again only to rotate or reconnect.`
                        : 'Enter your TTLock account username and password to connect.'
                }
            >
                <div className="space-y-4">
                    {connection && (
                        <div className="flex flex-wrap items-center justify-between gap-3 rounded-md border p-3 text-sm">
                            <div className="space-y-0.5">
                                <p className="font-medium">
                                    Automatic stay door access
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {connection.lastSyncedAt ? (
                                        <>
                                            Last synced{' '}
                                            <DateText
                                                value={connection.lastSyncedAt}
                                            />
                                        </>
                                    ) : (
                                        'Not synced yet'
                                    )}
                                </p>
                            </div>
                            <Switch
                                disabled={!editable}
                                checked={connection.enabled}
                                aria-label="Enable automatic door access"
                                onCheckedChange={(v) =>
                                    router.put(
                                        setEnabledAction.url(propertyCode),
                                        { enabled: v },
                                        { preserveScroll: true },
                                    )
                                }
                            />
                        </div>
                    )}

                    {editable && (
                        <form
                            noValidate
                            className="grid gap-3 sm:grid-cols-3"
                            onSubmit={(event) => {
                                event.preventDefault();
                                if (connectForm.processing) return;
                                connectForm.submit(connect(propertyCode), {
                                    preserveScroll: true,
                                    onSuccess: () =>
                                        connectForm.reset('password'),
                                });
                            }}
                        >
                            <Field>
                                <FieldLabel htmlFor="ttlock-user">
                                    TTLock username
                                </FieldLabel>
                                <Input
                                    id="ttlock-user"
                                    autoComplete="off"
                                    value={connectForm.data.username}
                                    onChange={(e) =>
                                        connectForm.setData(
                                            'username',
                                            e.target.value,
                                        )
                                    }
                                    required
                                />
                                <InputError
                                    message={connectForm.errors.username}
                                />
                            </Field>
                            <Field>
                                <FieldLabel htmlFor="ttlock-pass">
                                    TTLock password
                                </FieldLabel>
                                <PasswordInput
                                    id="ttlock-pass"
                                    autoComplete="new-password"
                                    value={connectForm.data.password}
                                    onChange={(e) =>
                                        connectForm.setData(
                                            'password',
                                            e.target.value,
                                        )
                                    }
                                    required
                                />
                                <InputError
                                    message={connectForm.errors.password}
                                />
                            </Field>
                            <div className="flex items-end">
                                <Button
                                    type="submit"
                                    disabled={connectForm.processing}
                                >
                                    {connection ? 'Reconnect' : 'Connect'}
                                </Button>
                            </div>
                        </form>
                    )}
                </div>
            </FormSection>

            <FormSection title={`Locks (${locks.length})`}>
                {locks.length === 0 ? (
                    <EmptyState
                        title="No locks synced"
                        description="Connect your TTLock account and sync locks to map them to rooms."
                    />
                ) : (
                    <div className="divide-y rounded-md border">
                        {locks.map((lock) => (
                            <div
                                key={lock.id}
                                className="flex flex-wrap items-center justify-between gap-3 p-3 text-sm"
                            >
                                <div className="space-y-0.5">
                                    <p className="font-medium">{lock.name}</p>
                                    <div className="flex flex-wrap gap-1.5 text-xs text-muted-foreground">
                                        {lock.batteryPercent !== null && (
                                            <span>
                                                Battery {lock.batteryPercent}%
                                            </span>
                                        )}
                                        <StatusBadge
                                            tone={
                                                lock.hasGateway
                                                    ? 'success'
                                                    : 'warning'
                                            }
                                        >
                                            {lock.hasGateway
                                                ? 'Gateway'
                                                : 'No gateway'}
                                        </StatusBadge>
                                        {!lock.available && (
                                            <StatusBadge tone="danger">
                                                Unavailable
                                            </StatusBadge>
                                        )}
                                    </div>
                                </div>
                                <div className="w-48">
                                    <EnumSelect
                                        aria-label={`Room for ${lock.name}`}
                                        disabled={!editable}
                                        value={
                                            lock.roomId !== null
                                                ? String(lock.roomId)
                                                : '__none__'
                                        }
                                        options={roomOptions}
                                        onValueChange={(value) =>
                                            router.put(
                                                mapLockAction.url({
                                                    property: propertyCode,
                                                    doorLock: lock.id,
                                                }),
                                                {
                                                    room_id:
                                                        value === '__none__'
                                                            ? null
                                                            : Number(value),
                                                },
                                                { preserveScroll: true },
                                            )
                                        }
                                    />
                                </div>
                            </div>
                        ))}
                    </div>
                )}
            </FormSection>

            <FormSection title={`Recent PIN activity (${passcodes.total})`}>
                {passcodes.data.length === 0 ? (
                    <EmptyState title="No door PINs issued yet" />
                ) : (
                    <div className="divide-y rounded-md border text-sm">
                        {passcodes.data.map((pin) => (
                            <div
                                key={pin.id}
                                className="flex flex-wrap items-center justify-between gap-3 p-3"
                            >
                                <div className="space-y-0.5">
                                    <div className="flex items-center gap-2">
                                        <StatusBadge
                                            tone={
                                                pin.status === 'active'
                                                    ? 'success'
                                                    : pin.status.includes(
                                                            'failed',
                                                        )
                                                      ? 'danger'
                                                      : 'neutral'
                                            }
                                        >
                                            <span className="capitalize">
                                                {pin.status.replaceAll(
                                                    '_',
                                                    ' ',
                                                )}
                                            </span>
                                        </StatusBadge>
                                        <span className="text-xs text-muted-foreground">
                                            <DateText value={pin.validFrom} /> –{' '}
                                            <DateText value={pin.validUntil} />
                                        </span>
                                    </div>
                                    {pin.failure && (
                                        <p className="text-xs text-destructive">
                                            {pin.failure}
                                        </p>
                                    )}
                                </div>
                                {editable && pin.status.includes('failed') && (
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() =>
                                            router.post(
                                                retryAction.url({
                                                    property: propertyCode,
                                                    reservation:
                                                        pin.reservationId,
                                                    unit: pin.reservationUnitId,
                                                }),
                                                {},
                                                { preserveScroll: true },
                                            )
                                        }
                                    >
                                        <RotateCcw className="size-4" />
                                        Retry
                                    </Button>
                                )}
                            </div>
                        ))}
                    </div>
                )}
                {passcodes.lastPage > 1 && (
                    <div className="flex items-center justify-between gap-2 text-sm">
                        <span className="text-muted-foreground">
                            Page {passcodes.currentPage} of {passcodes.lastPage}
                        </span>
                        <div className="flex gap-2">
                            {passcodes.currentPage > 1 && (
                                <Button asChild size="sm" variant="outline">
                                    <Link
                                        preserveScroll
                                        href={doorLocksRoute.url(propertyCode, {
                                            query: {
                                                passcodes_page:
                                                    passcodes.currentPage - 1,
                                            },
                                        })}
                                    >
                                        Previous
                                    </Link>
                                </Button>
                            )}
                            {passcodes.currentPage < passcodes.lastPage && (
                                <Button asChild size="sm" variant="outline">
                                    <Link
                                        preserveScroll
                                        href={doorLocksRoute.url(propertyCode, {
                                            query: {
                                                passcodes_page:
                                                    passcodes.currentPage + 1,
                                            },
                                        })}
                                    >
                                        Next
                                    </Link>
                                </Button>
                            )}
                        </div>
                    </div>
                )}
            </FormSection>
        </div>
    );
}
