import { Head, http, Link } from '@inertiajs/react';
import { ArrowLeft, Download, Plus, Trash2, Upload } from 'lucide-react';
import { useRef, useState } from 'react';
import InputError from '@/components/app/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    SignInMessageDialog,
    signInMessage,
} from '@/features/admin/sign-in-message-dialog';
import { useJsonForm } from '@/hooks/use-json-form';
import { index } from '@/routes/admin/partners';
import { importMethod, store, template } from '@/routes/admin/partners/bulk';

type Row = { partner_name: string; name: string; email: string };

const empty = (): Row => ({ partner_name: '', name: '', email: '' });
const fields = [
    ['partner_name', 'Partner name', 'text'],
    ['name', 'User name', 'text'],
    ['email', 'Email', 'email'],
] as const;

export default function PartnersBulk({ maxRows }: { maxRows: number }) {
    const form = useJsonForm<{ rows: Row[] }>({ rows: [empty()] });
    const [added, setAdded] = useState<string | null>(null);
    const [fileError, setFileError] = useState<string>();
    const picker = useRef<HTMLInputElement>(null);
    const rows = form.data.rows;
    const errors = form.errors as Record<string, string | undefined>;

    async function upload(file: File) {
        setFileError(undefined);
        const data = new FormData();
        data.append('file', file);
        try {
            const response = await http.getClient().request({
                ...importMethod(),
                data,
                headers: { Accept: 'application/json' },
            });
            const read = (JSON.parse(response.data) as { rows: Row[] }).rows;
            form.clearErrors();
            form.setData('rows', read.length ? read : [empty()]);
        } catch (error) {
            const body = (error as { response?: { data?: string } }).response
                ?.data;
            setFileError(
                (body && (JSON.parse(body) as { message?: string }).message) ||
                    'The file could not be uploaded. Try again.',
            );
        }
    }

    return (
        <div className="@container grid min-w-0 grid-cols-1 gap-3 py-4">
            <Head title="Bulk add partners" />
            <Link
                href={index()}
                className="inline-flex w-fit items-center gap-1.5 text-[13px] font-medium text-primary hover:underline"
            >
                <ArrowLeft className="size-3.5" />
                Partners
            </Link>
            <header className="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h1 className="text-[22px] font-semibold tracking-tight">
                        Bulk add partners
                    </h1>
                    <p className="text-[13px] text-muted-foreground">
                        Up to {maxRows} rows. All are added, or none.
                    </p>
                </div>
                <div className="flex gap-2">
                    <Button asChild variant="outline">
                        <a href={template.url()} download>
                            <Download />
                            Template
                        </a>
                    </Button>
                    <Button
                        variant="outline"
                        onClick={() => picker.current?.click()}
                    >
                        <Upload />
                        Upload CSV or XLSX
                    </Button>
                    <input
                        ref={picker}
                        type="file"
                        accept=".csv,.xlsx"
                        className="hidden"
                        onChange={(event) => {
                            const file = event.target.files?.[0];
                            if (file) void upload(file);
                            event.target.value = '';
                        }}
                    />
                </div>
            </header>
            <InputError role="alert" message={fileError} />
            <form
                className="grid gap-3"
                onSubmit={(event) => {
                    event.preventDefault();
                    form.send(store(), (body) => {
                        setAdded(signInMessage(body));
                        form.setData('rows', [empty()]);
                    });
                }}
            >
                {rows.map((row, i) => (
                    <div
                        key={i}
                        className="grid items-start gap-2 @2xl:grid-cols-[1fr_1fr_1fr_auto]"
                    >
                        {fields.map(([field, label, type]) => (
                            <div key={field} className="grid gap-1">
                                <Input
                                    type={type}
                                    aria-label={`${label}, row ${i + 1}`}
                                    placeholder={label}
                                    autoComplete="off"
                                    className="h-9"
                                    value={row[field]}
                                    disabled={form.processing}
                                    required
                                    onChange={(event) =>
                                        form.setData(
                                            'rows',
                                            rows.map((item, at) =>
                                                at === i
                                                    ? {
                                                          ...item,
                                                          [field]:
                                                              event.target
                                                                  .value,
                                                      }
                                                    : item,
                                            ),
                                        )
                                    }
                                />
                                <InputError
                                    message={errors[`rows.${i}.${field}`]}
                                />
                            </div>
                        ))}
                        <Button
                            type="button"
                            size="icon"
                            variant="outline"
                            aria-label={`Remove row ${i + 1}`}
                            disabled={rows.length === 1 || form.processing}
                            onClick={() => {
                                form.clearErrors();
                                form.setData(
                                    'rows',
                                    rows.filter((_, at) => at !== i),
                                );
                            }}
                        >
                            <Trash2 />
                        </Button>
                    </div>
                ))}
                <InputError role="alert" message={form.refusal} />
                <div className="flex flex-wrap justify-between gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        disabled={rows.length >= maxRows}
                        onClick={() => form.setData('rows', [...rows, empty()])}
                    >
                        <Plus />
                        Add row
                    </Button>
                    <Button type="submit" disabled={form.processing}>
                        {form.processing
                            ? 'Adding…'
                            : `Add ${rows.length} ${rows.length === 1 ? 'partner' : 'partners'}`}
                    </Button>
                </div>
            </form>
            <SignInMessageDialog
                message={added}
                onClose={() => setAdded(null)}
            />
        </div>
    );
}
