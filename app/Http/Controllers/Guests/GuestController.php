<?php

declare(strict_types=1);

namespace App\Http\Controllers\Guests;

use App\Actions\Guests\CreateGuest;
use App\Actions\Guests\UpdateGuest;
use App\Data\Guests\GuestData;
use App\Data\Guests\GuestIdentityDocumentData;
use App\Data\Guests\GuestMatchData;
use App\Data\Guests\GuestNoteData;
use App\Data\Guests\GuestRowData;
use App\Data\Guests\TagData;
use App\Enums\Guests\Gender;
use App\Enums\Guests\IdentityDocumentType;
use App\Enums\Property\Locale;
use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Guests\GuestRequest;
use App\Models\Guests\Guest;
use App\Models\Guests\GuestIdentityDocument;
use App\Models\Guests\GuestNote;
use App\Models\Guests\Tag;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\BusinessDates\PropertyToday;
use App\Services\Guests\Contracts\GuestStayHistory;
use App\Services\Guests\CountryOptions;
use App\Services\Guests\GuestDirectory;
use App\Services\Guests\GuestMatcher;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelData\PaginatedDataCollection;

final class GuestController extends Controller
{
    public function __construct(
        private CountryOptions $countryOptions,
        private PropertyToday $propertyToday,
        private GuestStayHistory $stayHistory,
    ) {}

    public function index(Request $request, Property $property, GuestDirectory $guestDirectory): Response
    {
        /** @var User $user */
        $user = $request->user();
        $canManage = $user->can(PermissionEnum::GuestsManage->value);
        $canViewDocuments = $user->can(PermissionEnum::GuestsViewDocuments->value);

        return Inertia::render('guests/index', [
            'guests' => GuestRowData::collect($guestDirectory->paginate($property, $request), PaginatedDataCollection::class),
            'filters' => $guestDirectory->filters($request),
            'sort' => $guestDirectory->resolveSort($request),
            'statuses' => [
                ['value' => GuestDirectory::STATUS_VIP, 'label' => __('VIP')],
                ['value' => GuestDirectory::STATUS_BLACKLISTED, 'label' => __('Blacklisted')],
                ['value' => GuestDirectory::STATUS_ANONYMIZED, 'label' => __('Archived')],
            ],
            'tags' => $this->tags($property),
            'contactOptions' => [
                ['value' => GuestDirectory::CONTACT_MISSING, 'label' => __('Missing email or phone')],
                ['value' => GuestDirectory::CONTACT_NO_EMAIL, 'label' => __('No email')],
                ['value' => GuestDirectory::CONTACT_NO_PHONE, 'label' => __('No phone')],
            ],
            'countries' => $canManage ? $this->countryOptions->options() : [],
            'canManage' => $canManage,
            'canViewDocuments' => $canViewDocuments,
            'canBlacklist' => $user->can(PermissionEnum::GuestsBlacklist->value),
            'canAnonymize' => $user->can(PermissionEnum::GuestsAnonymize->value),
        ]);
    }

    public function store(GuestRequest $request, Property $property, CreateGuest $createGuest): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $guest = $createGuest(
            $user,
            $property,
            $request->profileAttributes(),
            $request->tagNames(),
            $request->identityData(),
            $request->identityPhoto(),
        );

        Toast::success(__(':name added.', ['name' => $guest->full_name]));

        return to_route('guests.show', ['property' => $property, 'guest' => $guest]);
    }

    public function show(Request $request, Property $property, Guest $guest, GuestMatcher $guestMatcher): Response
    {
        /** @var User $user */
        $user = $request->user();
        $canEdit = $user->can(PermissionEnum::GuestsManage->value) && $guest->anonymized_at === null;
        $canViewDocuments = $user->can(PermissionEnum::GuestsViewDocuments->value);

        if ($canViewDocuments) {
            $guest->loadMissing('documents.media');
        }

        return $this->renderTab($user, $property, $guest, 'details', [
            'stayHistory' => $guest->anonymized_at === null && $user->can(PermissionEnum::ReservationsView->value)
                ? $this->stayHistory->paginate($guest)
                : null,
            'formOptions' => $canEdit ? $this->formOptions($property) : null,
            ...($canViewDocuments && $guest->anonymized_at === null ? $this->documentProps($user, $property, $guest) : []),
            'duplicates' => array_map(
                static fn (array $match): GuestMatchData => GuestMatchData::fromMatch($match),
                $guestMatcher->forGuest($guest, $canViewDocuments),
            ),
        ]);
    }

    public function notes(Request $request, Property $property, Guest $guest): Response
    {
        /** @var User $user */
        $user = $request->user();

        $notes = $guest->notes()
            ->with('author')
            ->latest()
            ->latest('id')
            ->get()
            ->map(static fn (GuestNote $note): GuestNoteData => GuestNoteData::fromModel($note))
            ->all();

        return $this->renderTab($user, $property, $guest, 'notes', [
            'notes' => $notes,
        ]);
    }

    public function documents(Request $request, Property $property, Guest $guest): Response
    {
        /** @var User $user */
        $user = $request->user();

        return $this->renderTab($user, $property, $guest, 'documents', $this->documentProps($user, $property, $guest));
    }

    public function update(GuestRequest $request, Property $property, Guest $guest, UpdateGuest $updateGuest): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $saved = $updateGuest(
            $user,
            $guest,
            $request->profileAttributes(),
            $request->tagNames(),
            $request->identityData(),
            $request->identityPhoto(),
            $request->identityDocumentId(),
        );

        $guest->refresh();

        if ($saved) {
            Toast::success(__(':name saved.', ['name' => $guest->full_name]));
        } else {
            Toast::error(__(':name cannot be edited.', ['name' => $guest->full_name]));
        }

        return to_route('guests.show', ['property' => $property, 'guest' => $guest]);
    }

    /**
     * @param  'details'|'notes'|'documents'  $tab
     * @param  array<string, mixed>  $tabProps
     */
    private function renderTab(User $user, Property $property, Guest $guest, string $tab, array $tabProps = []): Response
    {
        $guest->load('tags');
        $canViewDocuments = $user->can(PermissionEnum::GuestsViewDocuments->value);

        if ($canViewDocuments) {
            $guest->loadMissing('documents.media');
        }

        return Inertia::render('guests/show', [
            'guest' => GuestData::fromModel($guest, $this->countryOptions, $canViewDocuments, $property),
            'tab' => $tab,
            'canManage' => $user->can(PermissionEnum::GuestsManage->value),
            'canBlacklist' => $user->can(PermissionEnum::GuestsBlacklist->value),
            'canViewDocuments' => $canViewDocuments,
            'canMerge' => $user->can(PermissionEnum::GuestsMerge->value),
            'canAnonymize' => $user->can(PermissionEnum::GuestsAnonymize->value),
            ...$tabProps,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function documentProps(User $user, Property $property, Guest $guest): array
    {
        $today = $this->propertyToday->date($property)->toDateString();
        $canManage = $user->can(PermissionEnum::GuestsManage->value) && $guest->anonymized_at === null;
        $property->loadMissing('settings');

        return [
            'documentFormOptions' => $canManage ? [
                'types' => IdentityDocumentType::options(),
                'countries' => $this->countryOptions->options(),
            ] : null,
            'retentionDays' => $property->settings?->id_document_retention_days,
            'documents' => $guest->documents()
                ->with('media')
                ->orderBy('id')
                ->get()
                ->map(fn (GuestIdentityDocument $document): GuestIdentityDocumentData => GuestIdentityDocumentData::fromModel($document, $today, $this->countryOptions))
                ->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(Property $property): array
    {
        return [
            'countries' => $this->countryOptions->options(),
            'genders' => Gender::options(),
            'locales' => Locale::options(),
            'tags' => $this->tags($property),
        ];
    }

    /**
     * @return list<TagData>
     */
    private function tags(Property $property): array
    {
        return array_values(
            $property->tags()
                ->orderByRaw('lower(name)')
                ->get()
                ->map(static fn (Tag $tag): TagData => TagData::fromModel($tag))
                ->all(),
        );
    }
}
