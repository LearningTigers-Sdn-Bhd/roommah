# Admin partners, commissions and vouchers

## Built

- Partners, commissions, vouchers and voucher detail pages follow the properties layout. Commissions and vouchers share one sidebar entry.
- Row count and rows per page on those tables.
- Add partner: invite by email, with a temporary password, or in bulk (grid, CSV or XLSX).
- A sign-in message shown once, and password reset.

## Ported from estatell

`CreatePartnerWithTemporaryPassword`, `BulkCreatePartners`, `ResetPartnerTemporaryPassword` and the partner import reader, rewritten on Roommah's initial password rule.

## Left out

Stored temporary passwords and their exports (D-010, SEC-01). Property code prefix (D-027). A separate set-password page: the existing first sign-in step does it.

## Behavior changes

- The password is shown once. It works for 72 hours, not 14 days.
- First sign-in needs a code sent to the partner's email.
- A signed-in user whose account has an initial password is now signed out.
- Partner list shows 25 rows by default, was 30.
- Symfony and Guzzle were upgraded to clear `composer audit`.

## Results

See the pull request checks.

## Open

- Nothing was checked in a browser.
