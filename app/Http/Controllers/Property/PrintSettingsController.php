<?php

declare(strict_types=1);

namespace App\Http\Controllers\Property;

use App\Actions\Property\UpdatePrintSettings;
use App\Enums\Property\PdfFont;
use App\Enums\Property\PdfFontSize;
use App\Enums\Property\PdfTableStyle;
use App\Http\Controllers\Controller;
use App\Http\Requests\Property\UpdatePrintSettingsRequest;
use App\Models\Property\PrintSetting;
use App\Models\Property\Property;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

/**
 * Staff printing settings for property PDFs (invoices, receipts, booking summaries).
 */
final class PrintSettingsController extends Controller
{
    public function edit(Property $property): InertiaResponse
    {
        $setting = PrintSetting::forProperty($property);

        return Inertia::render('settings/printing/edit', [
            'settings' => [
                'font' => $setting->font->value,
                'font_size' => $setting->font_size->value,
                'table_style' => $setting->table_style->value,
                'show_logo' => $setting->show_logo,
                'show_address' => $setting->show_address,
                'show_contact' => $setting->show_contact,
                'show_registration_number' => $setting->show_registration_number,
                'show_tin' => $setting->show_tin,
                'footer_text' => $setting->footer_text,
                'show_unit_on_lines' => $setting->show_unit_on_lines,
                'nightly_breakdown' => $setting->nightly_breakdown,
                'tax_breakdown' => $setting->tax_breakdown,
                'show_amount_in_words' => $setting->show_amount_in_words,
                'show_signature_lines' => $setting->show_signature_lines,
                'bank_details' => $setting->bank_details,
                'tax_ids' => $setting->taxes->pluck('id')->map(static fn (mixed $id): int => (int) $id)->values()->all(),
            ],
            'taxes' => $property->taxes()
                ->orderByDesc('enabled')
                ->orderBy('name')
                ->orderBy('id')
                ->get(['id', 'name', 'registration_number', 'enabled'])
                ->toArray(),
            'options' => [
                'fonts' => PdfFont::options(),
                'font_sizes' => PdfFontSize::options(),
                'table_styles' => PdfTableStyle::options(),
            ],
        ]);
    }

    public function update(
        UpdatePrintSettingsRequest $request,
        Property $property,
        UpdatePrintSettings $updatePrintSettings,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $taxIds = array_key_exists('tax_ids', $validated)
            ? array_values(array_map(intval(...), $validated['tax_ids']))
            : null;
        unset($validated['tax_ids']);

        $updatePrintSettings($user, $property, $validated, $taxIds);

        Toast::success(__('Print settings saved.'));

        return back();
    }
}
