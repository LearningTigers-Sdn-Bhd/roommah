# Phase 20 slice 3: Partners

## Built

- Admins can invite a partner, renew or revoke a pending invitation and suspend or reactivate an accepted account.
- The recipient sets their own password through a one-time setup link. Acceptance verifies their invitation email and opens the partner portal.
- Admins can assign or remove a property from a partner. The partner portal reads only currently assigned properties.

## Ported from estatell

| estatell file                                                                                                                     | Roommah file                                                                                             | Change                                                                                 |
| --------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------- |
| `Actions/Platform/InvitePartner.php`, `AcceptPartnerInvitation.php`, `ResendPartnerInvitation.php`, `RevokePartnerInvitation.php` | `app/Actions/Platform/IssuePartnerInvitation.php`, `AcceptPartnerInvitation.php`, `SetPartnerStatus.php` | Use a separate partner account, hashed links and encrypted queued mail.                |
| `Actions/Platform/MovePropertyToPartner.php`, `Services/Platform/PartnerProperties.php`                                           | `app/Actions/Platform/AssignPropertyPartner.php`, `app/Services/Platform/PartnerProperties.php`          | Keep the property code stable and scope list and detail queries to the active partner. |

## Left out

Public referral registration, partner-issued property codes, readable temporary passwords and bulk password operations. Property creation uses the existing admin route. Support access is in the following slice.

## Fixed while porting

| ID or new          | Problem                                                                                                           | Fix                                                                    | Test                |
| ------------------ | ----------------------------------------------------------------------------------------------------------------- | ---------------------------------------------------------------------- | ------------------- |
| Invitation replay  | A renewed or consumed link could act on the account if token validity were checked outside the write transaction. | Hash tokens and lock the partner and invitation in a consistent order. | `PartnerAccessTest` |
| Property isolation | A guessed code could reveal a direct or differently assigned property.                                            | Resolve it through the current partner's property relation.            | `PartnerAccessTest` |

## Behavior changes

Roommah keeps its common `RH` property code when a property is reassigned. Partners start as invitation-only accounts. An invitation expires after seven days and is replaced on resend. Revoking preserves the closed record.

## Frontend contract

| Method and URL                     | Route name                 | Page component                                                            | Props                                          | Permission                              |
| ---------------------------------- | -------------------------- | ------------------------------------------------------------------------- | ---------------------------------------------- | --------------------------------------- |
| GET `/admin/partners`              | `admin.partners.index`     | `admin/partners/index`                                                    | Paginated `partners: PartnerData[]`            | Admin                                   |
| GET `/partner`                     | `partner.index`            | `partner/properties/index`                                                | Partner name and paginated property summaries  | Active verified partner                 |
| GET `/partner/properties/{code}`   | `partner.properties.show`  | `partner/properties/show`                                                 | Partner name and the assigned property summary | Active verified partner with assignment |
| GET `/partner-invitations/{token}` | `partner-invitations.show` | `auth/accept-partner-invitation` or `auth/partner-invitation-unavailable` | Email and partner name for a usable token      | Guest, rate limited                     |

| Form route                                                                    | Fields and rules                                                                      | On success      | On refusal                                       |
| ----------------------------------------------------------------------------- | ------------------------------------------------------------------------------------- | --------------- | ------------------------------------------------ |
| POST `/admin/partners/invitations`, `admin.partners.invite`                   | Admin with 2FA. Name up to 150 characters and a new email.                            | Partner list    | Existing account or open invitation refused.     |
| POST `/admin/partners/{partner}/resend`, `admin.partners.resend`              | Admin with 2FA. No body.                                                              | Partner list    | Closed invitation refused.                       |
| PUT `/admin/partners/{partner}/status/{status}`, `admin.partners.status`      | Admin with 2FA. Use `revoked`, `suspended` or `active` for the applicable transition. | Partner list    | Invalid transition refused.                      |
| PUT `/admin/properties/{property}/partner`, `admin.properties.partner.update` | Admin with 2FA. Active `partner_id` or null for direct ownership.                     | Property detail | Unknown or inactive partner refused.             |
| POST `/partner-invitations/{token}`, `partner-invitations.accept`             | Guest, rate limited. Name, password and confirmation.                                 | Partner portal  | Invalid, expired, replaced or used link refused. |

## Results

Pint and PHPStan passed. The partner test suite passed with 5 tests and 60 assertions on the dedicated PostgreSQL database. Composer audit reported no security vulnerability advisories.

## Open

The owner owns the frontend. Phase audit is pending.
