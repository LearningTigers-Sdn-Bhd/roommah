<?php

declare(strict_types=1);

namespace App\Actions\EInvoice;

use App\Enums\EInvoice\EInvoiceEnvironment;
use App\Exceptions\ActionRefused;
use App\Models\EInvoice\PropertyEInvoiceSetting;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\EInvoice\DocumentSigner;
use App\Services\EInvoice\SupplierDetails;
use Illuminate\Support\Facades\DB;

/**
 * Saves the settings. A blank secret keeps the saved one. A certificate or key is checked with OpenSSL before it is kept.
 */
final class SaveEInvoiceSettings
{
    public function __construct(private readonly SupplierDetails $supplier) {}

    /** @param  array<string, mixed>  $input */
    public function __invoke(User $actor, Property $property, array $input): PropertyEInvoiceSetting
    {
        return DB::transaction(function () use ($property, $input): PropertyEInvoiceSetting {
            $settings = PropertyEInvoiceSetting::query()->firstOrCreate(['property_id' => $property->id], ['environment' => EInvoiceEnvironment::Offline]);
            $settings = PropertyEInvoiceSetting::query()->whereKey($settings->id)->lockForUpdate()->firstOrFail();

            $environment = EInvoiceEnvironment::from((string) $input['environment']);
            if ($environment === EInvoiceEnvironment::Production && ! (bool) ($input['live_confirmed'] ?? false)) {
                throw ActionRefused::because(__('Confirm that this property goes live with LHDN before choosing production.'), 'live_not_confirmed');
            }

            $details = [
                'supplier_name' => $input['supplier_name'] ?? null,
                'supplier_tin' => $input['supplier_tin'] ?? null,
                'supplier_brn' => $input['supplier_brn'] ?? null,
                'supplier_msic' => $input['supplier_msic'] ?? null,
                'supplier_email' => $input['supplier_email'] ?? null,
                'supplier_phone' => $input['supplier_phone'] ?? null,
                'supplier_address_line1' => $input['supplier_address_line1'] ?? null,
                'supplier_city' => $input['supplier_city'] ?? null,
                'supplier_postcode' => $input['supplier_postcode'] ?? null,
                'supplier_state_code' => $input['supplier_state_code'] ?? null,
            ];
            $settings->fill($details);
            $settings->fill([
                'environment' => $environment,
                'enabled' => (bool) ($input['enabled'] ?? false),
                'consolidation_enabled' => (bool) ($input['consolidation_enabled'] ?? false),
                'client_id' => $input['client_id'] ?? $settings->client_id,
                'live_confirmed_at' => $environment === EInvoiceEnvironment::Production ? ($settings->live_confirmed_at ?? now()) : $settings->live_confirmed_at,
            ]);

            if (filled($input['client_secret'] ?? null)) {
                $settings->client_secret = (string) $input['client_secret'];
            }
            if (filled($input['certificate'] ?? null)) {
                $settings->certificate = $this->certificate((string) $input['certificate']);
            }
            if (filled($input['private_key'] ?? null)) {
                $settings->private_key = $this->privateKey((string) $input['private_key']);
            }

            if (filled($settings->certificate) && filled($settings->private_key)
                && ! openssl_x509_check_private_key((string) $settings->certificate, (string) $settings->private_key)) {
                throw ActionRefused::because(__('The private key does not belong to this certificate. Upload the matching pair.'), 'certificate_key_mismatch');
            }

            if ($settings->enabled && $this->supplier->missing($settings) !== []) {
                throw ActionRefused::because(__('Complete the hotel details before switching e-invoices on.'), 'details_missing');
            }

            $settings->save();

            return $settings;
        });
    }

    /** Inline PEM only: OpenSSL would also read a `file://` path from the server. The stored copy is re-exported. */
    private function certificate(string $pem): string
    {
        $certificate = DocumentSigner::isInlinePem($pem) ? openssl_x509_read($pem) : false;
        if ($certificate === false || ! openssl_x509_export($certificate, $exported)) {
            throw ActionRefused::because(__('The certificate is not a valid PEM certificate. Paste the text that starts with -----BEGIN CERTIFICATE-----.'), 'certificate_invalid');
        }

        return (string) $exported;
    }

    private function privateKey(string $pem): string
    {
        $key = DocumentSigner::isInlinePem($pem) ? openssl_pkey_get_private($pem) : false;
        if ($key === false || ! openssl_pkey_export($key, $exported)) {
            throw ActionRefused::because(__('The private key is not a valid PEM key. Paste the text that starts with -----BEGIN PRIVATE KEY-----.'), 'private_key_invalid');
        }

        return (string) $exported;
    }
}
