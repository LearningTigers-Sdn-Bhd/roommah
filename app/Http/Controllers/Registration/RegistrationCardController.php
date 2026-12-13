<?php

declare(strict_types=1);

namespace App\Http\Controllers\Registration;

use App\Actions\Registration\IssueRegistrationCardSigningLink;
use App\Actions\Registration\PrepareRegistrationCard;
use App\Actions\Registration\SaveRegistrationCardDraft;
use App\Actions\Registration\SignRegistrationCard;
use App\Actions\Registration\VoidRegistrationCard;
use App\Data\Registration\RegistrationCardData;
use App\Enums\Property\Locale;
use App\Enums\Registration\RegistrationCardStatus;
use App\Exceptions\ActionRefused;
use App\Http\Controllers\Controller;
use App\Http\Requests\Registration\IssueSigningLinkRequest;
use App\Http\Requests\Registration\SaveRegistrationCardDraftRequest;
use App\Http\Requests\Registration\SignRegistrationCardRequest;
use App\Http\Requests\Registration\VoidRegistrationCardRequest;
use App\Models\Property\Property;
use App\Models\Registration\RegistrationCard;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\UnitGuest;
use App\Models\User;
use App\Services\Registration\RegistrationCardStay;
use App\Services\Registration\RegistrationTermsResolver;
use App\Services\Registration\TermsRenderer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class RegistrationCardController extends Controller
{
    public function prepare(
        Property $property,
        Reservation $reservation,
        UnitGuest $unitGuest,
        PrepareRegistrationCard $prepare,
    ): JsonResponse {
        $this->ensureUnitGuestBelongs($reservation, $unitGuest);

        $card = $prepare($unitGuest);

        if ($card === null) {
            return response()->json(['error' => __('This stay or guest is not eligible for a registration card.')], 422);
        }

        return response()->json(['card' => RegistrationCardData::fromModel($card)]);
    }

    public function show(
        Request $request,
        Property $property,
        Reservation $reservation,
        UnitGuest $unitGuest,
        PrepareRegistrationCard $prepare,
        RegistrationTermsResolver $termsResolver,
        TermsRenderer $termsRenderer,
        RegistrationCardStay $stay,
    ): JsonResponse {
        $this->ensureUnitGuestBelongs($reservation, $unitGuest);
        $unitGuest->loadMissing(['guest', 'reservationUnit.roomType']);

        $card = $prepare($unitGuest);
        abort_if($card === null, 422, __('This stay or guest is not eligible for a registration card.'));

        $requestedLocale = is_string($request->query('locale')) ? Locale::tryFrom($request->query('locale')) : null;
        $resolved = $termsResolver->resolve($property, $unitGuest->reservationUnit->roomType, $unitGuest->guest, $requestedLocale);

        return response()->json([
            'card' => RegistrationCardData::fromModel($card),
            'stay' => $stay->valuesFor($unitGuest, $property),
            'terms' => $resolved === null ? null : [
                'document_id' => $resolved->document->id,
                'terms_id' => $resolved->terms->id,
                'version' => $resolved->terms->version,
                'locale' => $resolved->locale->value,
                'locales' => array_map(static fn (Locale $l): string => $l->value, $resolved->locales),
                ...$termsRenderer->render($resolved->terms->body, $termsRenderer->valuesFor($property)),
            ],
        ]);
    }

    public function saveDraft(
        SaveRegistrationCardDraftRequest $request,
        Property $property,
        Reservation $reservation,
        RegistrationCard $registrationCard,
        SaveRegistrationCardDraft $saveDraft,
    ): JsonResponse {
        $this->ensureCardBelongs($reservation, $registrationCard);

        /** @var User $actor */
        $actor = $request->user();

        if (! $saveDraft($actor, $registrationCard, $request->toDraftData())) {
            return response()->json(['error' => __('Only a draft registration card can be edited.')], 422);
        }

        return response()->json(['card' => RegistrationCardData::fromModel($registrationCard->refresh())]);
    }

    public function sign(
        SignRegistrationCardRequest $request,
        Property $property,
        Reservation $reservation,
        RegistrationCard $registrationCard,
        SignRegistrationCard $signCard,
    ): JsonResponse {
        $this->ensureCardBelongs($reservation, $registrationCard);

        /** @var User $actor */
        $actor = $request->user();

        try {
            $signed = $signCard($actor, $registrationCard, $request->toSignData());
        } catch (ActionRefused $refused) {
            return response()->json(['error' => $refused->getMessage(), 'code' => $refused->errorCode], 422);
        }

        return response()->json(['card' => RegistrationCardData::fromModel($signed)]);
    }

    public function issueLink(
        IssueSigningLinkRequest $request,
        Property $property,
        Reservation $reservation,
        RegistrationCard $registrationCard,
        IssueRegistrationCardSigningLink $issueLink,
    ): JsonResponse {
        $this->ensureCardBelongs($reservation, $registrationCard);

        /** @var User $actor */
        $actor = $request->user();

        try {
            $link = $issueLink($actor, $registrationCard, (bool) $request->validated('send_email', false));
        } catch (ActionRefused $refused) {
            return response()->json(['error' => $refused->getMessage(), 'code' => $refused->errorCode], 422);
        }

        return response()->json([
            'url' => $link->url,
            'expires_at' => $link->expiresAt,
            'sent_by_email' => $link->sentByEmail,
        ]);
    }

    public function void(
        VoidRegistrationCardRequest $request,
        Property $property,
        Reservation $reservation,
        RegistrationCard $registrationCard,
        VoidRegistrationCard $voidCard,
    ): JsonResponse {
        $this->ensureCardBelongs($reservation, $registrationCard);

        /** @var User $actor */
        $actor = $request->user();

        if (! $voidCard($actor, $registrationCard, (string) $request->validated('reason'))) {
            return response()->json(['error' => __('This registration card is already void.')], 422);
        }

        return response()->json(['card' => RegistrationCardData::fromModel($registrationCard->refresh())]);
    }

    public function index(Property $property, Reservation $reservation): JsonResponse
    {
        $cards = RegistrationCard::query()
            ->where('property_id', $property->id)
            ->whereHas('unitGuest.reservationUnit', static fn ($q) => $q->where('reservation_id', $reservation->id))
            ->where('status', '<>', RegistrationCardStatus::Void->value)
            ->orderBy('id')
            ->get()
            ->map(static fn (RegistrationCard $card): RegistrationCardData => RegistrationCardData::fromModel($card))
            ->values()
            ->all();

        return response()->json(['cards' => $cards]);
    }

    private function ensureUnitGuestBelongs(Reservation $reservation, UnitGuest $unitGuest): void
    {
        $unitGuest->loadMissing('reservationUnit');
        abort_unless($unitGuest->reservationUnit->reservation_id === $reservation->id, 404);
    }

    private function ensureCardBelongs(Reservation $reservation, RegistrationCard $card): void
    {
        $card->loadMissing('unitGuest.reservationUnit');
        abort_unless($card->unitGuest->reservationUnit->reservation_id === $reservation->id, 404);
    }
}
