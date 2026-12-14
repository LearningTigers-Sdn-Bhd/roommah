# Channels and booking integration audit

The backend combines the channel manager and the booking engine on the audited reports baseline `fa4d4ed`. No frontend files changed. The source comparison uses estatell `352deaf75`.

## Behavior changes

- Both webhook handlers use only the signed JSON body for event data. Query parameters cannot supply a missing event, property or payload.
- A Channex revision cannot move between properties or bookings on replay. The room and plan must agree. Revisions are sorted by UTC time even when the feed mixes offsets.
- Channel setup filters credential fields from both the form and the outgoing settings. Revision and alert storage discard payment card fields. A virtual card retains only its flag and effective date.
- Each mapping row exposes `ratePlanMappingId` as a nullable string matching `ChannelRatePlanOptionData.value`. Submit the selected value as `rate_plan_mapping_id`. Child fees stay decimal throughout formatting.
- Pending online refunds block closing a folio. A failed refund can be retried only within the matching property and folio, with permission and sufficient remaining funds. Invalid refund IDs return 404.

## Evidence

| Check                                                                                | Observed result                                                                                                                                  |
| ------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------ |
| PostgreSQL upgrade from a seeded reports database                                    | 25 migrations applied, rolled back and reapplied. The original user remained. Both catalogue seeders ran. A repeat migration had no work.        |
| Four simultaneous hold requests for one room                                         | One 201, three 422 responses with `not_available`, one hold and one channel change                                                               |
| Four simultaneous requests with the same idempotency key and a shared database cache | One creation and three replays, one hold and one channel change                                                                                  |
| Five simultaneous deliveries of one signed test payment                              | One reservation and one posted payment                                                                                                           |
| Two simultaneous paid orders after both holds expired for the last room              | One reservation, one posted payment and one pending refund                                                                                       |
| Hold and cancellation lifecycle                                                      | `ChannelInventoryTest` checks stay nights, release, expiry, confirmation, replay and transaction rollback                                        |
| Security register                                                                    | SEC-02 in `ChannelConnectionTest` and `ChannelIsolationTest`, SEC-06, SEC-10 and SEC-19 in `BookingApiAccessTest`, SEC-07 in `CurlecPaymentTest` |

The concurrency checks used separate PHP processes on a disposable PostgreSQL database. The payment provider was a test double and outbound HTTP was blocked. The tests verify local refund creation. Provider settlement requires the sandbox.

## External acceptance still required

Use a non-production environment with queue workers and the scheduler running. Set credentials through the environment. The example file contains only setting names and defaults.

1. **Channex staging** — Configure the staging API key, group, webhook secret and a test property. Enable Channels for the property. Sync structure and a room and rate mapping, push availability and verify it in Channex. Deliver a staging booking, change and cancel it. Check signed delivery to `/webhooks/channex`, revision acknowledgements, reservation changes and restored inventory in both systems.
2. **Curlec test mode** — Configure only the test keys and test webhook secret. Use a published test site with a test-mode property. Hold the last room, pay in test checkout, verify the signed event at `/webhooks/curlec/test` and check the single payment and reservation. Cancel, verify the refund webhook, folio and availability. Confirm the test notifications.

Record the test date, non-sensitive references and outcome before marking each provider verified. Neither check requires production credentials.
