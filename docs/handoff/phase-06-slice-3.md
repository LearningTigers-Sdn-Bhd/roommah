# Phase 06 slice 3: Quote service and pricing strategies

## Built

- Pricing strategies (`StayPricing` contract, `NightlyPricing`, `PerRoomPricing`, `PerGuestPricing`, `PerBedPricing`, `DayUsePricing`) and immutable value objects (`NightPrice`, `PricedNights`, `StayContext`, `QuoteRefused`).
- `RateQuoteService` (`quote()`, `priceNights()`, `quoteDayUse()`, `isChildBed()`) and immutable quote results (`RateQuote`, `DayUseQuote`, `RateQuoteRequest`).
- `RestrictionCheck` (`violations()` for nightly stays and `dayUseViolations()` for day use) enforcing exact dates (occupied nights for `stop_sell`, arrival date for arrival weekdays / `closed_to_arrival` / `min_stay` / `max_stay`, checkout date for `closed_to_departure`).
- `PricingBasis::strategy()` mapping nightly bases to their strategy class while keeping the contract open to future strategies (e.g. `PackagePricing` in phase 23).

## Ported from estatell

| estatell file                                                                                                                                                                                                                      | Roommah file                              | Change                                                                                                                                                                                     |
| ---------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| `Services/Rates/RateQuoteService.php`                                                                                                                                                                                              | `app/Services/Rates/RateQuoteService.php` | Replaced `app()` calls with constructor injection; added explicit property-scope check on room types; omitted package/inclusions (phase 23); derived/stay-discount hooks added in slice 4. |
| `Services/Rates/RateQuote.php`, `RateQuoteRequest.php`, `DayUseQuote.php`                                                                                                                                                          | `app/Services/Rates/*.php`                | `final readonly` value objects; omitted package refusal constants until phase 23.                                                                                                          |
| `Services/Rates/RestrictionCheck.php`                                                                                                                                                                                              | `app/Services/Rates/RestrictionCheck.php` | Added `property_id` filter on every `Rate::query()`.                                                                                                                                       |
| `Services/Rates/Pricing/StayPricing.php`, `NightlyPricing.php`, `PerRoomPricing.php`, `PerGuestPricing.php`, `PerBedPricing.php`, `DayUsePricing.php`, `NightPrice.php`, `PricedNights.php`, `StayContext.php`, `QuoteRefused.php` | `app/Services/Rates/Pricing/*.php`        | Scoped `Rate::query()` by `property_id`; `strict_types` and `final`; exact Brick `Money`/`BigDecimal` half-up arithmetic.                                                                  |

## Left out

- Package pricing (`PackagePricing`, `PackagePricePart`, `QuoteParty`, `InclusionAllocator`) — phase 23.
- Derived plan resolution and long-stay discounts inside `RateQuoteService` — wired in slice 4.

## Fixed while porting

| ID or new | Problem                                                                                         | Fix                                                                                                    | Test                                                                           |
| --------- | ----------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------ |
| New       | `RateQuoteService` used `app()` service locator to resolve strategy classes                     | Constructor-injected strategies and matched on `PricingBasis`                                          | `tests/Arch/CodeRulesTest.php`, `tests/Feature/Rates/RateQuoteServiceTest.php` |
| New       | `NightlyPricing`, `DayUsePricing`, and `RestrictionCheck` queried `rates` without `property_id` | Added `property_id` filter to all queries and verified `$roomType->property_id === $plan->property_id` | `tests/Feature/Rates/RateQuoteServiceTest.php`                                 |

## Behavior changes

- None. All nightly, child age-band, single-supplement, complimentary, day-use, and restriction calculations match estatell's test fixtures to the exact cent.

## Frontend contract

- Internal service layer only; no new routes or Inertia pages in this slice.

## Results

```text
npm run check
Passed

vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

vendor/bin/phpstan analyse --memory-limit=1G
[OK] No errors (685/685 files)

php artisan test --compact
Tests: 697 passed (4513 assertions)

composer audit
No security vulnerability advisories found.
```

## Open

- None.
