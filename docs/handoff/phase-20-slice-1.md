# Phase 20 slice 1: Onboarding

## Built

- The admin's existing owner invitation is the setup link. Acceptance verifies the email, creates the Owner membership and signs the owner in. The dashboard opens the wizard when the owner has one accessible property and it is onboarding.
- The wizard shows the current step, required step counts, dependency locks, optional skips and Review. It recalculates progress from live settings and inventory. Review is available as a checklist throughout setup.
- Wizard forms use the existing settings requests, controllers and Actions. Successful submissions return to their wizard section. The existing settings pages are linked for editing and advanced operations.
- The hourly scheduler queues reminders after 24 and 72 hours of inactivity. The owner can opt out of email and in-app reminders. A pending owner with an open invitation from an active admin receives a renewed setup link through the existing invitation flow.

## Ported from estatell

Source revision `352deaf75`. The paths below are relative to each repository.

| estatell file                                                                                                                             | Roommah file                                                                                                                                           | Change                                                                                   |
| ----------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------ | ---------------------------------------------------------------------------------------- |
| `Actions/Onboarding/CompleteOwnerSetup.php`, `SendOwnerSetupLink.php`                                                                     | Existing `app/Actions/Staff/InviteFirstOwner.php`, `AcceptStaffInvitation.php`                                                                         | Reused Roommah's invitation and account creation flow.                                   |
| `Enums/OnboardingStep.php`, `Services/Onboarding/OnboardingProgress.php`, `Services/Onboarding/Checks/`                                   | `app/Enums/Onboarding/Step.php`, `app/Services/Onboarding/`                                                                                            | Read the Roommah property, registration, inventory, payment, tax and rate data.          |
| `Actions/Onboarding/SkipOnboardingStep.php`                                                                                               | `app/Actions/Onboarding/SetStepSkip.php`                                                                                                               | Reversible skip for optional steps and the no-tax answer.                                |
| `Http/Middleware/EnsureOnboarding.php`, `Http/Requests/Onboarding/OnboardingStepRequest.php`                                              | `app/Http/Middleware/EnsureOnboardingOwner.php`, `RequireUnlockedOnboardingStep.php`                                                                   | Check active property access, verified owner and step dependencies before wizard writes. |
| `Actions/Onboarding/SendOnboardingReminder.php`, `Services/Onboarding/DueOnboardingReminders.php`, `Notifications/OnboardingReminder.php` | `app/Actions/Onboarding/SendOnboardingReminder.php`, `app/Services/Onboarding/DueReminders.php`, `app/Notifications/Onboarding/OnboardingReminder.php` | Recheck eligibility under a property lock and use native notification preferences.       |

## Left out

- Go-live requests, business date opening, partner and support access, group mode and the admin onboarding board belong to later slices.
- Channel manager is an existing separately managed integration. The estatell credential collection, Wastays imports, public registration and temporary passwords are out of scope.

## Fixed while porting

| ID or new         | Problem                                                                                                              | Fix                                                                                                                   | Test                                                |
| ----------------- | -------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------- | --------------------------------------------------- |
| Setup link        | Estatell uses a separate signed setup URL for an unverified account. Roommah already has one-time owner invitations. | Use the existing hashed invitation and locked acceptance transaction. Renewing an invitation revokes its predecessor. | `WizardTest`, `RemindersTest`                       |
| Property scope    | Wizard URLs and nested IDs could expose another property's setup or hand writes to the wrong settings action.        | Verify membership before wizard access and preserve scoped bindings and Form Request checks.                          | `WizardTest`                                        |
| Step locking      | A preview could submit before its prerequisite completed.                                                            | Apply the same dependency check on wizard writes and skip operations.                                                 | `WizardTest`                                        |
| Reminders         | Repeated scheduler runs or stale queued notices could send another reminder for the same period.                     | Lock and claim the stage per property. Recheck the activity timestamp, stage, status and preferences on delivery.     | `RemindersTest`                                     |
| Generated routing | Mapping a second URL directly to a settings controller method changes its Wayfinder callable into a dictionary.      | Use distinct wizard entry points that delegate to the same settings handlers.                                         | Isolated Wayfinder generation and TypeScript check. |

## Behavior changes

- The setup link lasts 72 hours and uses the existing one-time staff invitation page. Renewing a pending owner's invitation replaces the old link. Setup email delivery applies before the owner has an account and can set preferences.
- Check-in uses the property's current times and published default registration terms. A room-sold type needs 30 days of prices on one active, assigned standalone nightly plan. Roommah does not require a plan with a reserved name. The check uses the property's time zone.
- Existing settings remain available with their current permissions. Wizard submissions add dependency checks. Existing routes marked live-only continue to show the not-live page, which now offers the owner a wizard link.
- Progress uses `locked`, `not_started`, `in_progress` and `done`. Removing qualifying settings can move a step back. Skipped steps and reminder delivery stages are the only new persisted onboarding state.

## Frontend contract

Use named Wayfinder routes. In the forms table, URL paths and names are relative to `/p/{property:code}/onboarding` and `property.onboarding.`. Wizard permissions require an authenticated, verified owner with active access to the onboarding property. Each settings form also uses the existing permission named below.

| Method and URL                              | Route name                               | Page component                                            | Props                                                                           | Permission                        |
| ------------------------------------------- | ---------------------------------------- | --------------------------------------------------------- | ------------------------------------------------------------------------------- | --------------------------------- |
| GET `/p/{property:code}/onboarding/{step?}` | `property.onboarding.show`               | `onboarding/wizard`                                       | `property: CurrentPropertyData`, `selectedStep: Step`, `progress: ProgressData` | Verified Owner                    |
| GET `/p/{property:code}/not-live`           | `property.not-live`                      | `property/not-live`                                       | Existing `property` plus `onboardingUrl: string\|null`                          | Active member, link for the Owner |
| GET, POST `/invitations/{token}`            | `invitations.show`, `invitations.accept` | `auth/accept-invitation` or `auth/invitation-unavailable` | Existing `email`, `propertyName`, `roleName`                                    | Guest with usable token           |
| POST `/admin/properties/{property}/owner`   | `admin.properties.owner.invite`          | Existing owner detail after redirect                      | Existing owner state and invitation metadata                                    | Admin with 2FA                    |

`ProgressData` contains `current`, `requiredDone`, `requiredTotal` and ordered `steps: StepData[]`. Each step has `step`, `label`, `state`, `required`, `skippable`, `skipped`, `blockedBy` and `settingsRoutes` (named settings routes taking the property code). The root selects `current`. Review uses `requiredDone === requiredTotal` for readiness and offers no go-live mutation. Existing settings pages supply field options and editable records.

| Form route                                                                                                         | Fields and rules                                                                                                                                                                  | On success                                              | On refusal                                       |
| ------------------------------------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------- | ------------------------------------------------ |
| PUT `/basics`, `basics.update`                                                                                     | `settings.manage`. `UpdatePropertyProfileRequest` accepts required `name`, address, city, optional ISO country and contact fields.                                                | Wizard Basics                                           | Shared refusal rules below                       |
| PUT `/basics/settings`, `basics.settings.update`                                                                   | `settings.manage`. `UpdatePropertySettingsRequest` accepts ISO currency, time zone, locale and operational settings.                                                              | Wizard Basics                                           | Shared refusal rules below                       |
| PUT `/check-in-essentials`, `check-in-essentials.update`                                                           | `settings.manage`. Same request, with `check_in_time` and `check_out_time` in `H:i`.                                                                                              | Wizard Check-in essentials                              | Shared refusal rules below                       |
| PUT `/check-in-essentials/registration-card`, `check-in-essentials.registration-card.update`                       | `settings.manage`. `UpdateRegistrationCardSettingsRequest` accepts scope, required-card flag, optional retention days and a decimal security deposit.                             | Wizard Check-in essentials                              | Shared refusal rules below                       |
| POST `/team`, `team.store`                                                                                         | `staff.manage`. `BulkInviteStaffRequest` accepts `rows[]` with email and assignable local role ID.                                                                                | Wizard Team                                             | Shared refusal rules below                       |
| POST `/room-types`, PUT `/room-types/{roomType}`, `room-types.store`, `room-types.update`                          | `rooms.manage`. `RoomTypeRequest` accepts name, sell unit, capacities, occupancy and optional property terms.                                                                     | Wizard Room types                                       | Shared refusal rules below                       |
| POST `/rooms`, PUT `/rooms/{room}`, `rooms.store`, `rooms.update`                                                  | `rooms.manage`. `RoomRequest` accepts number, active local room type, optional local room group and print label.                                                                  | Wizard Rooms                                            | Shared refusal rules below                       |
| POST `/taxes`, PUT `/taxes/{tax}`, `taxes.store`, `taxes.update`                                                   | `settings.manage`. `TaxRequest` accepts label/code, rate type, decimal rate, flags and optional registration number. Use the existing room-revenue settings link to assign taxes. | Wizard Taxes                                            | Shared refusal rules below                       |
| POST `/payment-methods`, PUT `/payment-methods/{paymentMethod}`, `payment-methods.store`, `payment-methods.update` | `settings.manage`. `PaymentMethodRequest` accepts label/code, type, surcharge fields, reference requirement and active flag.                                                      | Wizard Payment methods                                  | Shared refusal rules below                       |
| POST `/basic-rate/plans`, `basic-rate.plans.store`                                                                 | `settings.manage`. `CreateRatePlanRequest` accepts plan name, pricing basis and optional local room-type IDs.                                                                     | Wizard Basic rate                                       | Shared refusal rules below                       |
| PUT `/basic-rate`, `basic-rate.update`                                                                             | `rates.manage`. `SaveBulkRatesRequest` accepts `from`, `to`, `plans[]` with assigned room types and pricing by ISO weekday number. Rates are decimal strings.                     | Wizard Basic rate                                       | Shared refusal rules below                       |
| POST `/charge-items`, PUT `/charge-items/{chargeItem}`, `charge-items.store`, `charge-items.update`                | `settings.manage`. `StoreChargeItemRequest` accepts name, code and category. `UpdateChargeItemRequest` also accepts unit, price, tax IDs and flags.                               | Wizard Charge items                                     | Shared refusal rules below                       |
| POST `/discounts`, PUT `/discounts/{discount}`, `discounts.store`, `discounts.update`                              | `settings.manage`. `DiscountRequest` accepts name, code, type, value, scope, eligible charges and flags.                                                                          | Wizard Discounts                                        | Shared refusal rules below                       |
| POST, DELETE `/{step}/skip`, `skip`, `unskip`                                                                      | No body. Team, Taxes, Charge items or Discounts. Finish prerequisites first. Taxes represents the no-tax answer.                                                                  | Selected wizard step                                    | Locked or required steps return a refusal.       |
| POST `/invitations/{token}`, `invitations.accept`                                                                  | Existing `AcceptStaffInvitationRequest` accepts name, password and confirmation. Email is taken from the token.                                                                   | Dashboard, then wizard for a single onboarding property | Existing unavailable-link response and throttle. |

Shared refusal rules are 404 for an inaccessible property or foreign nested record, 403 for an unauthorized write, validation errors for invalid fields, and a message naming the blocking step when locked. JSON Action refusals use 422. Browser submissions use existing Inertia form errors and toast behavior.

## Results

- Initial base and handoff base `8cab04edfcac0b0e9cdb0a142645a09e6588f774`. Branch `feat/onboarding-groups`. Local worktree `~/.codex/worktrees/roommah-onboarding/roommah`. The branch is for local audit.
- Shared surfaces are additive route registration, the notification type, property access metadata and two isolated migrations. The city-ledger permission list and migration files are outside this diff.
- PostgreSQL test database `roommah_onboarding_test` verified inside Pest before migrations. Parallel workers connected to its suffixed databases. Both onboarding migrations applied, rolled back by explicit path and reapplied on the dedicated database.
- Wayfinder route and action generation and `tsc --noEmit` passed with generated files in a temporary directory. The existing settings action remained callable. The raw `composer ci:check` stopped at TypeScript because the clean worktree lacked generated Wayfinder files. Its checks were run separately to respect the frontend file boundary.

Local check output:

```text
vendor/bin/pint --dirty --format agent
{"tool":"pint","result":"passed"}

vendor/bin/phpstan analyse --memory-limit=1G
[OK] No errors

php artisan test --compact --parallel --processes=2 tests/Feature/Onboarding
{"tool":"pest","result":"passed","tests":9,"passed":9,"assertions":170}

php artisan test --compact --parallel --processes=3
{"tool":"pest","result":"passed","tests":1554,"passed":1554,"assertions":13160}

composer audit
No security vulnerability advisories found.
```

## Integration after rebase

City ledger is now available on the base. The optional Companies step reads active company records and links to `finance.city-ledger.companies.index`. Wizard `POST /p/{property:code}/onboarding/companies` and `PUT /p/{property:code}/onboarding/companies/{company}` use `property.onboarding.companies.store` and `property.onboarding.companies.update`. They use `company.manage`, the Basics prerequisite and the existing City Ledger company request and Actions. The form accepts the same company details as City Ledger, including optional portal email on create. A foreign company ID returns 404. Skipped Companies appears in post-opening recommendations. The focused suite passed with 14 tests and 262 assertions after rebase.

## Open

- Owner frontend and visual acceptance. The wizard page is owned by the frontend.
- Auditor identity and verdict were outside the assignment. Go-live and the following slices await audit.
