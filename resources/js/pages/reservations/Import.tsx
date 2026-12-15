import { HttpNetworkError, HttpResponseError } from '@inertiajs/core';
import { Head, http, Link, usePage } from '@inertiajs/react';
import { ArrowLeft, Download, Upload } from 'lucide-react';
import { useState } from 'react';
import {
    preview as previewImport,
    store as storeImport,
} from '@/actions/App/Http/Controllers/FrontDesk/ArrivalImportController';
import { index as reservationsIndex } from '@/actions/App/Http/Controllers/Reservations/ReservationListController';
import InputError from '@/components/app/input-error';
import { PageHeader } from '@/components/app/page-header';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Textarea } from '@/components/ui/textarea';
import { importEligibility } from '@/features/reservations/import-eligibility';
import {
    importFormats,
    ImportPreview,
    type ArrivalPreview,
} from '@/features/reservations/import-preview';
import {
    ImportResult,
    type ArrivalResult,
} from '@/features/reservations/import-result';
import { usePermissions } from '@/hooks/use-permissions';

type Props = {
    supported_formats: (keyof typeof importFormats)[];
    max_rows: number;
    template_url: string;
    can_change_price: boolean;
};

export default function Import({
    supported_formats,
    max_rows,
    template_url,
    can_change_price,
}: Props) {
    const {
        currentProperty,
        supportAccess,
        propertyCurrency,
        currencyDecimals,
    } = usePage().props;
    const { can } = usePermissions();

    const [file, setFile] = useState<File | null>(null);
    const [reason, setReason] = useState('');
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const [preview, setPreview] = useState<ArrivalPreview | null>(null);
    const [result, setResult] = useState<ArrivalResult | null>(null);

    if (
        !currentProperty ||
        !propertyCurrency ||
        currencyDecimals === null ||
        !can('reservations.manage')
    ) {
        return null;
    }

    const writable =
        !supportAccess && currentProperty.status !== 'pending_approval';
    const property = currentProperty.code;
    const eligibility = preview
        ? importEligibility(preview, {
              manageGuests: can('guests.manage'),
              changePrice: can_change_price && can('reservations.change-price'),
              manualFolio: can('folio.manual'),
          })
        : null;

    async function sendFile(mode: 'preview' | 'commit') {
        if (!file || busy) return;
        setBusy(true);
        setError(null);
        const body = new FormData();
        body.append('file', file);
        if (mode === 'commit' && reason.trim()) {
            body.append('reason', reason.trim());
        }

        const route =
            mode === 'preview'
                ? previewImport(property)
                : storeImport(property);
        try {
            const response = await http.getClient().request({
                ...route,
                data: body,
                headers: { Accept: 'application/json' },
            });
            const parsed = JSON.parse(response.data) as {
                preview?: ArrivalPreview;
                result?: ArrivalResult;
            };
            if (mode === 'preview' && parsed.preview) {
                setPreview(parsed.preview);
                setResult(null);
            } else if (mode === 'commit' && parsed.result) {
                setResult(parsed.result);
                setPreview(null);
            }
        } catch (err) {
            if (err instanceof HttpResponseError) {
                const json = err.response.headers['content-type']?.includes(
                    'application/json',
                )
                    ? (JSON.parse(err.response.data) as {
                          message?: string;
                          errors?: Record<string, string[]>;
                      })
                    : {};
                const firstFieldError = json.errors
                    ? Object.values(json.errors)[0]?.[0]
                    : undefined;
                setError(
                    firstFieldError ??
                        json.message ??
                        `Import failed (${err.response.status}).`,
                );
            } else if (err instanceof HttpNetworkError) {
                setError('Connection lost. Please try again.');
            } else {
                throw err;
            }
        } finally {
            setBusy(false);
        }
    }

    return (
        <div className="mx-auto grid w-full max-w-7xl min-w-0 gap-6 px-4 py-6 sm:p-8">
            <Head title="Import reservations" />
            <PageHeader
                title="Import reservations"
                description={`Upload a CSV file (up to ${max_rows} rows). Supported formats: ${supported_formats.map((f) => importFormats[f] ?? f).join(', ')}.`}
                actions={
                    <div className="flex flex-wrap gap-2">
                        <Button asChild size="sm" variant="outline">
                            <a href={template_url}>
                                <Download />
                                Download template
                            </a>
                        </Button>
                        <Button asChild size="sm" variant="outline">
                            <Link href={reservationsIndex(property)}>
                                <ArrowLeft />
                                All reservations
                            </Link>
                        </Button>
                    </div>
                }
            />

            <Card className="min-w-0 gap-4 p-4">
                <Field>
                    <FieldLabel htmlFor="import_file">CSV file</FieldLabel>
                    <Input
                        id="import_file"
                        type="file"
                        accept=".csv,text/csv"
                        disabled={!writable || busy}
                        onChange={(e) => {
                            setFile(e.target.files?.[0] ?? null);
                            setPreview(null);
                            setResult(null);
                            setError(null);
                        }}
                    />
                </Field>
                <InputError role="alert" message={error ?? undefined} />
                <div className="flex flex-wrap gap-2">
                    <Button
                        type="button"
                        disabled={!writable || !file || busy}
                        onClick={() => void sendFile('preview')}
                    >
                        <Upload />
                        {busy && !preview ? 'Checking file…' : 'Preview import'}
                    </Button>
                </div>
            </Card>

            {preview && (
                <>
                    <ImportPreview
                        preview={preview}
                        currency={propertyCurrency}
                        decimals={currencyDecimals}
                    />
                    <Card className="min-w-0 gap-4 p-4">
                        {eligibility && eligibility.missing.length > 0 && (
                            <p
                                role="status"
                                className="text-sm text-destructive"
                            >
                                Missing permission to commit:{' '}
                                {eligibility.missing.join(', ')}.
                            </p>
                        )}
                        {eligibility?.requiresReason && (
                            <Field>
                                <FieldLabel htmlFor="import_reason">
                                    Reason for importing past stays
                                </FieldLabel>
                                <Textarea
                                    id="import_reason"
                                    required
                                    maxLength={500}
                                    value={reason}
                                    onChange={(e) => setReason(e.target.value)}
                                />
                            </Field>
                        )}
                        <div className="flex flex-wrap gap-2">
                            <Button
                                type="button"
                                disabled={
                                    !writable ||
                                    busy ||
                                    !eligibility?.canCommit ||
                                    (eligibility.requiresReason &&
                                        !reason.trim())
                                }
                                onClick={() => void sendFile('commit')}
                            >
                                {busy ? 'Importing…' : 'Import reservations'}
                            </Button>
                        </div>
                    </Card>
                </>
            )}

            {result && <ImportResult property={property} result={result} />}
        </div>
    );
}
