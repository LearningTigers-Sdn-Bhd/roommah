# Phase 18 slice 3: Guest registration and check-in

## Built

- Stay-scoped pre-arrival details, private identity photos, published terms and registration card signing.
- Self check-in against the existing FrontDesk action, after validating the open business date, local arrival window, assigned room or bed, readiness, identification, signature and required payment.
- A separate PIN endpoint checks the live session grant, occupied room, current valid credential and guest prerequisites on every call. PINs never enter Inertia props or checkout history.

## Ported from estatell

| estatell file                                                                                                              | Roommah file                                                                                   | Change                                                                                        |
| -------------------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------- |
| `app/Actions/Concierge/{SaveConciergeIdentity,CheckInConciergeStay}.php`, `app/Actions/Kiosk/SignStayRegistrationCard.php` | `app/Actions/SelfCheckIn/`, `app/Http/Controllers/SelfCheckIn/GuestRegistrationController.php` | Use one stay-scoped grant, scoped private files, actual published terms and FrontDesk guards. |
| `app/Services/{Kiosk/KioskEligibility,FrontDesk/SelfCheckInPayment}.php`                                                   | `app/Services/SelfCheckIn/{ArrivalEligibility,SelfCheckInPayment,ReadyArrivalRoom}.php`        | Read required taxes and deposits against net completed unit payments, including refunds.      |
| `app/Services/Kiosk/KioskPin.php`                                                                                          | `app/Services/SelfCheckIn/GuestStayPin.php`                                                    | Read live room, window and prerequisites on every request.                                    |

## Left out

Kiosk hardware, staff ID override, raw ID or signature exposure, geolocation capture and sending a PIN by email. Desk staff handle other occupants' cards when property rules require them.

## Fixed while porting

| ID or new | Problem                                                           | Fix                                                                                                | Test               |
| --------- | ----------------------------------------------------------------- | -------------------------------------------------------------------------------------------------- | ------------------ |
| New       | Replayed or delayed PIN reads could return the previous room code | Re-read the stay, matching room/window, deposit, identification and signature before returning it. | `GuestArrivalTest` |
| New       | Desk and guest can check in the same stay at once                 | Guest check-in takes the FrontDesk stay lock and resolves the grant again under lock.              | `GuestArrivalTest` |

## Behavior changes

An unready assigned room requires the desk or a later retry. Guest auto-assignment picks only clean or inspected candidates while preserving lock priority among them. A TTLock outage leaves check-in committed; guests can retry a temporary issuance failure when `retryable` is true. Poll `GET /pin` after a retry. Permanent failures and failed removals require the desk.

## Frontend contract

All routes below use `/self-check-in/{property:code}/stay` and require the verified stay session grant. No client-provided unit ID. JSON endpoints have no page components; render from `self-check-in/stay`.

| Method and suffix             | Route name                            | Response                                                                                                                           |
| ----------------------------- | ------------------------------------- | ---------------------------------------------------------------------------------------------------------------------------------- |
| `GET /eligibility`            | `self-check-in.eligibility`           | `{eligible, reason}`; the preview does not assign a room or mutate the ledger.                                                     |
| `POST /check-in`              | `self-check-in.check-in`              | `{checkedIn: true}` on success. No form fields. Repeats do not post or check in twice. 409 `{error: {code, message}}` for refusal. |
| `GET /pin`                    | `self-check-in.pin`                   | `GuestPinData {status,code,validFrom,validUntil,roomNumber,retryable}`. Only `ready` includes a code and room. Private/no-store.   |
| `POST /pin/retry`             | `self-check-in.pin.retry`             | No fields. Returns 202 pending, 409 if ineligible or 429 after three retries per stay in ten minutes.                              |
| `GET /registration`           | `self-check-in.registration.show`     | `GuestRegistrationData`: signature and ID readiness, public terms, and allowed fields.                                             |
| `POST /registration/details`  | `self-check-in.registration.details`  | Saves allowed details for primary guest.                                                                                           |
| `POST /registration/identity` | `self-check-in.registration.identity` | Saves a private ID document and photos.                                                                                            |
| `POST /registration/sign`     | `self-check-in.registration.sign`     | Signs only current terms for the primary guest's card.                                                                             |

Registration writes return the refreshed `GuestRegistrationData`. Details accepts name, nationality, date of birth, gender, phone, address, vehicle plate and remarks when visible. Email and client-selected identity document IDs are refused. Identity accepts document type and number, optional issuing country and expiry, and real JPEG, PNG or WebP files up to 5 MiB each (4096 px per side, 8 MP); required MyKad needs both sides. Sign accepts locale, expected terms ID, consent, checklist ticks, signature PNG, signer name and optional marketing consent. Validation failures return 422. Missing grants return 404.

## Results

- Focused integration: 49 of 50 passed initially; the eligibility route lacked property binding. After the fix, GuestArrival and architecture: 13 passed, 67 assertions. This includes the guest-versus-desk race across two PostgreSQL connections, which produced one check-in activity.
- Pint and PHPStan passed. Composer audit found no advisories.

## Open

- Shared code: `routes/self-check-in.php`, `app/Actions/FrontDesk/AutoAssignRooms.php`, and existing registration/guest signing boundaries listed above. No schema rewrite or frontend edits.
- Door PIN sequencing is tested with simulated locks only. Staged hardware verification remains required.
