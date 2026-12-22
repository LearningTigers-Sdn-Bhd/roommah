# Front desk: guest pages

## Built

- Guest list: status tabs with counts, search, source / stay count / contact / tag filters, column picker, sorting by stays, spend and last visit, row menu, bulk VIP, blacklist and archive.
- Add guest dialog with duplicate warning. Find by ID number.
- Profile: edit form, VIP, blacklist, archive, possible duplicates and merge, notes, stays with figures, ID documents with scans.
- MyKad reader in add guest, the edit form and the document dialog, plus a staff-only installer link.

- Guest list: live search, nationality flags, floating selection bar. Guests the server skips in a bulk action stay selected.
- Profile redesigned: side card (portrait, contact, tags, stay figures, actions), section tabs, card-based edit and view-only forms, notes, stays total row, ID document cards with scan previews.

## Ported from estatell

| estatell file                                         | Roommah file                          | Change                                                     |
| ----------------------------------------------------- | ------------------------------------- | ---------------------------------------------------------- |
| `pages/guests/*`, `components/pms/guests/*`           | `pages/guests/*`, `features/guests/*` | Sheets became dialogs. One confirm dialog for all actions. |
| `hooks/use-mykad-reader.ts`, `mykad-scanner.tsx`      | `features/guests/mykad.tsx`           | One scanner on screen at a time, so no claim priority.     |
| `MykadReaderDownloadController`, `MykadReaderRelease` | `MykadReaderDownloadController`       | Staff only, not public.                                    |

## Left out

- Guest TIN. Roommah issues e-invoices to companies and the general public only (D-036).
- The shared column layout editor. The column picker is saved per browser.
- Links to estatell's user docs from the reader chip.

## Fixed while porting

| ID or new | Problem                                                                                                                                            | Fix                                                                                                    | Test                                                                   |
| --------- | -------------------------------------------------------------------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------ | ---------------------------------------------------------------------- |
| new       | A support session could search guests by ID number and save ID details with the guest form, although D-053 blocks ID documents. Already on `main`. | Route added to the support block list; the guest request and profile page refuse ID fields in support. | `SupportAccessTest`: support cannot search or write guest ID documents |
| new       | Country flags showed as two letters on Windows.                                                                                                    | SVG flags from `country-flag-icons`.                                                                   | Browser                                                                |

## Behavior changes

- Stay history is on its own tab and is no longer paginated.
- The "Added" column is hidden until chosen.
- The profile's side card holds contact, tags, stay figures and the guest actions.
- A support session now sees no guest ID documents: the ID tab, ID photo, ID search and ID fields are off, and ID writes answer 403 (D-053).
- Table action columns across the app show an "Actions" header.
- ID numbers stay masked until staff press Show. estatell shows them on open.
- Scan previews load with the ID documents tab, so each view is logged by the scan route.

## Frontend contract

| Method and URL                                | Route name                     | Page component | Permission                         |
| --------------------------------------------- | ------------------------------ | -------------- | ---------------------------------- |
| GET `p/{code}/guests/{guest}/stays`           | `guests.stays.index`           | `guests/show`  | `guests.view`, `reservations.view` |
| POST `p/{code}/guests/bulk/{action}`          | `guests.bulk.*`                | none           | per action                         |
| GET `p/{code}/guests/mykad-reader/{platform}` | `guests.mykad-reader.download` | none           | `guests.view`                      |

## Results

- `vendor/bin/pint --dirty`: passed.
- `vendor/bin/phpstan analyse`: 0 errors.
- `php artisan test --parallel tests/Feature/Guests`: 75 passed.
- `php artisan test --parallel tests/Feature/SupportAccess`: 6 passed.
- `php artisan test --parallel tests/Arch`: 9 passed.
- `composer audit`: one medium advisory, `league/commonmark` below 2.11.1 (GHSA-3jp3-hwvj-8g9p), reported 2026-12-22. This branch does not change `composer.lock`; not fixed here.
- `npm run check`, `npm run types:check`, `npm run build`, `composer lint:check`: passed.

## Open

- Browser checked at desktop and mobile width, dark on mobile: list, selection bar, bulk VIP, add guest with discard, ID search dialog, profile tabs. Not checked: saving or removing an ID document by hand, adding a note, merge, bulk archive, the view-only Details tab, a support session.
- MyKad reader not tried with a real card. The reader program may accept only estatell's web address ("MyKad Reader refused this page"); if so, add Roommah's address in the reader project.
- Each server needs `GUEST_INDEX_KEY` in `.env`, or a guest with an ID document answers 500.
