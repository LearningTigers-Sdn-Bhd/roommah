# Decisions

Add a row when you choose something another agent must know. Never edit an old row. Add a new one that replaces it.

| ID    | Date       | Decision                                                                                                                                    | Why                                                                              |
| ----- | ---------- | ------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------- |
| D-001 | 2026-12-11 | Laravel folders grouped by module, no modules package                                                                                       | Laravel discovery works without setup, and each file maps to its estatell source |
| D-002 | 2026-12-11 | Keep estatell's names for tables, columns and enums                                                                                         | The auditor can compare the two systems                                          |
| D-003 | 2026-12-11 | PostgreSQL and Redis everywhere, also in tests                                                                                              | Double-booking protection needs PostgreSQL constraints. Horizon needs Redis      |
| D-004 | 2026-12-11 | No accounting module                                                                                                                        | Bukku is excluded, and QNE is the only other provider                            |
| D-005 | 2026-12-11 | Clean create migrations, not estatell's 458                                                                                                 | There is no Roommah data to migrate yet                                          |
| D-006 | 2026-12-11 | Backend ships without pages. Tests do not require page files                                                                                | The owner builds the frontend                                                    |
| D-007 | 2026-12-11 | Property code prefix is `RM`                                                                                                                | `ES` is estatell's. The owner may change it before phase 02                      |
| D-008 | 2026-12-11 | Hotel extras (meals, packages, boats, facilities, kiosk) wait in phase 23                                                                   | Not needed for a working PMS                                                     |
| D-009 | 2026-12-11 | Dorm beds and day use are ported inside the core phases                                                                                     | They run through core room and rate code                                         |
| D-010 | 2026-12-11 | No recoverable passwords, no OTA passwords                                                                                                  | SEC-01, SEC-02                                                                   |
| D-011 | 2026-12-11 | QNE is excluded for now, by the owner                                                                                                       | Confirms D-004: no accounting provider is left                                   |
| D-012 | 2026-12-11 | Replaces D-008. Meals, packages, boats and facilities are required. Only the kiosk and card hardware wait, in phase 25                      | Owner's decision                                                                 |
| D-013 | 2026-12-11 | Horizon outside local admits the emails in `HORIZON_ADMINS` until phase 01 adds platform admin accounts                                     | Phase 00 has no roles yet, and Horizon must not be open to every user            |
| D-014 | 2026-12-11 | Replaces D-013. Horizon outside local admits platform admins with two-factor. An admin without two-factor gets the emailed new-device code  | estatell lets admins skip the code, so a stolen password alone would be enough   |
| D-015 | 2026-12-11 | Replaces D-007. Property code prefix is `RH` with a counter starting at 1101                                                                | Owner's decision for Roommah property codes                                      |
| D-016 | 2026-12-11 | A property cannot go live without an active Owner. Until one joins, an admin can send a new Owner invitation, which cancels the earlier one | A wrong or expired first invitation left the property with nobody to run it      |
| D-017 | 2026-12-11 | Staff cannot change, deactivate or reactivate someone who holds permissions they lack                                                       | Otherwise `staff.manage` alone could bring back or remove a Manager              |

## Open questions for the owner

| Question                                                                                                 | Needed by | Used until answered                        |
| -------------------------------------------------------------------------------------------------------- | --------- | ------------------------------------------ |
| Which mail provider? estatell uses MillionSend through a custom transport                                | Phase 03  | Laravel's built-in mailers, no custom code |
| May one person own or work at two properties with one email? Today an existing account cannot be invited | Phase 20  | No: each owner needs a new email           |
