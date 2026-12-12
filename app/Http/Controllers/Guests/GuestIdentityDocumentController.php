<?php

declare(strict_types=1);

namespace App\Http\Controllers\Guests;

use App\Actions\Guests\AddIdentityDocument;
use App\Actions\Guests\RecordIdentityDocumentAccess;
use App\Actions\Guests\RemoveIdentityDocument;
use App\Actions\Guests\UpdateIdentityDocument;
use App\Http\Controllers\Controller;
use App\Http\Requests\Guests\IdentityDocumentRequest;
use App\Models\Guests\Guest;
use App\Models\Guests\GuestIdentityDocument;
use App\Models\Property\Property;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class GuestIdentityDocumentController extends Controller
{
    public function store(
        IdentityDocumentRequest $request,
        Property $property,
        Guest $guest,
        AddIdentityDocument $addIdentityDocument,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $document = $addIdentityDocument(
            $user,
            $guest,
            $request->toIdentityDocumentData(),
            $request->frontScan(),
            $request->backScan(),
        );

        if ($document !== null) {
            Toast::success(__('ID document added.'));
        } else {
            Toast::error(__(':name cannot be edited.', ['name' => $guest->full_name]));
        }

        return back(fallback: route('guests.documents.index', ['property' => $property, 'guest' => $guest]));
    }

    public function update(
        IdentityDocumentRequest $request,
        Property $property,
        Guest $guest,
        GuestIdentityDocument $document,
        UpdateIdentityDocument $updateIdentityDocument,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();
        $saved = $updateIdentityDocument(
            $user,
            $document,
            $request->toIdentityDocumentData(),
            $request->frontScan(),
            $request->backScan(),
            $request->removeScans(),
        );

        if ($saved) {
            Toast::success(__('ID document saved.'));
        } else {
            Toast::error(__(':name cannot be edited.', ['name' => $guest->full_name]));
        }

        return back(fallback: route('guests.documents.index', ['property' => $property, 'guest' => $guest]));
    }

    public function destroy(
        Request $request,
        Property $property,
        Guest $guest,
        GuestIdentityDocument $document,
        RemoveIdentityDocument $removeIdentityDocument,
    ): RedirectResponse {
        /** @var User $user */
        $user = $request->user();

        if ($removeIdentityDocument($user, $document)) {
            Toast::success(__('ID document removed.'));
        } else {
            Toast::error(__(':name cannot be edited.', ['name' => $guest->full_name]));
        }

        return back(fallback: route('guests.documents.index', ['property' => $property, 'guest' => $guest]));
    }

    public function reveal(
        Request $request,
        Property $property,
        Guest $guest,
        GuestIdentityDocument $document,
        RecordIdentityDocumentAccess $recordAccess,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();
        $recordAccess($user, $document);

        return response()->json(['number' => $document->formattedNumber()])->header('Cache-Control', 'private, no-store');
    }

    public function scan(
        Request $request,
        Property $property,
        Guest $guest,
        GuestIdentityDocument $document,
        string $scan,
        RecordIdentityDocumentAccess $recordAccess,
    ): Response {
        $collection = match ($scan) {
            'front' => GuestIdentityDocument::FRONT_SCAN,
            'back' => GuestIdentityDocument::BACK_SCAN,
            default => abort(404),
        };

        $media = $document->getFirstMedia($collection);
        abort_if($media === null || ! file_exists($media->getPath()), 404);

        /** @var User $user */
        $user = $request->user();
        $recordAccess($user, $document, $collection);

        return response()->file($media->getPath(), [
            'Content-Type' => $media->mime_type,
            'Cache-Control' => 'private, no-cache, no-store, must-revalidate',
        ]);
    }
}
