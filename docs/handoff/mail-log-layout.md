# Mail log layout

## Built

Recipient links lead each row. The type sits below the subject. Triggered by shows the property and recorded actor.

The detail page puts the subject and status in one card with eight aligned rows. Empty provider IDs and errors have explicit labels. The log does not store message bodies. Chrome confirmed the back link, description and row contents.

## Ported from estatell

Nothing. The new type filter narrows both results and status counts.

## Behavior changes

The index and details use blue for sent, emerald for delivered, orange for bounced, purple for complained, red for failed and slate for suppressed. Chrome confirmed the blue Sent badge. The heading explains delivery confirmation. Long desktop subjects show up to two lines.

## Frontend contract

GET /admin/mail-log still uses AdminMailEventData and the existing permissions. The notificationTypes list supplies the type filter. The unspecified option selects null types.

## Results

Pint, PHPStan, Composer audit, npm check, type checking and production build passed.
Notification tests passed with 42 tests and 498 assertions.
Chrome showed five columns. Partner invitation narrowed 29 messages to one and reset restored 29. Mobile and dark mode remain unverified.
