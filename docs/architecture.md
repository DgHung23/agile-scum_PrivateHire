# Architecture (Task T1.1, DoD C2)

PrivateHire Cars has two web apps that share **one PHP back end and one MySQL database** (NFR-09):

- **Customer app**: Visitors and Customers get quotes, register, log in, book, pay, and manage bookings.
- **Staff app**: Call Centre Staff, Control Centre, Drivers, Manager and Admin. After log-in each role sees only its own menu, and the server checks the role again on every page and action (N5, NFR-01).

Because both apps call the same services, a price or a rule can never differ between the web and the phone (NFR-09).

## Layers (MVC)

| Folder | Role |
|---|---|
| `public/` | Front controller `index.php`, `.htaccess`, CSS and JavaScript |
| `app/Core/` | Router, base controller, view, database, session, CSRF, validator, clock, audit |
| `app/Controllers/` | Read the request, call a service, choose a view. No business rules |
| `app/Services/` and `app/Models/` | All business rules and data access (DoD S3). Money is whole pence (S6) |
| `app/Views/` | Templates only. No prices or rules are worked out here |
| `app/Adapters/` | One class for each outside system (S8), simulated in this prototype |
| `database/` | Schema from the ERD, seed data and installation data, and a script that can be run again |
| `tests/` | Unit tests for the worked examples |

## Rules that shape the design

- Every service call that changes more than one table runs in a database transaction, and later parts of the system react through an event hub instead of calling each other (see `docs/class-diagram-content.md`).
- Staff, driver and Admin actions write an audit entry: who, what, when (M5, S7).
- Passwords are hashed, forms carry a CSRF token, SQL uses bound parameters and output is escaped (S13).
- Outside systems (Email, SMS, Bank/VISA Check, PayPal, GPS Despatch) are reached only through their connector (`docs/connectors.md`).
