import { CompanySelect } from '@/components/app/company-select';
import { DateRangePicker } from '@/components/app/date-range-picker';
import { EnumSelect } from '@/components/app/enum-select';
import InputError from '@/components/app/input-error';
import { Card } from '@/components/ui/card';
import { Field, FieldLabel } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import type { BookingSourceOption } from '@/features/reservations/create-types';

export function CreateStaySection({
    today,
    arrivalDate,
    departureDate,
    bookingSourceId,
    externalReference,
    companyId,
    sources,
    companies,
    errors,
    onChange,
}: {
    today: string;
    arrivalDate: string;
    departureDate: string;
    bookingSourceId: string;
    externalReference: string;
    companyId: string;
    sources: BookingSourceOption[];
    companies: { id: number; name: string; market: string | null }[];
    errors: Record<string, string | undefined>;
    onChange: (patch: {
        arrival_date?: string;
        departure_date?: string;
        booking_source_id?: string;
        external_reference?: string;
        company_id?: string;
    }) => void;
}) {
    const selectedSource = sources.find(
        (s) => String(s.id) === bookingSourceId,
    );

    return (
        <Card className="min-w-0 gap-4 p-4 text-sm">
            <h2 className="text-base font-semibold">Stay & source</h2>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field>
                    <FieldLabel asChild>
                        <span>Stay dates</span>
                    </FieldLabel>
                    <DateRangePicker
                        label="Stay dates"
                        businessDate={today}
                        value={
                            arrivalDate
                                ? {
                                      from: arrivalDate,
                                      to: departureDate || null,
                                  }
                                : null
                        }
                        onValueChange={(range) =>
                            onChange({
                                arrival_date: range?.from ?? '',
                                departure_date: range?.to ?? '',
                            })
                        }
                    />
                    <InputError
                        role="alert"
                        message={errors.arrival_date ?? errors.departure_date}
                    />
                </Field>
                <Field>
                    <FieldLabel htmlFor="booking_source_id">
                        Booking source
                    </FieldLabel>
                    <EnumSelect
                        id="booking_source_id"
                        value={bookingSourceId}
                        options={sources.map((s) => ({
                            value: String(s.id),
                            label: s.name,
                        }))}
                        onValueChange={(v) =>
                            onChange({ booking_source_id: v })
                        }
                    />
                    <InputError
                        role="alert"
                        message={errors.booking_source_id}
                    />
                </Field>
                {companies.length > 0 && (
                    <Field>
                        <FieldLabel asChild>
                            <span>
                                Company
                                {selectedSource?.requires_company
                                    ? ''
                                    : ' (optional)'}
                            </span>
                        </FieldLabel>
                        <CompanySelect
                            companies={companies}
                            value={companyId}
                            allowNone={!selectedSource?.requires_company}
                            onValueChange={(v) => onChange({ company_id: v })}
                        />
                        <InputError role="alert" message={errors.company_id} />
                    </Field>
                )}
                {selectedSource?.requires_external_reference && (
                    <Field>
                        <FieldLabel htmlFor="external_reference">
                            OTA booking number
                        </FieldLabel>
                        <Input
                            id="external_reference"
                            required
                            value={externalReference}
                            onChange={(e) =>
                                onChange({ external_reference: e.target.value })
                            }
                        />
                        <InputError
                            role="alert"
                            message={errors.external_reference}
                        />
                    </Field>
                )}
            </div>
        </Card>
    );
}
