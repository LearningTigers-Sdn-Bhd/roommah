# Phase 20 slice 4: Support access

## Built

- Eligible admins and assigned partners can open a read-only preview as current staff. Confirmed two-factor authentication, owner consent, a reason and an active owner are required.
- The application retains the actor's login. It applies the selected staff identity for approved property reads only, then restores the actor. Sensitive pages and all writes are refused during the support session.
- The session is limited to one property for 30 minutes. It can be ended explicitly or through logout. Changes in consent, membership, property assignment or property availability stop access at the next read.
- Owners receive a mandatory in-app and email notice. Starting, reading and ending support access records the actor, represented staff ID and reason.

## Ported from estatell

| estatell file                                                                                    | Roommah file                                                                                       | Change                                                                          |
| ------------------------------------------------------------------------------------------------ | -------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------- |
| `Actions/Platform/StartImpersonation.php`, `StopImpersonation.php`, `RecordImpersonationEnd.php` | `app/Actions/Onboarding/StartSupportAccess.php`, `EndSupportAccess.php`, `RecordSupportAccess.php` | Keep the support actor signed in and store the bounded session and audit trail. |
| `Services/Platform/ViewAsStaff.php`, `Impersonation.php`                                         | `app/Services/Onboarding/SupportAccess.php`, support middleware                                    | Check eligibility, property assignment and consent on every view.               |

## Left out

Finance corrections during support access, multi-property switching within one session and exports or identity-document access. Use Stop before opening another support session.

## Fixed while porting

| ID or new | Problem                                                                                                              | Fix                                                                                                                                                                             | Test                                                                                                                          |
| --------- | -------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | ----------------------------------------------------------------------------------------------------------------------------- |
| SEC-17    | Partner access could expose staff operations without current consent or attribution.                                 | A confirmed two-factor actor can view allowlisted reads at one consenting property. Mask writes with an allowlist and preserve the actor in activity entries and owner notices. | `SupportAccessTest` verifies cross-property refusals, password, role, security and payout blocks, and real actor attribution. |
| Expiry    | Writing a zone-less timestamp into a PostgreSQL timestamp-with-time-zone column used the database session time zone. | Keep the zone in support, partner invitation and go-live review timestamps. Compare invitation expiry against an offset-bearing current timestamp.                              | The support expiry and partner invitation tests exercise the timestamps in the isolated PostgreSQL database.                  |

The architecture suite also caught partner entry points in undeclared module folders. The handlers and property-assignment services now use the Onboarding module, which can depend on Property and Platform.

## Behavior changes

Support access is read-only for both admins and partners. The owner is notified for either actor. The session expires after 30 minutes. Existing staff permissions remain in force for every permitted page, and the support actor never receives the staff user's login session.

## Frontend contract

| Method and URL                        | Route name                 | Page component    | Props                                                                                         | Permission                                                           |
| ------------------------------------- | -------------------------- | ----------------- | --------------------------------------------------------------------------------------------- | -------------------------------------------------------------------- |
| GET `/support/access/{property:code}` | `support.access.show`      | `support/view-as` | `property`, `allowed`, `staff: {id,name}[]`, `reasons`                                        | Platform admin or active partner assigned to that property           |
| GET allowed property pages            | Existing staff route names | Existing page     | Shared `supportAccess: SupportAccessData` with actor name, staff name, reason and expiration. | Active scoped support session and the represented staff permissions. |

| Form route                                                     | Fields and rules                                                                                                    | On success                             | On refusal                                                                  |
| -------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------- | -------------------------------------- | --------------------------------------------------------------------------- |
| POST `/support/access/{property:code}`, `support.access.start` | `staff_id` is an active member of the property, `reason` is `onboarding`, `support` or `setup_check`. Rate limited. | Property dashboard or onboarding page. | 404 for a foreign property or staff ID. 403 for unavailable consent or 2FA. |
| POST `/support/access/end`, `support.access.end`               | No body. Only ends the actor's current session.                                                                     | Admin or partner portal.               | The endpoint is safe to repeat.                                             |

## Results

Pint and PHPStan passed. Focused support tests passed with 3 tests and 45 assertions on the isolated database. Composer audit reported no security vulnerability advisories.

## Open

SEC-17 is implemented and tested, with the independent audit pending. The owner builds the preview, navigation and persistent support banner.
