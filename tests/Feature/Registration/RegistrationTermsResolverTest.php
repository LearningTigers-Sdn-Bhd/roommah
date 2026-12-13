<?php

declare(strict_types=1);

use App\Enums\Property\Locale;
use App\Enums\Registration\TermsDocumentKind;
use App\Models\Guests\Guest;
use App\Models\Registration\RegistrationCardTerms;
use App\Models\Registration\TermsDocument;
use App\Models\Rooms\RoomType;
use App\Services\Registration\RegistrationTermsResolver;
use Tests\Support\PropertyTestHelper;

test('resolver follows exact locale precedence: requested -> guest preferred -> property default -> first available', function () {
    $property = PropertyTestHelper::createProperty(live: true);
    $property->settings->update(['default_locale' => Locale::Malay]);

    $doc = TermsDocument::factory()->for($property)->asDefault()->create();
    $enV1 = RegistrationCardTerms::factory()->for($doc, 'document')->create(['locale' => Locale::English, 'version' => 1, 'body' => 'EN v1']);
    $enV2 = RegistrationCardTerms::factory()->for($doc, 'document')->create(['locale' => Locale::English, 'version' => 2, 'body' => 'EN v2']);
    $msV1 = RegistrationCardTerms::factory()->for($doc, 'document')->create(['locale' => Locale::Malay, 'version' => 1, 'body' => 'MS v1']);

    $guestEn = Guest::factory()->for($property)->create(['preferred_locale' => Locale::English->value]);
    $guestNone = Guest::factory()->for($property)->create(['preferred_locale' => null]);

    $resolver = app(RegistrationTermsResolver::class);

    // 1. Requested locale wins over guest preferred and property default, returns latest version
    $r1 = $resolver->resolve($property, null, $guestEn, Locale::Malay);
    expect($r1)->not->toBeNull()
        ->and($r1->locale)->toBe(Locale::Malay)
        ->and($r1->terms->id)->toBe($msV1->id);

    // 2. Guest preferred wins over property default, returns latest version (v2, not v1)
    $r2 = $resolver->resolve($property, null, $guestEn, null);
    expect($r2)->not->toBeNull()
        ->and($r2->locale)->toBe(Locale::English)
        ->and($r2->terms->id)->toBe($enV2->id)
        ->and($r2->terms->id)->not->toBe($enV1->id);

    // 3. Property default wins when guest has no preference
    $r3 = $resolver->resolve($property, null, $guestNone, null);
    expect($r3)->not->toBeNull()
        ->and($r3->locale)->toBe(Locale::Malay);

    // 4. First available locale when neither requested, guest, nor property default exists in document
    $docEnOnly = TermsDocument::factory()->for($property)->create(['name' => 'EN Only']);
    RegistrationCardTerms::factory()->for($docEnOnly, 'document')->create(['locale' => Locale::English, 'version' => 1, 'body' => 'EN only']);
    $roomType = RoomType::factory()->for($property)->create(['terms_document_id' => $docEnOnly->id]);

    $r4 = $resolver->resolve($property, $roomType, $guestNone, Locale::Malay);
    expect($r4)->not->toBeNull()
        ->and($r4->document->id)->toBe($docEnOnly->id)
        ->and($r4->locale)->toBe(Locale::English)
        ->and($r4->locales)->toBe([Locale::English]);
});

test('resolver never switches away from room type document just because one locale is missing, but skips unpublished or foreign documents', function () {
    $propertyA = PropertyTestHelper::createProperty(live: true);
    $propertyB = PropertyTestHelper::createProperty(live: true);

    $defaultA = TermsDocument::factory()->for($propertyA)->asDefault()->create();
    RegistrationCardTerms::factory()->for($defaultA, 'document')->create(['locale' => Locale::English, 'version' => 1]);
    RegistrationCardTerms::factory()->for($defaultA, 'document')->create(['locale' => Locale::Malay, 'version' => 1]);

    // Room type document with zero versions falls back to property default
    $emptyDoc = TermsDocument::factory()->for($propertyA)->create(['name' => 'Empty']);
    $rtEmpty = RoomType::factory()->for($propertyA)->create(['terms_document_id' => $emptyDoc->id]);

    $resolver = app(RegistrationTermsResolver::class);
    $resolvedEmpty = $resolver->resolve($propertyA, $rtEmpty);
    expect($resolvedEmpty?->document->id)->toBe($defaultA->id);

    // Foreign property room type document is ignored
    $docB = TermsDocument::factory()->for($propertyB)->asDefault()->create();
    RegistrationCardTerms::factory()->for($docB, 'document')->create(['locale' => Locale::English, 'version' => 1]);
    $rtForeign = RoomType::factory()->for($propertyB)->create(['terms_document_id' => $docB->id]);

    $resolvedForeign = $resolver->resolve($propertyA, $rtForeign);
    expect($resolvedForeign?->document->id)->toBe($defaultA->id);

    // Confirmation letter document is never resolved as registration terms
    $letterOnlyProperty = PropertyTestHelper::createProperty(live: true);
    $letter = TermsDocument::factory()->for($letterOnlyProperty)->asDefault()->create(['kind' => TermsDocumentKind::ConfirmationLetter]);
    RegistrationCardTerms::factory()->for($letter, 'document')->create(['locale' => Locale::English, 'version' => 1]);

    expect($resolver->resolve($letterOnlyProperty))->toBeNull();
});
