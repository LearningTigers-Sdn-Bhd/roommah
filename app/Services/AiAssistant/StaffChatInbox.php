<?php

declare(strict_types=1);

namespace App\Services\AiAssistant;

use App\Data\AiAssistant\StaffChatRowData;
use App\Enums\AiAssistant\AiPlace;
use App\Enums\Staff\PermissionEnum;
use App\Models\AiAssistant\AiThread;
use App\Models\AiAssistant\AiTurn;
use App\Models\Property\Property;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/** The front desk's view of guest chats: which wait for staff, who they are from and what was last said. */
final class StaffChatInbox
{
    // shortcut: newest 100 chats, no paging. Paginate when a property keeps more than that within 90 days.
    private const int LIMIT = 100;

    /** @return list<StaffChatRowData> */
    public function list(Property $property, User $viewer, bool $waitingOnly, ?AiPlace $place, ?CarbonImmutable $from = null, ?CarbonImmutable $until = null): array
    {
        $threads = $this->query($property)
            ->when($place !== null, static fn (Builder $query) => $query->where('place', $place))
            ->when($from !== null, static fn (Builder $query) => $query->whereHas('latestTurn', static fn (Builder $turn) => $turn->where('created_at', '>=', $from)))
            ->when($until !== null, static fn (Builder $query) => $query->whereHas('latestTurn', static fn (Builder $turn) => $turn->where('created_at', '<', $until)))
            ->when($waitingOnly, fn (Builder $query) => $this->waiting($query)->latest('escalated_at'))
            ->orderByDesc(AiTurn::query()->selectRaw('max(created_at)')->whereColumn('ai_thread_id', 'ai_threads.id'))
            ->orderBy('id')->limit(self::LIMIT)->get();

        return $this->rows($threads, $viewer);
    }

    public function row(AiThread $thread, User $viewer): StaffChatRowData
    {
        return $this->rows($this->query($thread->property()->firstOrFail())->whereKey($thread->id)->get(), $viewer)[0];
    }

    public function find(Property $property, string $id): AiThread
    {
        return AiThread::query()->where('property_id', $property->id)->findOrFail($id);
    }

    public function waitingCount(Property $property): int
    {
        return $this->waiting(AiThread::query()->where('property_id', $property->id))->count();
    }

    /**
     * @param  Builder<AiThread>  $query
     * @return Builder<AiThread>
     */
    private function waiting(Builder $query): Builder
    {
        return $query->whereNotNull('escalated_at')->whereNull('resolved_at')->whereNull('closed_at');
    }

    /** @return Builder<AiThread> */
    private function query(Property $property): Builder
    {
        return AiThread::query()->where('property_id', $property->id)->withCount('turns')->with([
            'latestTurn',
            'resolver:id,name',
            'reservationUnit:id,reservation_id',
            'reservationUnit.guests' => static fn ($query) => $query->orderByDesc('is_primary')->orderBy('id')->with('guest:id,full_name'),
            'reservationUnit.nights.room:id,number',
        ]);
    }

    /**
     * @param  Collection<int, AiThread>  $threads
     * @return list<StaffChatRowData>
     */
    private function rows(Collection $threads, User $viewer): array
    {
        $guests = $viewer->can(PermissionEnum::GuestsView->value);
        $reservations = $viewer->can(PermissionEnum::ReservationsView->value);
        $cutoff = AiUsage::retentionCutoff();

        return array_values($threads->map(static function (AiThread $thread) use ($guests, $reservations, $cutoff): StaffChatRowData {
            $stay = $thread->reservationUnit;
            $last = $thread->latestTurn;

            return new StaffChatRowData(
                $thread->id,
                $thread->place->value,
                match (true) {
                    $thread->closed_at !== null => 'closed',
                    $thread->escalated_at === null => 'assistant',
                    $thread->resolved_at === null => 'waiting',
                    default => 'resolved',
                },
                $thread->escalated_at?->toIso8601String(),
                $last?->created_at->toIso8601String(),
                $last !== null && $last->created_at > $cutoff ? $last->guest_text : null,
                (int) $thread->turns_count,
                $stay?->nights->sortByDesc('date')->first(static fn ($night): bool => $night->room !== null)?->room?->number,
                $guests ? $stay?->guests->first()?->guest->full_name : null,
                $reservations ? $stay?->reservation_id : null,
                $stay?->id,
                $thread->resolved_at?->toIso8601String(),
                $thread->resolver?->name,
            );
        })->all());
    }
}
