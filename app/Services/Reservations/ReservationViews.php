<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Enums\Reservations\BuiltinReservationView;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationView;
use Illuminate\Support\Collection;

/**
 * Merges code-default built-in views with property-stored reservation_views rows.
 */
final class ReservationViews
{
    /**
     * @return Collection<int, ReservationView>
     */
    public function all(Property $property): Collection
    {
        $stored = ReservationView::query()
            ->where('property_id', $property->id)
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        $byBuiltin = $stored
            ->filter(static fn (ReservationView $view): bool => $view->builtin_key !== null)
            ->keyBy(static fn (ReservationView $view): string => $view->builtin_key->value);

        $custom = $stored->filter(static fn (ReservationView $view): bool => $view->builtin_key === null);
        $merged = collect();

        foreach (BuiltinReservationView::cases() as $builtin) {
            $merged->push($byBuiltin->get($builtin->value) ?? $this->defaultModel($property, $builtin));
        }

        foreach ($custom as $view) {
            $merged->push($view);
        }

        return $merged
            ->sortBy(static fn (ReservationView $view): array => [$view->position, $view->id ?? 0])
            ->values();
    }

    /**
     * @return Collection<int, ReservationView>
     */
    public function visible(Property $property): Collection
    {
        return $this->all($property)->filter(static fn (ReservationView $view): bool => ! $view->is_hidden)->values();
    }

    public function resolveOpen(Property $property, ?string $tabKey): ReservationView
    {
        $all = $this->all($property);

        if ($tabKey !== null && $tabKey !== '') {
            $matched = $all->first(static fn (ReservationView $view): bool => $view->key() === $tabKey);

            if ($matched instanceof ReservationView) {
                return $matched;
            }
        }

        $visible = $all->filter(static fn (ReservationView $view): bool => ! $view->is_hidden)->values();

        return $visible->first(static fn (ReservationView $view): bool => $view->builtin_key === BuiltinReservationView::All)
            ?? $visible->first()
            ?? $this->defaultModel($property, BuiltinReservationView::All);
    }

    private function defaultModel(Property $property, BuiltinReservationView $builtin): ReservationView
    {
        $view = new ReservationView([
            'builtin_key' => $builtin,
            'name' => $builtin->label(),
            'icon' => $builtin->icon(),
            'position' => $builtin->position(),
            'is_hidden' => false,
            'rule' => $builtin->rule(),
            'date_offset_days' => $builtin->defaultOffsetDays(),
            'date_span_days' => $builtin->defaultSpanDays(),
            'shows_everyone' => false,
            'sort' => $builtin->defaultSort(),
            'remark_kind' => $builtin->defaultRemarkKind(),
        ]);
        $view->property_id = $property->id;

        return $view;
    }
}
