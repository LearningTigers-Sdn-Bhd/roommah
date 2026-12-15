# Phase 23 slice 8 — Package setup

## What changed

Added package rate plans, arrival periods, paying guest tiers, child overrides, activities and inclusion allocations. Setup locks the plan and saves each submitted collection atomically. The property flag defaults off.

## Ported from estatell

At 352deaf75, PackagePricing, PackageSupplements and InclusionAllocator map to Roommah PackagePricing and InclusionAllocator. SavePackagePricing and the inclusion and activity settings share SavePackageSetup.

## Left out

Selling, linked stays, folio posting and reporting follow separately. No frontend changes.

## Fixed while porting

Scoped package rows and checked room membership, duplicate child groups, session ownership and inclusive date and party overlap. PackageSetupTest covers disabled features, permissions, another property's plan, rollback and an odd cent. Completed missing Event folio match arms and corrected list and nullable types found by PHPStan in earlier extras work.

## Behavior changes

- D-PKG-01 follows the owner and existing per-room pricing. Every child pays once. Only extra adults use base occupancy. PackagePricingTest covers RM640 and RM760.
- D-PKG-02 corrects the missing percentage in estatell dayTour. A RM600 parent at −10% gives RM540. PackagePricingTest covers this.
- Day packages are excluded from nightly inventory. Channel price export is unavailable for packages. Package setup uses JSON and redirects.

## Frontend contract

- POST /admin/properties/{property}/packages/feature (admin.properties.packages.feature) requires admin 2FA and boolean active.
- Under /p/{property:code}/settings/rate-plans with settings.manage, POST settings.rate-plans.store accepts name, pricing_basis package, fixed_nights 0–30, package_unit per_guest or per_room and room_type_ids. Omit rooms for a day tour. Use the existing child-prices routes for per-guest fallback bands.
- GET /{ratePlan}/package (settings.rate-plans.package.show) returns plan settings, prices with child_amounts, activities and inclusions. PUT the same path (package.update) replaces supplied sections and redirects back with validation errors on refusal. Omit sections to keep them. Send an empty list to clear a section.
- prices take linked room_type_id (null for tours), arrival_from and arrival_to inclusive YYYY-MM-DD, amount as a decimal string, optional min_pax, max_pax and min_guests 1–99. children take property_age_group_id and amount. No overlapping tiers for a room. Derived packages use parent prices.
- activities take facility_id, optional facility_session_id, day_offset 0–60 and optional is_default_selected. inclusions take charge_item_id, optional meal_period_id, charging_unit, quantity 1–999, allocated_amount, starts_on arrival_day or day_after_arrival and ends_on departure_day or night_before_departure.
- Optional plan fields include tour_facility_id for day tours, extra_adult_amount, extra_child_amount, single_supplement, single_supplement_percent and bed_single_supplement_percent 0–500, child_with_one_adult_pays_adult and drop_out_pricing keep_price or reprice.

## Results

Pint dirty passed. PHPStan reported no errors. Composer audit found no security advisories.

Focused parallel tests passed in db_roommah_extras_test. Packages 6 (18 assertions), Rates 58, Facilities 34, Events 34, Folio 38, Reservations 44, Payments 4, NightAudit 81 and Channels 54.

## Open

Independent audit pending. Calendar display and channel distribution for package tiers remain outside these setup endpoints. The frontend must map child_amounts to children and send editable fields only.
