# Sprint 3 end-to-end check

Run on the build before the `sprint-3` tag (task from the Definition of Done: run the whole flow, not only the unit tests).

## Automated tests

121 passed, 0 failed

## Pages and actions tried over HTTP

The built-in PHP server was started on the fresh database and each step was requested with a real session (login, CSRF token, redirects followed). A step passes when the page answers 200 and shows no PHP warning or error.

| Who | Step | Result |
|---|---|---|
| Customer | Log in, open My Bookings and one booking | pass |
| Customer | Amend: open the form, see the new price, confirm (US-37) | pass |
| Customer | Open My Balance (US-65) | pass |
| Call Centre | Log in, open the caller search and a customer profile | pass |
| Control Centre | Log in, open the incident list, one incident and replace the driver (US-34, US-66) | pass |
| Admin | Log in, open the staff list and the new account form (US-58, US-59) | pass |

## Not checked here

The pages were not looked at in a browser at phone width, and the payment, SMS and GPS parts are the simulated connectors described in `docs/connectors.md`. US-67 (Cancel Booking for Company) and US-40 are not built in this release.
