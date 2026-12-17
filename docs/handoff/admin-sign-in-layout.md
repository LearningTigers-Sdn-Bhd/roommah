# Admin sign-in log

## Built

Six columns group account, result, session, device and IP, location and network, and time. The second account line shows email and role or property separated by a vertical bar. The device tile sits beside the browser, operating system badge and IP address.

## Ported from estatell

None.

## Behavior changes

Missing location and network values are labelled as unknown. Attempts without a session show No session.

## Frontend contract

The admin sign-in log uses the existing props and permissions.

## Results

Pint, PHPStan, Composer audit, npm check, types and build passed.
The initial test command rejected two paths. The filtered run passed 11 tests with 153 assertions.
Chrome confirmed time sorting, the failed attempt filter and desktop device styling. Mobile and dark mode remain unverified.
