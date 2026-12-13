<?php

declare(strict_types=1);

namespace App\Http\Controllers\Registration;

use App\Actions\Registration\ApplyTermsPreset;
use App\Actions\Registration\CreateTermsDocument;
use App\Actions\Registration\DeleteTermsDocument;
use App\Actions\Registration\PublishRegistrationTerms;
use App\Data\Registration\RegistrationCardSettingsData;
use App\Data\Registration\TermsDocumentData;
use App\Data\Registration\TermsEditorData;
use App\Enums\Property\Locale;
use App\Enums\Property\PropertyType;
use App\Enums\Registration\TermsDocumentKind;
use App\Enums\Registration\TermsPreset;
use App\Http\Controllers\Controller;
use App\Http\Requests\Registration\ApplyTermsPresetRequest;
use App\Http\Requests\Registration\CreateTermsDocumentRequest;
use App\Http\Requests\Registration\PublishRegistrationTermsRequest;
use App\Models\Property\Property;
use App\Models\Registration\TermsDocument;
use App\Models\User;
use App\Services\Property\SettingsLock;
use App\Services\Registration\TermsRenderer;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class RegistrationTermsController extends Controller
{
    public function index(Property $property, SettingsLock $settingsLock): Response|RedirectResponse
    {
        $property->loadMissing('settings');

        if ($property->settings === null) {
            return to_route('property.settings.general', $property);
        }

        $documents = TermsDocument::query()
            ->where('property_id', $property->id)
            ->ofKind(TermsDocumentKind::RegistrationTerms)
            ->withCount('roomTypes as room_types_count')
            ->with('versions:id,terms_document_id,locale,version,published_at')
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get()
            ->map(static fn (TermsDocument $document): TermsDocumentData => TermsDocumentData::fromModel($document))
            ->values()
            ->all();

        return Inertia::render('settings/registration-card/edit', [
            'settings' => RegistrationCardSettingsData::fromSetting($property->settings, $settingsLock->locksCoreSettings($property)),
            'propertyName' => $property->name,
            'tab' => 'terms',
            'canManageTerms' => true,
            'termsPresets' => TermsPreset::options(),
            'defaultTermsPreset' => TermsPreset::forPropertyType($property->type ?? PropertyType::Hotel)->value,
            'termsDocuments' => $documents,
        ]);
    }

    public function edit(
        Request $request,
        Property $property,
        TermsDocument $termsDocument,
        TermsRenderer $renderer,
    ): Response|RedirectResponse {
        $property->loadMissing('settings');

        if ($property->settings === null) {
            return to_route('property.settings.general', $property);
        }

        abort_unless($termsDocument->kind === TermsDocumentKind::RegistrationTerms, 404);

        $requestedLocale = $request->query('locale');
        $locale = (is_string($requestedLocale) ? Locale::tryFrom($requestedLocale) : null)
            ?? $property->settings->default_locale;

        $termsDocument
            ->loadCount('roomTypes as room_types_count')
            ->load('versions:id,terms_document_id,locale,version,published_at');

        $versions = $termsDocument->versions()
            ->with('publisher:id,name')
            ->forLocale($locale)
            ->orderByDesc('version')
            ->get();

        /** @var list<Locale> $publishedLocales */
        $publishedLocales = $termsDocument->versions
            ->pluck('locale')
            ->unique()
            ->values()
            ->all();

        return Inertia::render('settings/registration-card/terms/edit', [
            'document' => TermsDocumentData::fromModel($termsDocument),
            'editor' => TermsEditorData::forDocument(
                $termsDocument,
                $locale,
                $versions,
                $publishedLocales,
                TermsPreset::forPropertyType($property->type ?? PropertyType::Hotel),
                $renderer->previewValuesFor($property, $termsDocument->kind, $locale),
                strtoupper((string) $property->country_code) === 'MY',
            ),
        ]);
    }

    public function storeDocument(
        CreateTermsDocumentRequest $request,
        Property $property,
        CreateTermsDocument $createTermsDocument,
    ): RedirectResponse {
        $property->loadMissing('settings');

        /** @var User $actor */
        $actor = $request->user();
        $document = $createTermsDocument(
            $property,
            $actor,
            TermsDocumentKind::RegistrationTerms,
            (string) $request->validated('name'),
            $request->preset(),
        );

        Toast::success(__(':name created.', ['name' => $document->name]));

        return to_route('property.settings.registration-card.terms.documents.edit', [
            $property,
            $document,
            'locale' => ($property->settings->default_locale ?? Locale::English)->value,
        ]);
    }

    public function destroyDocument(
        Request $request,
        Property $property,
        TermsDocument $termsDocument,
        DeleteTermsDocument $deleteTermsDocument,
    ): RedirectResponse {
        $property->loadMissing('settings');
        abort_unless($termsDocument->kind === TermsDocumentKind::RegistrationTerms, 404);

        /** @var User $actor */
        $actor = $request->user();

        if (! $deleteTermsDocument($termsDocument, $actor)) {
            Toast::error(__(':name is the default or still referenced, so it cannot be deleted.', ['name' => $termsDocument->name]));

            return to_route('property.settings.registration-card.terms.documents.edit', [
                $property,
                $termsDocument,
                'locale' => ($property->settings->default_locale ?? Locale::English)->value,
            ]);
        }

        Toast::success(__(':name deleted.', ['name' => $termsDocument->name]));

        return to_route('property.settings.registration-card.terms', $property);
    }

    public function storeVersion(
        PublishRegistrationTermsRequest $request,
        Property $property,
        TermsDocument $termsDocument,
        PublishRegistrationTerms $publishRegistrationTerms,
    ): RedirectResponse {
        abort_unless($termsDocument->kind === TermsDocumentKind::RegistrationTerms, 404);

        /** @var User $actor */
        $actor = $request->user();
        $terms = $publishRegistrationTerms(
            $termsDocument,
            $request->locale(),
            $actor,
            (string) $request->validated('body'),
        );

        if ($terms === null) {
            Toast::error(__('The text is the same as the latest version, so nothing was published.'));
        } else {
            Toast::success(__('Version :version published.', ['version' => $terms->version]));
        }

        return to_route('property.settings.registration-card.terms.documents.edit', [
            $property,
            $termsDocument,
            'locale' => $request->locale()->value,
        ]);
    }

    public function applyPreset(
        ApplyTermsPresetRequest $request,
        Property $property,
        TermsDocument $termsDocument,
        ApplyTermsPreset $applyTermsPreset,
    ): RedirectResponse {
        abort_unless($termsDocument->kind === TermsDocumentKind::RegistrationTerms, 404);

        /** @var User $actor */
        $actor = $request->user();
        $terms = $applyTermsPreset($termsDocument, $request->locale(), $actor, $request->preset());

        if ($terms === null) {
            Toast::error(__('The latest version already has the template text.'));
        } else {
            Toast::success(__('Template applied as version :version.', ['version' => $terms->version]));
        }

        return to_route('property.settings.registration-card.terms.documents.edit', [
            $property,
            $termsDocument,
            'locale' => $request->locale()->value,
        ]);
    }
}
