import { ClipboardCheck, Cloud, Globe, HardDrive } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import InputError from '@/components/app/input-error';
import { SettingsActions } from '@/features/admin/settings-actions';
import { useRefusableForm } from '@/hooks/use-refusable-form';
import { update } from '@/routes/admin/settings';

type Settings = App.Data.Platform.PlatformSettingsData;

export function PlatformSettingsForm({
    settings,
    locked,
}: {
    settings: Settings;
    locked: boolean;
}) {
    const form = useRefusableForm({
        require_go_live_approval: settings.requireGoLiveApproval,
        media_disk: settings.mediaDisk,
    });
    const approval = form.data.require_go_live_approval;
    const disk = form.data.media_disk;
    const disabled = locked || form.processing;

    return (
        <form
            className="grid min-w-0 gap-4"
            onSubmit={(event) => event.preventDefault()}
        >
            <fieldset
                disabled={disabled}
                className="grid min-w-0 gap-3 border-t pt-4"
            >
                <legend className="float-left w-full text-base font-semibold tracking-tight">
                    Go-live review
                </legend>
                <div className="grid gap-3 @2xl:grid-cols-2">
                    <Choice
                        name="require_go_live_approval"
                        icon={ClipboardCheck}
                        title="Require administrator approval"
                        description="An administrator must approve a property before it can go live."
                        checked={approval}
                        onChange={() =>
                            form.setData('require_go_live_approval', true)
                        }
                    />
                    <Choice
                        name="require_go_live_approval"
                        icon={Globe}
                        title="Allow self-service launch"
                        description="Owners can take their property live as soon as it meets all requirements."
                        checked={!approval}
                        onChange={() =>
                            form.setData('require_go_live_approval', false)
                        }
                    />
                </div>
                <InputError message={form.errors.require_go_live_approval} />
            </fieldset>
            <fieldset
                disabled={disabled}
                className="grid min-w-0 gap-3 border-t pt-4"
            >
                <legend className="float-left w-full text-base font-semibold tracking-tight">
                    Media storage
                </legend>
                <div className="grid gap-3 @2xl:grid-cols-2">
                    <Choice
                        name="media_disk"
                        icon={HardDrive}
                        title="This server"
                        description="Store new uploads on the server running Roommah."
                        checked={disk === 'local'}
                        onChange={() => form.setData('media_disk', 'local')}
                    />
                    <Choice
                        name="media_disk"
                        icon={Cloud}
                        title="Cloudflare R2"
                        description={
                            settings.r2Configured
                                ? 'Store new uploads in the configured R2 bucket.'
                                : 'Not configured. Set up R2 credentials on the server to use cloud storage.'
                        }
                        checked={disk === 'r2'}
                        disabled={!settings.r2Configured}
                        onChange={() => form.setData('media_disk', 'r2')}
                    />
                </div>
                <InputError message={form.errors.media_disk} />
            </fieldset>
            <InputError role="alert" message={form.refusal} />
            <SettingsActions
                locked={locked}
                dirty={form.isDirty}
                processing={form.processing}
                onDiscard={() => form.resetAndClearErrors()}
                onSave={() => form.send(update())}
            >
                {' '}
                These changes apply to every property.{' '}
                {approval !== settings.requireGoLiveApproval &&
                    (approval
                        ? 'Going live will require administrator approval. '
                        : 'Ready properties can go live without administrator approval. ')}
                {disk !== settings.mediaDisk &&
                    `New uploads will be stored on ${disk === 'local' ? 'this server' : 'Cloudflare R2'}.`}
            </SettingsActions>
        </form>
    );
}

function Choice({
    name,
    icon: Icon,
    title,
    description,
    checked,
    disabled,
    onChange,
}: {
    name: string;
    icon: LucideIcon;
    title: string;
    description: string;
    checked: boolean;
    disabled?: boolean;
    onChange: () => void;
}) {
    return (
        <label className="group flex cursor-pointer items-start gap-3 rounded-xl border bg-card p-4 shadow-xs transition-colors not-has-disabled:hover:border-primary/50 has-checked:border-primary has-checked:bg-primary/5 has-focus-visible:ring-2 has-focus-visible:ring-ring has-disabled:cursor-not-allowed">
            <span className="grid size-9 shrink-0 place-items-center rounded-lg bg-muted text-muted-foreground group-has-checked:bg-primary/10 group-has-checked:text-primary">
                <Icon aria-hidden className="size-4" />
            </span>
            <span className="grid flex-1 gap-1">
                <span className="text-sm font-medium">{title}</span>
                <span className="text-[13px] text-muted-foreground">
                    {description}
                </span>
            </span>
            <input
                type="radio"
                className="mt-0.5 size-4 shrink-0 accent-primary"
                name={name}
                checked={checked}
                disabled={disabled}
                onChange={onChange}
            />
        </label>
    );
}
