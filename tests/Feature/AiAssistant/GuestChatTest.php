<?php

declare(strict_types=1);

use App\Ai\Agents\PropertyAssistant;
use App\Enums\AiAssistant\AiScope;
use App\Enums\Staff\DefaultRoleEnum;
use App\Features\AiAssistant;
use App\Features\SelfCheckIn;
use App\Http\Middleware\RequireStayAccess;
use App\Models\AiAssistant\AiTurn;
use App\Models\AiAssistant\PropertyAiCredential;
use App\Models\AiAssistant\PropertyAiScope;
use App\Models\Notifications\PropertyDatabaseNotification;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\SelfCheckIn\BookingPreCheckInToken;
use App\Services\BusinessDates\PropertyToday;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Laravel\Pennant\Feature;
use Tests\Support\PropertyTestHelper;

beforeEach(function (): void {
    Http::preventStrayRequests();
});

function chatProperty(): Property
{
    $property = PropertyTestHelper::createProperty(live: true);
    Feature::for($property)->activate(AiAssistant::class);
    Feature::for($property)->activate(SelfCheckIn::class);
    PropertyAiCredential::factory()->for($property)->create();
    PropertyAiScope::factory()->for($property)->create(['scope' => AiScope::Concierge, 'allowed' => true, 'enabled' => true]);

    return $property;
}

test('the lobby offers guest chat only with concierge access and a configured provider', function (): void {
    $property = chatProperty();
    $url = route('self-check-in.entry', $property);
    $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('aiAssistant', true));

    $scope = PropertyAiScope::query()->whereBelongsTo($property)->sole();
    $scope->update(['enabled' => false]);
    $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('aiAssistant', false));

    $scope->update(['enabled' => true]);
    PropertyAiCredential::query()->whereBelongsTo($property)->delete();
    $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('aiAssistant', false));
});

test('lobby chat redacts contact details and its history belongs to the browser and property', function (): void {
    $property = chatProperty();
    $other = chatProperty();
    PropertyAssistant::fake(['Parking is available.'])->preventStrayPrompts();
    $this->withSession(['ai-assistant.owner' => 'original-browser']);
    $url = route('ai-assistant.lobby.store', $property);
    $thread = $this->postJson($url, ['message' => 'Is there parking? Email guest@example.test.'])
        ->assertCreated()->assertHeader('Cache-Control', 'no-store, private')
        ->assertJsonPath('turn.reply', 'Parking is available.')->json('thread.id');
    PropertyAssistant::assertPrompted('Is there parking? Email [redacted].');
    expect(AiTurn::query()->sole()->getRawOriginal('guest_text'))->not->toContain('parking');

    $this->getJson($url.'?thread_id='.$thread)->assertOk()->assertJsonPath('turns.0.reply', 'Parking is available.');
    $this->getJson(route('ai-assistant.lobby.show', $other).'?thread_id='.$thread)->assertNotFound();
    $this->withSession(['ai-assistant.owner' => 'another-browser'])->getJson($url.'?thread_id='.$thread)->assertNotFound();
});

test('stay chat needs the existing stay session and cannot be recovered from the lobby', function (): void {
    $property = chatProperty();
    PropertyAssistant::fake(['Ask the front desk.'])->preventStrayPrompts();
    $url = route('ai-assistant.stay.store', $property);
    $this->postJson($url, ['message' => 'When do I leave?'])->assertNotFound();
    $stay = ReservationUnit::factory()->for($property)->create();
    $grant = BookingPreCheckInToken::query()->create([
        'property_id' => $property->id, 'reservation_unit_id' => $stay->id,
        'token_hash' => hash('sha256', fake()->uuid()), 'redeemed_at' => now(), 'expires_at' => now()->addHour(),
    ]);
    $this->withSession([RequireStayAccess::sessionKey($property) => $grant->id]);
    $thread = $this->postJson($url, ['message' => 'When do I leave?'])->assertCreated()->json('thread.id');
    $this->getJson(route('ai-assistant.lobby.show', $property).'?thread_id='.$thread)->assertNotFound();
    $grant->update(['revoked_at' => now()]);
    $this->getJson($url.'?thread_id='.$thread)->assertNotFound();
});

test('guest handover notifies only the correct front desk once and staff can resolve it', function (): void {
    PropertyAssistant::fake()->preventStrayPrompts();
    $property = chatProperty();
    $other = chatProperty();
    $staff = PropertyTestHelper::addStaff($property);
    $foreign = PropertyTestHelper::addStaff($other);
    $housekeeper = PropertyTestHelper::addStaff($property, DefaultRoleEnum::Housekeeping);
    $url = route('ai-assistant.lobby.store', $property);
    $thread = $this->postJson($url, ['message' => 'Please help me.', 'handover' => true])->assertCreated()
        ->assertJsonPath('thread.waitingForStaff', true)->json('thread.id');
    $this->postJson($url, ['thread_id' => $thread, 'message' => 'Still waiting.', 'handover' => true])->assertCreated();
    PropertyAssistant::assertNeverPrompted();
    $notice = PropertyDatabaseNotification::query()->where('property_id', $property->id)->where('type', 'ai_chat_escalated')->sole();
    expect($notice->notifiable_id)->toBe($staff->id);
    expect($notice->data['url'])->toBe(route('ai-assistant.inbox.index', ['property' => $property->code, 'thread' => $thread], absolute: false));

    $detail = route('ai-assistant.inbox.show', [$property, $thread]);
    $this->actingAs($housekeeper)->getJson($detail)->assertForbidden();
    $this->actingAs($foreign)->getJson($detail)->assertNotFound();
    $this->actingAs($foreign)->getJson(route('ai-assistant.inbox.show', [$other, $thread]))->assertNotFound();
    $this->actingAs($staff)->get(route('ai-assistant.inbox.index', $property))
        ->assertInertia(fn (AssertableInertia $page) => $page->component('ai-assistant/inbox')->where('threads.0.id', $thread));
    $this->getJson($detail)->assertOk()->assertJsonPath('turns.1.message', 'Still waiting.');
    $this->postJson(route('ai-assistant.inbox.resolve', [$property, $thread]))->assertNoContent();
    $this->getJson($detail)->assertOk()->assertJsonPath('thread.status', 'resolved')->assertJsonPath('thread.resolvedByName', $staff->name);
});

test('staff see every chat on the All view and closing one starts the guest on a new chat', function (): void {
    PropertyAssistant::fake(['First answer.', 'Second answer.']);
    $property = chatProperty();
    $other = chatProperty();
    $staff = PropertyTestHelper::addStaff($property);
    $url = route('ai-assistant.lobby.store', $property);
    $thread = $this->postJson($url, ['message' => 'Is breakfast served?'])->assertCreated()->json('thread.id');

    $this->actingAs($staff)->get(route('ai-assistant.inbox.index', $property))
        ->assertInertia(fn (AssertableInertia $page) => $page->has('threads', 0)->where('waitingCount', 0));
    $this->get(route('ai-assistant.inbox.index', [$property, 'view' => 'all']))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('threads.0.id', $thread)
            ->where('threads.0.status', 'assistant')->where('threads.0.preview', 'Is breakfast served?'));
    $this->postJson(route('ai-assistant.inbox.close', [$other, $thread]))->assertNotFound();
    $this->postJson(route('ai-assistant.inbox.close', [$property, $thread]))->assertNoContent();
    $this->getJson(route('ai-assistant.inbox.show', [$property, $thread]))->assertJsonPath('thread.status', 'closed');

    $next = $this->postJson($url, ['thread_id' => $thread, 'message' => 'Hello again.'])->assertCreated()->json('thread.id');
    expect($next)->not->toBe($thread);
});

test('a chat of another property cannot be closed', function (): void {
    $property = chatProperty();
    $other = chatProperty();
    $thread = $this->postJson(route('ai-assistant.lobby.store', $property), ['message' => 'Help.', 'handover' => true])->json('thread.id');

    $this->actingAs(PropertyTestHelper::addStaff($other))
        ->postJson(route('ai-assistant.inbox.close', [$other, $thread]))->assertNotFound();
});

test('chats can be narrowed to the days of their last message', function (): void {
    $property = chatProperty();
    $staff = PropertyTestHelper::addStaff($property);
    $this->postJson(route('ai-assistant.lobby.store', $property), ['message' => 'Help.', 'handover' => true])->assertCreated();
    $today = app(PropertyToday::class)->date($property)->toDateString();

    $this->actingAs($staff)->get(route('ai-assistant.inbox.index', [$property, 'from' => $today, 'to' => $today]))
        ->assertInertia(fn (AssertableInertia $page) => $page->has('threads', 1));
    $this->get(route('ai-assistant.inbox.index', [$property, 'from' => '2020-01-01', 'to' => '2020-01-02']))
        ->assertInertia(fn (AssertableInertia $page) => $page->has('threads', 0));
});
