# Frontend wave 3: back office

Branch `feat/back-office-pages`. Staff only. No price, tax, balance, posting or provider rules changed. Browser results recorded in the integration section.

## 1. Night audit

- `night-audit/panel`: new authorized GET on NightAuditController returns the existing AuditPanel as `panel`. The JSON routes remain available. ManualAuditTest covers property isolation, denied staff and operator-only readiness.
- Staff can inspect blockers, fees, warnings, schedule, current progress and the last result. Entry actions open reservations, folios and checkout, preview check-in, assign, extend, mark no-show, retry charges or dismiss with a reason. Run, force with a reason and resume use the current date id and attempt. Polling refreshes the shared business date. No posting logic in the client.
- Verified: npm check, types and production build, composer lint, dirty Pint, PHPStan (0 errors), composer audit (no advisories), NightAudit Pest (87 passed, 675 assertions). Browser walkthrough pending integration.
