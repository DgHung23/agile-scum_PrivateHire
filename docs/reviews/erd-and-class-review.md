# Review of the ERD and the class diagram (Task T1.4, DoD C1)

Checked against the business rules A1 to N5: each rule group must have a place to be stored or enforced.

| Rule group | Where it lives | Result |
|---|---|---|
| A Accounts | `customers`, `otp_codes`, `auth_tokens`, `payment_cards` (token only, never a card number) | Covered |
| B Call Centre identification | `customers` (created channel, staff), `audit_logs` | Covered |
| C Booking | `bookings`, `places`, `routes` | Covered |
| D Availability | `drivers` (fixed shift, day off), `vehicles`, `vehicle_types`, `bookings` | Covered |
| E Pricing | `tariffs` (versioned), `bookings` (fare parts kept on the booking), `booking_fees` | Covered |
| F Payment | `payments`, `payment_links`, `outstanding_balances` | Covered |
| G Messages | `notifications` | Covered |
| H Dispatch and trip | `bookings` (status and times), `booking_legs`, `incidents` | Covered |
| I Cancel and amend | `bookings` (cancel fields), `booking_fees`, `booking_changes` | Covered |
| L Profile | `customers`, `incidents` | Covered |
| M Staff and audit | `staff_accounts` (role, lock, driver link), `audit_logs` | Covered |
| N Security | hashed passwords, lock counters on `customers` and `staff_accounts`, `otp_codes` | Covered |

Note for the class diagram: money is worked out only in services, never in models or views (DoD S3 and S6).
