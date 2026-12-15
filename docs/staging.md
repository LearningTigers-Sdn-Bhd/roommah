# Staging acceptance

Run this on the exact candidate SHA before production. Each check is pending until an operator records the date, SHA, synthetic reference, expected result, actual result and pass or fail. Keep secrets, access codes, guest details and raw provider payloads out of evidence.

## Isolate staging

1. Follow [first installation](deploy.md) using the staging column, including `export APP_ENV=staging DB_DATABASE=roommah_stage`. Use a separate host or isolated project, domain, database, Redis, private files, vault, application keys and mail sink. Never copy production data. Keep debug off and restrict staff access. Permit only the required webhook paths from outside.
2. Use synthetic guests, a dedicated property, test room type, bookable rate plan, two authorized staff and a test booking site. Keep live payments, production tax submissions, real locks, AI and outbound guest messages disabled. Allow only approved test destinations. A shared API hostname requires test credentials and test account selection as well.
3. Rebuild config and restart workers after settings change. Verify /up, Horizon, the scheduler and mail capture as in the [release checks](deploy.md). Disable each integration after its check. Stop if a provider cannot guarantee a test environment without charges.

## Channex

1. Select the staging API URL, test group, API key and webhook secret. Enable Channels for this property. Register the staging HTTPS URL ending in `/webhooks/channex`.
2. Sync structure and map one room type and rate. Push availability. Compare dates, rates and inventory in both systems.
3. Create a sandbox booking. Check signed delivery, revision acknowledgement and one reservation. Replay the same delivery and verify inventory drops only once.
4. Change dates and verify both nights reconcile. Cancel at the provider and confirm cancellation, acknowledgement and restored availability. Check for stuck jobs.

## Curlec

1. Leave all live credentials absent. Configure the three CURLEC_TEST values and matching account. Verify **test mode** in the dashboard and on the property before publishing the isolated site. Register the signed test callback at `/webhooks/curlec/test`.
2. Hold the last room and use the provider's simulated successful checkout. Check one captured test payment, one confirmed reservation, the folio and the email sink. Redeliver the signed callback and confirm there is no second posting.
3. Cancel through the supported workflow. Follow the test refund to its webhook, reconcile the refund and fee against the folio and check availability. Simulate a declined checkout on another hold and confirm no payment and release after expiry.

## TTLock

1. Use the test application, matching regional API and a dedicated lab lock and gateway. A regional URL alone does not select a sandbox. Never pair an occupied door. If test access or hardware is missing, mark this check blocked.
2. Set TTLOCK_QUEUE_CONNECTION to redis. Verify Horizon processes door-locks. Check gateway connectivity, lock time, property time zone and mapping to the synthetic room.
3. Check in a synthetic stay. Verify exactly one credential with the expected label and validity window. Check access on the lab device inside and outside the window. Keep the PIN private.
4. With a provider simulator or lab proxy, suppress one successful creation response. Allow reconciliation to match the exact label and PIN. Verify there is no duplicate. Check out, confirm gateway revocation and verify the credential no longer opens the lab lock. Check pending jobs after reconnecting.

## LHDN MyInvois

1. Select sandbox on the property. Configure preproduction client credentials, trial taxpayer, certificate and matching private key through protected settings. Keep MYINVOIS_FAKE false and production egress blocked.
2. Submit one synthetic SST folio. Check the sandbox portal for a valid version 1.1 signature and final validated status. Match its reference and totals in Roommah. On DS300 check issuer name formatting and the trial certificate chain before retrying.
3. Issue a partial credit note against the validated document. Verify the original reference, SST, credited amount and final validation in both systems. Verify a status refresh creates no duplicate.

## Two staff competing for the last room

1. Disconnect channel sync for this test. Pick an open business date and a room type with precisely one unit left for the full stay. Exclude outstanding holds and record the starting count.
2. Sign in as different authorized users in separate browser profiles. Prepare distinct synthetic guests with identical property, room type, dates, rate and occupancy. Leave both forms at final confirmation.
3. Submit together on a countdown. Inspect both responses. Require one confirmation and one availability refusal. Reload both calendars and the reservation list. Require zero availability, one new reservation and no duplicate unit, folio or payment. Cancel the winner, confirm one unit is available again and repeat with the submit order reversed. Any oversell blocks release.
4. For a synchronized database check, use a separate disposable copy of the same SHA on the staging host with dev dependencies, synthetic keys, no cached config and a dedicated PostgreSQL account restricted to throwaway test databases. Isolate Redis and disable outbound traffic. Never point the suite at the staging application database. Run the following from that copy.

```bash
APP_ENV=testing DB_CONNECTION=pgsql DB_URL='' DB_DATABASE=roommah_race_test \
php artisan test --compact --parallel --processes=2 \
  --filter='two staff starting transactions together'
```

Require one passing test. It synchronizes two transactions and expects one winner and one not_available result. Record the browser and database outcomes separately. If the staff UI is unavailable, leave browser acceptance pending.
