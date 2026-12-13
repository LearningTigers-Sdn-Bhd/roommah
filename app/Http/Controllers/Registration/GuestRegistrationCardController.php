<?php

declare(strict_types=1);

namespace App\Http\Controllers\Registration;

use App\Actions\Registration\SignRegistrationCard;
use App\Enums\Property\Locale;
use App\Enums\Registration\FieldVisibility;
use App\Enums\Registration\RegistrationCardStatus;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Registration\SignRegistrationCardRequest;
use App\Models\Registration\RegistrationCard;
use App\Models\Registration\RegistrationCardFieldSetting;
use App\Services\Registration\RegistrationCardStay;
use App\Services\Registration\RegistrationTermsResolver;
use App\Services\Registration\TermsRenderer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class GuestRegistrationCardController extends Controller
{
    public function show(
        Request $request,
        string $token,
        RegistrationTermsResolver $termsResolver,
        TermsRenderer $termsRenderer,
        RegistrationCardStay $stay,
    ): JsonResponse {
        $card = $this->findActiveCardByToken($token);
        abort_unless($card instanceof RegistrationCard, 404);

        $card->loadMissing(['property.settings', 'unitGuest.guest', 'unitGuest.reservationUnit.roomType']);
        $property = $card->property;
        $guest = $card->unitGuest->guest;

        $requestedLocale = is_string($request->query('locale')) ? Locale::tryFrom($request->query('locale')) : null;
        $resolved = $termsResolver->resolve($property, $card->unitGuest->reservationUnit->roomType, $guest, $requestedLocale);

        $fields = RegistrationCardFieldSetting::query()
            ->where('property_id', $property->id)
            ->ordered()
            ->get()
            ->filter(static fn (RegistrationCardFieldSetting $row): bool => $row->visibility !== FieldVisibility::Hidden)
            ->map(static fn (RegistrationCardFieldSetting $row): array => [
                'field' => $row->field->value,
                'label' => $row->field->label(),
                'visibility' => $row->visibility->value,
                'display_only' => $row->field->isDisplayOnly(),
            ])
            ->values()
            ->all();

        return response()->json([
            'property_name' => $property->name,
            'guest_full_name' => $guest->full_name,
            'fields' => $fields,
            'stay' => $stay->valuesFor($card->unitGuest, $property),
            'terms' => $resolved === null ? null : [
                'terms_id' => $resolved->terms->id,
                'version' => $resolved->terms->version,
                'locale' => $resolved->locale->value,
                'locales' => array_map(static fn (Locale $l): string => $l->value, $resolved->locales),
                ...$termsRenderer->render($resolved->terms->body, $termsRenderer->valuesFor($property)),
            ],
        ])->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function sign(
        SignRegistrationCardRequest $request,
        string $token,
        SignRegistrationCard $signCard,
    ): JsonResponse {
        $card = $request->resolveCard();
        abort_unless($card instanceof RegistrationCard, 404);

        try {
            $signed = $signCard(null, $card, $request->toSignData());
        } catch (ActionRefused $refused) {
            abort_if($refused->status === 404, 404);

            return response()->json(['error' => $refused->getMessage(), 'code' => $refused->errorCode], 422);
        }

        return response()->json([
            'signed' => true,
            'number' => $signed->number,
            'signed_at' => $signed->signed_at?->toIso8601String(),
        ]);
    }

    private function findActiveCardByToken(string $token): ?RegistrationCard
    {
        if ($token === '' || strlen($token) > 128) {
            return null;
        }

        return RegistrationCard::query()
            ->where('signing_token_hash', hash('sha256', $token))
            ->where('status', RegistrationCardStatus::Draft->value)
            ->where('signing_token_expires_at', '>', now())
            ->first();
    }
}
