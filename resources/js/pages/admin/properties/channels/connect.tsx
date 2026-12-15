import { HttpResponseError } from '@inertiajs/core';
import { Head, http, Link, useForm, usePage } from '@inertiajs/react';
import { useState } from 'react';
import InputError from '@/components/app/input-error';
import { PageHeader } from '@/components/app/page-header';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { show as channelsShow } from '@/routes/admin/properties/channels';
import { store, test } from '@/routes/admin/properties/channels/connect';

type Field = {
    name: string;
    type: 'boolean' | 'select' | 'integer' | 'string';
    label: string;
    hint: string | null;
    placeholder: string | null;
    options: { value?: string; id?: string; title?: string; label?: string }[];
    default: string | number | boolean | null;
    required: boolean;
    hiddenWhenField: string | null;
    hiddenWhenValue: string | number | boolean | null;
};

type Props = {
    propertyCode: string;
    ota: { id: number; name: string };
    fields: Field[];
    values: Record<string, string | number | boolean | null>;
};

export default function AdminChannelConnect({
    propertyCode,
    ota,
    fields,
    values,
}: Props) {
    const locked = Boolean(usePage().props.adminRequiresTwoFactor);
    const initial: Record<string, string | number | boolean> = {};
    for (const f of fields) {
        const val = values[f.name] ?? f.default;
        initial[f.name] =
            f.type === 'boolean' ? Boolean(val) : val !== null ? val : '';
    }

    const form = useForm<{ input: Record<string, string | number | boolean> }>({
        input: initial,
    });
    const [testing, setTesting] = useState(false);
    const [testResult, setTestResult] = useState<{
        ok: boolean;
        message: string;
    } | null>(null);

    function setField(name: string, value: string | number | boolean) {
        form.setData('input', { ...form.data.input, [name]: value });
    }

    async function runTest() {
        setTesting(true);
        setTestResult(null);
        try {
            const response = await http.getClient().request({
                ...test({ property: propertyCode, ota: ota.id }),
                data: { input: form.data.input },
                headers: { Accept: 'application/json' },
            });
            setTestResult(JSON.parse(response.data));
        } catch (err) {
            const res = err instanceof HttpResponseError ? err.response : null;
            const msg = res?.headers['content-type']?.includes(
                'application/json',
            )
                ? JSON.parse(res.data).message
                : 'Connection test failed.';
            setTestResult({ ok: false, message: msg });
        } finally {
            setTesting(false);
        }
    }

    function submit(e: React.FormEvent) {
        e.preventDefault();
        form.submit(store({ property: propertyCode, ota: ota.id }));
    }

    const visibleFields = fields.filter(
        (f) =>
            !f.hiddenWhenField ||
            form.data.input[f.hiddenWhenField] !== f.hiddenWhenValue,
    );

    return (
        <main className="mx-auto grid w-full max-w-3xl min-w-0 gap-6 p-4 sm:p-8">
            <Head title={`Connect ${ota.name}`} />
            <div className="text-sm">
                <Link href={channelsShow(propertyCode)} className="underline">
                    Back to channels ({propertyCode})
                </Link>
            </div>
            <PageHeader
                title={`Connect ${ota.name}`}
                description="Enter the Channex adapter settings for this property. OTA login passwords are never stored."
            />

            <form
                onSubmit={submit}
                className="grid gap-4 rounded-xl border p-5"
            >
                {visibleFields.map((field) => (
                    <div key={field.name} className="grid gap-1.5">
                        {field.type === 'boolean' ? (
                            <label className="flex items-center gap-2 text-sm font-medium">
                                <Checkbox
                                    checked={Boolean(
                                        form.data.input[field.name],
                                    )}
                                    disabled={locked || form.processing}
                                    onCheckedChange={(checked) =>
                                        setField(field.name, Boolean(checked))
                                    }
                                />
                                {field.label}
                            </label>
                        ) : (
                            <>
                                <Label htmlFor={`field-${field.name}`}>
                                    {field.label}
                                    {field.required ? ' *' : ''}
                                </Label>
                                {field.type === 'select' ? (
                                    <select
                                        id={`field-${field.name}`}
                                        className="rounded-md border bg-background px-3 py-2 text-sm"
                                        value={String(
                                            form.data.input[field.name] ?? '',
                                        )}
                                        onChange={(e) =>
                                            setField(field.name, e.target.value)
                                        }
                                        disabled={locked || form.processing}
                                        required={field.required}
                                    >
                                        <option value="">Select…</option>
                                        {field.options.map((opt) => {
                                            const val = String(
                                                opt.value ?? opt.id ?? '',
                                            );
                                            return (
                                                <option key={val} value={val}>
                                                    {opt.label ??
                                                        opt.title ??
                                                        val}
                                                </option>
                                            );
                                        })}
                                    </select>
                                ) : (
                                    <Input
                                        id={`field-${field.name}`}
                                        type={
                                            field.type === 'integer'
                                                ? 'number'
                                                : 'text'
                                        }
                                        value={String(
                                            form.data.input[field.name] ?? '',
                                        )}
                                        onChange={(e) =>
                                            setField(field.name, e.target.value)
                                        }
                                        disabled={locked || form.processing}
                                        required={field.required}
                                    />
                                )}
                            </>
                        )}
                        {field.hint && (
                            <p className="text-xs text-muted-foreground">
                                {field.hint}
                            </p>
                        )}
                        <InputError
                            message={
                                (form.errors as Record<string, string>)[
                                    `input.${field.name}`
                                ]
                            }
                        />
                    </div>
                ))}

                {testResult && (
                    <p
                        className={`rounded-md border p-3 text-sm ${testResult.ok ? 'border-emerald-300 bg-emerald-50 text-emerald-950 dark:bg-emerald-950 dark:text-emerald-100' : 'border-destructive/40 bg-destructive/10 text-destructive'}`}
                        role="status"
                    >
                        {testResult.message}
                    </p>
                )}

                <div className="flex flex-wrap gap-2 pt-2">
                    <Button
                        type="button"
                        variant="outline"
                        disabled={locked || testing || form.processing}
                        onClick={() => void runTest()}
                    >
                        {testing ? 'Testing…' : 'Test connection'}
                    </Button>
                    <Button
                        type="submit"
                        disabled={locked || testing || form.processing}
                    >
                        {form.processing ? 'Connecting…' : 'Connect channel'}
                    </Button>
                </div>
            </form>
        </main>
    );
}
