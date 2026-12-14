<?php

declare(strict_types=1);

namespace App\Services\EInvoice;

use Brick\Math\BigInteger;
use Carbon\CarbonImmutable;
use OpenSSLAsymmetricKey;
use OpenSSLCertificate;
use RuntimeException;

/**
 * Signs an LHDN JSON document as version 1.1, following https://sdk.myinvois.hasil.gov.my/signature-creation-json/.
 * The digest and the RSA-SHA256 signature cover the minified document without UBLExtensions and Signature, and the
 * signed properties carry the certificate digest, issuer and serial. It reads only.
 */
final class DocumentSigner
{
    public const string VERSION = '1.1';

    private const string SIGNATURE_ID = 'urn:oasis:names:specification:ubl:signature:Invoice';

    private const string SHA256 = 'http://www.w3.org/2001/04/xmlenc#sha256';

    /** Short names as LHDN's samples print them. */
    private const array NAME_KEYS = ['emailAddress' => 'E'];

    /**
     * @param  array<string, mixed>  $payload  A document from EInvoiceDocumentBuilder.
     * @return array<string, mixed>
     *
     * @throws RuntimeException When the certificate or key cannot be used. The message never contains key material.
     */
    public function sign(array $payload, string $certificatePem, string $privateKeyPem, CarbonImmutable $signedAt): array
    {
        [$certificate, $key] = $this->credentials($certificatePem, $privateKeyPem);

        /** @var array<string, mixed> $invoice */
        $invoice = $payload['Invoice'][0];
        unset($invoice['UBLExtensions'], $invoice['Signature']);
        $invoice['InvoiceTypeCode'][0]['listVersionID'] = self::VERSION;
        $payload['Invoice'][0] = $invoice;

        $document = self::minify($payload);
        if (! openssl_sign($document, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('The e-invoice could not be signed with this private key.');
        }

        $qualifying = $this->qualifyingProperties($certificate, $signedAt);
        $extension = $this->extension($certificate, $qualifying, [
            'props' => self::digest(self::minify($qualifying)),
            'document' => self::digest($document),
            'signature' => base64_encode((string) $signature),
        ]);

        $payload['Invoice'][0] = ['UBLExtensions' => $extension, ...$invoice, 'Signature' => [[
            'ID' => [['_' => self::SIGNATURE_ID]],
            'SignatureMethod' => [['_' => 'urn:oasis:names:specification:ubl:dsig:enveloped:xades']],
        ]]];

        return $payload;
    }

    /**
     * The same bytes DocumentEncoder submits, so the digest matches what LHDN receives.
     *
     * @param  array<array-key, mixed>  $value
     */
    public static function minify(array $value): string
    {
        return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** OpenSSL treats `file://...` as a path to read, so only PEM text is accepted. */
    public static function isInlinePem(string $value): bool
    {
        return str_starts_with(ltrim($value), '-----BEGIN ');
    }

    /** @return array{OpenSSLCertificate, OpenSSLAsymmetricKey} */
    private function credentials(string $certificatePem, string $privateKeyPem): array
    {
        if (! self::isInlinePem($certificatePem) || ! self::isInlinePem($privateKeyPem)) {
            throw new RuntimeException('The e-invoice certificate and private key must be inline PEM text.');
        }
        $certificate = openssl_x509_read($certificatePem);
        $key = openssl_pkey_get_private($privateKeyPem);
        if ($certificate === false || $key === false || ! openssl_x509_check_private_key($certificate, $key)) {
            throw new RuntimeException('The e-invoice certificate and private key do not form a valid pair.');
        }

        return [$certificate, $key];
    }

    /** @return array<string, mixed> */
    private function qualifyingProperties(OpenSSLCertificate $certificate, CarbonImmutable $signedAt): array
    {
        return ['Target' => 'signature', 'SignedProperties' => [[
            'Id' => 'id-xades-signed-props',
            'SignedSignatureProperties' => [[
                'SigningTime' => [['_' => $signedAt->utc()->format('Y-m-d\TH:i:s\Z')]],
                'SigningCertificate' => [['Cert' => [[
                    'CertDigest' => [[
                        'DigestMethod' => [['_' => '', 'Algorithm' => self::SHA256]],
                        'DigestValue' => [['_' => base64_encode((string) openssl_x509_fingerprint($certificate, 'sha256', true))]],
                    ]],
                    'IssuerSerial' => [$this->issuerSerial($certificate)],
                ]]]],
            ]],
        ]]];
    }

    /**
     * @param  array<string, mixed>  $qualifying
     * @param  array{props: string, document: string, signature: string}  $values
     * @return list<array<string, mixed>>
     */
    private function extension(OpenSSLCertificate $certificate, array $qualifying, array $values): array
    {
        $parsed = (array) openssl_x509_parse($certificate);
        openssl_x509_export($certificate, $pem);
        $body = (string) preg_replace('/-----(BEGIN|END) CERTIFICATE-----|\s+/', '', (string) $pem);

        $signature = [
            'Id' => 'signature',
            'Object' => [['QualifyingProperties' => [$qualifying]]],
            'KeyInfo' => [['X509Data' => [[
                'X509Certificate' => [['_' => $body]],
                'X509SubjectName' => [['_' => self::distinguishedName((array) ($parsed['subject'] ?? []))]],
                'X509IssuerSerial' => [$this->issuerSerial($certificate)],
            ]]]],
            'SignatureValue' => [['_' => $values['signature']]],
            'SignedInfo' => [[
                'SignatureMethod' => [['_' => '', 'Algorithm' => 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256']],
                'Reference' => [
                    ['Type' => 'http://uri.etsi.org/01903/v1.3.2#SignedProperties', 'URI' => '#id-xades-signed-props',
                        'DigestMethod' => [['_' => '', 'Algorithm' => self::SHA256]], 'DigestValue' => [['_' => $values['props']]]],
                    ['Type' => '', 'URI' => '',
                        'DigestMethod' => [['_' => '', 'Algorithm' => self::SHA256]], 'DigestValue' => [['_' => $values['document']]]],
                ],
            ]],
        ];

        return [['UBLExtension' => [[
            'ExtensionURI' => [['_' => 'urn:oasis:names:specification:ubl:dsig:enveloped:xades']],
            'ExtensionContent' => [['UBLDocumentSignatures' => [['SignatureInformation' => [[
                'ID' => [['_' => 'urn:oasis:names:specification:ubl:signature:1']],
                'ReferencedSignatureID' => [['_' => self::SIGNATURE_ID]],
                'Signature' => [$signature],
            ]]]]]],
        ]]]];
    }

    /** @return array{X509IssuerName: list<array{_: string}>, X509SerialNumber: list<array{_: string}>} */
    private function issuerSerial(OpenSSLCertificate $certificate): array
    {
        $parsed = (array) openssl_x509_parse($certificate);
        $hex = (string) ($parsed['serialNumberHex'] ?? '');
        if ($hex === '') {
            throw new RuntimeException('The e-invoice certificate has no serial number.');
        }
        $serial = BigInteger::fromBase($hex, 16)->toBase(10);

        return [
            'X509IssuerName' => [['_' => self::distinguishedName((array) ($parsed['issuer'] ?? []))]],
            'X509SerialNumber' => [['_' => $serial]],
        ];
    }

    /**
     * Most specific part first, as LHDN prints it: "CN=..., OU=..., O=LHDNM, C=MY".
     * shortcut: values that contain a comma are not escaped; upgrade if a real certificate has one.
     *
     * @param  array<array-key, mixed>  $name
     */
    private static function distinguishedName(array $name): string
    {
        $parts = [];
        foreach ($name as $key => $values) {
            foreach ((array) $values as $value) {
                $parts[] = (self::NAME_KEYS[$key] ?? $key).'='.$value;
            }
        }

        return implode(', ', array_reverse($parts));
    }

    private static function digest(string $value): string
    {
        return base64_encode(hash('sha256', $value, true));
    }
}
