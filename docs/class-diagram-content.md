# Class diagram content (Task T1.3)

Content for the diagram `docs/diagrams/cls-01-domain-model.drawio`, drawn by Hung.

## Models (data access, one per main table)

`Customer`, `Booking`, `Tariff`, and simple array access for vehicles, drivers and staff accounts.

## Services (business rules)

| Service | Responsibility | Rules |
|---|---|---|
| `FareCalculator` | Price for the six services, online discount, minimum fare | E1 to E9 |
| `AvailabilityService`, `ShiftCalendar` | Free driver and cab pairs for the whole trip | D1 to D3 |
| `QuoteService` | Quote without log-in | C2, C4, C5, C7 |
| `BookingService` | Create Confirmed bookings with a second availability check | A4, D3 |
| `PaymentPolicy`, `CardPayment`, `PaymentLinkService` | Payment options and payments | F1 to F9, I9 |
| `DispatchQueue`, `AssignmentService`, `ReassignAlerts` | Dispatch and reassignment | H2, H3, H11 |
| `TripStatusService`, `DriverCollection`, `NoShowService` | The driver's trip | H4 to H8 |
| `CancellationService` | Cancellation bands, fees, refunds | I1 to I3, I12, I13 |
| `Notifier` | Messages G1 to G5 | G group |

## Core

`Database`, `Router`, `Auth`, `Session`, `Csrf`, `Validator`, `Clock`, `Audit`, `Events`, `Money`.

## Connectors

`Messenger`, `CardGateway`, `PayPalGateway`, `GpsService`, `RouteService`.
