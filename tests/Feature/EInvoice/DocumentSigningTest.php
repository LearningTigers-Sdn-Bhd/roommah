<?php

declare(strict_types=1);

use App\Actions\EInvoice\SubmitFolioEInvoice;
use App\Enums\EInvoice\EInvoiceStatus;
use App\Integrations\MyInvois\FakeMyInvoisGateway;
use App\Services\EInvoice\DocumentSigner;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Tests\Support\EInvoiceTestHelper;

/** A throwaway RSA key and a self-signed certificate, made for each test. @return array{0: string, 1: string} */
function signingPair(): array
{
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    $request = openssl_csr_new(['countryName' => 'MY', 'stateOrProvinceName' => 'Sabah', 'organizationName' => 'Sand Bay', 'commonName' => 'Sand Bay Resort'], $key);
    $certificate = openssl_csr_sign($request, null, $key, 30, serial: 4242);
    openssl_x509_export($certificate, $certificatePem);
    openssl_pkey_export($key, $keyPem);

    return [$certificatePem, $keyPem];
}

beforeEach(function (): void {
    Http::preventStrayRequests();
    $this->travelTo(CarbonImmutable::parse('2026-12-14 16:15:00', 'UTC'));
});

it('signs a version 1.1 document whose digests and signature check out against the LHDN steps', function (): void {
    [$certificate, $key] = signingPair();
    $payload = ['_D' => 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2', 'Invoice' => [[
        'ID' => [['_' => 'INV-1']], 'InvoiceTypeCode' => [['_' => '01', 'listVersionID' => '1.0']], 'Total' => [['_' => 1436.5]],
    ]]];

    $signed = app(DocumentSigner::class)->sign($payload, $certificate, $key, CarbonImmutable::parse('2026-12-14 16:15:00', 'UTC'));
    $invoice = $signed['Invoice'][0];
    $signature = $invoice['UBLExtensions'][0]['UBLExtension'][0]['ExtensionContent'][0]['UBLDocumentSignatures'][0]['SignatureInformation'][0]['Signature'][0];
    $qualifying = $signature['Object'][0]['QualifyingProperties'][0];
    $references = $signature['SignedInfo'][0]['Reference'];

    $transformed = $signed;
    unset($transformed['Invoice'][0]['UBLExtensions'], $transformed['Invoice'][0]['Signature']);
    $document = DocumentSigner::minify($transformed);
    $certificateProps = $qualifying['SignedProperties'][0]['SignedSignatureProperties'][0];

    expect($invoice['InvoiceTypeCode'][0]['listVersionID'])->toBe('1.1')
        ->and(array_key_first($invoice))->toBe('UBLExtensions')
        ->and($invoice['Signature'][0]['ID'][0]['_'])->toBe('urn:oasis:names:specification:ubl:signature:Invoice')
        ->and($references[1]['DigestValue'][0]['_'])->toBe(base64_encode(hash('sha256', $document, true)))
        ->and($references[0]['DigestValue'][0]['_'])->toBe(base64_encode(hash('sha256', DocumentSigner::minify($qualifying), true)))
        ->and(openssl_verify($document, base64_decode($signature['SignatureValue'][0]['_']), $certificate, OPENSSL_ALGO_SHA256))->toBe(1)
        ->and($certificateProps['SigningTime'][0]['_'])->toBe('2026-12-14T16:15:00Z')
        ->and($certificateProps['SigningCertificate'][0]['Cert'][0]['CertDigest'][0]['DigestValue'][0]['_'])
        ->toBe(base64_encode(openssl_x509_fingerprint($certificate, 'sha256', true)))
        ->and($certificateProps['SigningCertificate'][0]['Cert'][0]['IssuerSerial'][0]['X509SerialNumber'][0]['_'])->toBe('4242')
        ->and($certificateProps['SigningCertificate'][0]['Cert'][0]['IssuerSerial'][0]['X509IssuerName'][0]['_'])
        ->toBe('CN=Sand Bay Resort, O=Sand Bay, ST=Sabah, C=MY');
});

it('sends a signed version 1.1 document, and stores the hash of what LHDN received', function (): void {
    [$certificate, $key] = signingPair();
    [$property, $settings] = EInvoiceTestHelper::property();
    [$manager] = EInvoiceTestHelper::staff($property);
    $gateway = app(FakeMyInvoisGateway::class);
    $settings->update(['certificate' => $certificate, 'private_key' => $key]);

    $record = app(SubmitFolioEInvoice::class)($manager, $property, EInvoiceTestHelper::closedCompanyFolio($property));

    $sent = json_decode(base64_decode($gateway->submitted[0]['document']), true);
    expect($sent['Invoice'][0]['InvoiceTypeCode'][0]['listVersionID'])->toBe('1.1')
        ->and($sent['Invoice'][0])->toHaveKey('UBLExtensions')
        ->and($record->refresh()->status)->toBe(EInvoiceStatus::Submitted)
        ->and($record->document_hash)->toBe($gateway->submitted[0]['documentHash'])
        ->and($record->document_snapshot)->toEqual($sent);
});

it('does not send when the saved key does not match the certificate, and refuses to save such a pair', function (): void {
    [$certificate] = signingPair();
    [, $otherKey] = signingPair();
    [$property, $settings] = EInvoiceTestHelper::property();
    [$manager] = EInvoiceTestHelper::staff($property);
    $settings->update(['certificate' => $certificate, 'private_key' => $otherKey]);

    $record = app(SubmitFolioEInvoice::class)($manager, $property, EInvoiceTestHelper::closedCompanyFolio($property));

    expect($record->refresh()->status)->toBe(EInvoiceStatus::Invalid)
        ->and($record->failure_reason)->toBe('signing_failed')
        ->and(app(FakeMyInvoisGateway::class)->submitted)->toBe([]);

    $settings->update(['certificate' => null, 'private_key' => null]);
    $this->actingAs($manager)->put(route('finance.e-invoices.settings.update', $property), [
        'environment' => 'sandbox', 'enabled' => true, 'consolidation_enabled' => true, 'certificate' => $certificate, 'private_key' => $otherKey,
        ...collect($settings->only(['supplier_name', 'supplier_tin', 'supplier_brn', 'supplier_msic', 'supplier_email', 'supplier_phone',
            'supplier_address_line1', 'supplier_city', 'supplier_postcode', 'supplier_state_code']))->all(),
    ])->assertRedirect();
    expect($settings->refresh()->certificate)->toBeNull();
});

it('refuses a certificate or key given as a server file path, and never signs with one', function (): void {
    [$certificate, $key] = signingPair();
    $path = tempnam(sys_get_temp_dir(), 'pem');
    file_put_contents($path, $key);
    [$property, $settings] = EInvoiceTestHelper::property();
    [$manager] = EInvoiceTestHelper::staff($property);
    $payload = ['enabled' => false, 'consolidation_enabled' => false, 'environment' => 'sandbox'];

    $this->actingAs($manager)->put(route('finance.e-invoices.settings.update', $property), [...$payload, 'private_key' => 'file://'.$path])->assertRedirect();
    $this->actingAs($manager)->put(route('finance.e-invoices.settings.update', $property), [...$payload, 'certificate' => 'file://'.$path])->assertRedirect();
    expect($settings->refresh()->private_key)->toBeNull()
        ->and($settings->certificate)->toBeNull();

    expect(fn () => app(DocumentSigner::class)->sign(['Invoice' => [[]]], $certificate, 'file://'.$path, now()))
        ->toThrow(RuntimeException::class, 'inline PEM');
    unlink($path);
});
