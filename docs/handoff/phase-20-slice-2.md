# Phase 20 slice 2: Go-live

## Built

- Owners can submit a ready property. With approval disabled, submission opens the first business date and makes the property live in one transaction.
- With approval enabled, the request freezes staff writes until the owner withdraws or an admin approves or sends it back. Requests keep their note and flagged steps. Approval accepts an optional earlier opening date.
- The post-opening checklist reads current configuration and saves explicit dismissals.

## Ported from estatell

| estatell file                                                                                                              | Roommah file                                                                                                             | Change                                                                                    |
| -------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------ | ----------------------------------------------------------------------------------------- |
| `Actions/Onboarding/GoLive.php`, `RequestGoLive.php`, `ApproveGoLive.php`, `RejectGoLive.php`, `WithdrawGoLiveRequest.php` | `app/Actions/Onboarding/SubmitGoLive.php`, `DecideGoLive.php`, existing `app/Actions/BusinessDates/MakePropertyLive.php` | Use Roommah's transaction, active-owner check, document prefix and business date opening. |
| `Services/Onboarding/OnboardingProgress.php`, `GoLiveRequests.php`                                                         | `app/Services/Onboarding/GoLiveReviews.php` and the wizard's progress service                                            | Calculate readiness again at submission and approval.                                     |
| `Services/Onboarding/RecommendedChecklist.php`                                                                             | `app/Services/Onboarding/RecommendedSetup.php`                                                                           | Expose the post-opening checklist to the dashboard via a property-scoped endpoint.        |

## Left out

Temporary passwords, Wastays migration and plans for refreshing company credentials. The wizard frontend and the celebration belong to the owner.

## Fixed while porting

| ID or new     | Problem                                                                | Fix                                                                                                                | Test         |
| ------------- | ---------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------ | ------------ |
| Approval      | Staff could change settings while a property was being reviewed.       | Block writes to pending properties except owner withdrawal. Recheck setup under the property lock before approval. | `GoLiveTest` |
| Business date | A duplicate approval or future opening date could open an invalid day. | Claim the single pending row under lock and reuse the existing business-date action.                               | `GoLiveTest` |

## Behavior changes

The early admin opening route remains available for onboarding properties. Once a request is pending it must be resolved through the review endpoints. Admins get a request email and can review the pending property. Owners get the existing went-live notification and rejection notices. The notification and approval flow uses Roommah's active memberships and queued mail.

## Frontend contract

| Method and URL                                 | Route name                             | Page component                    | Props                                                                                          | Permission                                                |
| ---------------------------------------------- | -------------------------------------- | --------------------------------- | ---------------------------------------------------------------------------------------------- | --------------------------------------------------------- |
| GET `/p/{property:code}/onboarding/{step?}`    | `property.onboarding.show`             | `onboarding/wizard`               | Existing props plus `readOnly`, `requireApproval`, and nullable `GoLiveReviewData` as `review` | Verified Owner                                            |
| GET `/admin/properties/{property}/go-live`     | `admin.properties.go-live.review`      | `admin/properties/go-live-review` | `property`, `progress`, `review` and property-local `today`                                    | Platform admin                                            |
| GET `/p/{property:code}/setup-recommendations` | `property.setup-recommendations.index` | JSON                              | `items: RecommendationData[]`                                                                  | Verified staff with `settings.manage` for a live property |

| Form route                                                                                               | Fields and rules                                                                                                         | On success                                                                 | On refusal                                                          |
| -------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------- | ------------------------------------------------------------------- |
| POST `/p/{property:code}/onboarding/go-live`, `property.onboarding.go-live.submit`                       | Verified Owner, no body. All required steps must be complete.                                                            | Review if approval is required. Otherwise dashboard with `wentLive` flash. | Missing step is named.                                              |
| DELETE same URL, `property.onboarding.go-live.withdraw`                                                  | Verified Owner, no body. Review must be pending.                                                                         | Editable Review                                                            | Conflict if review is closed.                                       |
| POST `/admin/properties/{property}/go-live/approve`, `admin.properties.go-live.approve`                  | Admin with 2FA. Optional `opening_date` in `YYYY-MM-DD`, no later than today at the property.                            | Admin property detail                                                      | Invalid date or readiness refusal, or conflict for a closed review. |
| POST `/admin/properties/{property}/go-live/reject`, `admin.properties.go-live.reject`                    | Admin with 2FA. Required `note` up to 2,000 characters, optional list of distinct step keys in `flags` excluding Review. | Admin property detail                                                      | Validation errors or conflict for a closed review.                  |
| POST `/p/{property:code}/setup-recommendations/{item}/dismiss`, `property.setup-recommendations.dismiss` | Live property and `settings.manage`. Use the recommendation key.                                                         | Property dashboard                                                         | 403 for missing permission or 404 for another property.             |

## Results

Pint passed. PHPStan passed with zero errors. Focused onboarding tests passed with 13 tests and 246 assertions on `roommah_onboarding_test`. Architecture tests passed with 9 tests. Composer audit reported no security vulnerability advisories.

## Open

Owner frontend wiring and phase audit.
