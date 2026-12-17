import { SelectBox } from '@/components/app/select-box';
import { Form, Head, Link, usePage } from '@inertiajs/react';
import { PageHeader } from '@/components/app/page-header';
import InputError from '@/components/app/input-error';
import { ConfirmButton } from '@/components/app/confirm-button';
import { edit } from '@/routes/security';
import { update } from '@/routes/admin/settings';
export default function Settings({
    settings,
}: {
    settings: App.Data.Platform.PlatformSettingsData;
}) {
    const locked = Boolean(usePage().props.adminRequiresTwoFactor);
    return (
        <div className="mx-auto grid w-full max-w-3xl gap-6 p-4 sm:p-8">
            <Head title="Platform settings" />
            <PageHeader
                title="Platform settings"
                description={
                    <>
                        Changes apply across Roommah. Manage two-factor access
                        in{' '}
                        <Link href={edit()} className="underline">
                            Security
                        </Link>
                        .
                    </>
                }
            />
            <Form
                action={update()}
                className="grid justify-items-start gap-6 rounded-xl border p-6 text-sm"
            >
                {({ errors, processing, submit }) => (
                    <>
                        <label className="grid gap-2">
                            Go-live review
                            <SelectBox
                                disabled={locked}
                                className="rounded-md border bg-background p-2"
                                name="require_go_live_approval"
                                defaultValue={Number(
                                    settings.requireGoLiveApproval,
                                )}
                            >
                                <option value="1">
                                    Require administrator approval
                                </option>
                                <option value="0">
                                    Allow ready properties to go live
                                </option>
                            </SelectBox>
                            <InputError
                                message={errors.require_go_live_approval}
                            />
                        </label>
                        <label className="grid gap-2">
                            Media storage
                            <SelectBox
                                disabled={locked}
                                className="rounded-md border bg-background p-2"
                                name="media_disk"
                                defaultValue={settings.mediaDisk}
                            >
                                <option value="local">This server</option>
                                <option
                                    disabled={!settings.r2Configured}
                                    value="r2"
                                >
                                    Cloudflare R2
                                    {!settings.r2Configured &&
                                        ' (not configured)'}
                                </option>
                            </SelectBox>
                            <InputError message={errors.media_disk} />
                        </label>
                        <ConfirmButton
                            title="Save platform settings?"
                            description="This changes the approval and storage policies for all properties."
                            confirmLabel="Save changes"
                            disabled={locked || processing}
                            onConfirm={() => submit()}
                        >
                            Save changes
                        </ConfirmButton>
                    </>
                )}
            </Form>
        </div>
    );
}
