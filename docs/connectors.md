# Connectors to outside systems (Task T1.5, DoD C6)

Each outside system has one small class in `app/Adapters/`. The prototype uses simulated versions, so no real money or messages are used. A real service can replace the inside of a class without changing the code that calls it.

| Outside system | Class | Contract | Used by |
|---|---|---|---|
| Email | `Messenger::email($to, $subject, $body, $meta)` | Returns `true` when the message is recorded. A failed message is recorded and never breaks a booking (NFR-15) | Confirmation, G-messages |
| SMS | `Messenger::sms($to, $body, $meta)` | Same as Email. Messages are shown in Dev tools > Simulated inbox | One-time passwords, payment links, driver details |
| Bank / VISA Check | `CardGateway` | `tokenise`, `authorise`, `capture`, `void`, `charge`, `refund`. The card number never leaves the class: callers keep a token, brand, last four digits and expiry (N3) | Pay by card, later charges, refunds |
| PayPal | `PayPalGateway::charge($account, $pence)` | Returns `['ok' => bool, 'ref' => string, 'message' => string]` | Paying an outstanding balance |
| GPS Despatch | `GpsService::position($booking, $now)` | Returns the cab position for a trip on the road, or `null` | Live trips |

Route distance (`RouteService`) and flight landing times (`FlightService`) follow the same idea: the prototype uses stored routes and a simulated flight status.
