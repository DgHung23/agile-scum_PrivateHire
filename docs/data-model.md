# Data model (ERD)

Designed from the business rules A1 to N5 (task T1.2). The tables are created by `database/schema/001_schema.sql`; money is stored as `DECIMAL(8,2)` pounds and handled in whole pence in PHP (rule E1).

```mermaid
erDiagram
    vehicle_types ||--o{ vehicles : "type_code"
    vehicles ||--o{ drivers : "fixed_vehicle_id"
    drivers ||--o{ staff_accounts : "driver_id"
    staff_accounts ||--o{ customers : "created_by_staff_id"
    customers ||--o{ payment_cards : "customer_id"
    places ||--o{ routes : "from_place_id"
    places ||--o{ routes : "to_place_id"
    customers ||--o{ bookings : "customer_id"
    staff_accounts ||--o{ bookings : "created_by_staff_id"
    vehicle_types ||--o{ bookings : "type_code"
    vehicles ||--o{ bookings : "vehicle_id"
    drivers ||--o{ bookings : "driver_id"
    tariffs ||--o{ bookings : "tariff_id"
    bookings ||--o{ booking_legs : "booking_id"
    bookings ||--o{ booking_fees : "booking_id"
    bookings ||--o{ payments : "booking_id"
    customers ||--o{ payment_links : "customer_id"
    customers ||--o{ outstanding_balances : "customer_id"
    bookings ||--o{ outstanding_balances : "booking_id"
    bookings ||--o{ booking_changes : "booking_id"
    staff_accounts ||--o{ booking_changes : "changed_by_staff_id"
    bookings ||--o{ incidents : "booking_id"
    booking_legs ||--o{ incidents : "leg_id"
    drivers ||--o{ incidents : "driver_id"
    vehicles ||--o{ incidents : "vehicle_id"
    staff_accounts ||--o{ incidents : "handled_by_staff_id"
```

## Tables

- **vehicle_types**: `type_code`, `name`, `seats`
- **vehicles**: `vehicle_id`, `registration_no`, `make`, `model`, `colour`, `type_code`, `is_reserve`, `status`
- **drivers**: `driver_id`, `full_name`, `licence_no`, `phone`, `status`, `fixed_shift`, `fixed_vehicle_id`, `weekly_day_off`, `has_opt_out`, `created_at`
- **staff_accounts**: `staff_id`, `full_name`, `email`, `password_hash`, `role`, `is_locked`, `failed_login_count`, `locked_until`, `driver_id`, `created_by`, `last_login_at`, `created_at`
- **customers**: `customer_id`, `full_name`, `email`, `mobile`, `address_line`, `postcode`, `password_hash`, `marketing_opt_in`, `created_channel`, `created_by_staff_id`, `failed_login_count`, `locked_until`, `is_deleted`, `anonymized_at`, `created_at`
- **payment_cards**: `card_id`, `customer_id`, `provider_token`, `brand`, `last4`, `expiry_month`, `expiry_year`, `is_default`
- **tariffs**: `tariff_id`, `first_tier_miles`, `first_tier_rate`, `second_tier_rate`, `airport_fee`, `meet_greet_fee`, `day_rate`, `half_day_rate`, `day_included_miles`, `half_day_included_miles`, `excess_mile_rate`, `overnight_driver_fee`, `overtime_hour_rate`, `saloon_factor`, `mpv_factor`, `minibus_factor`, `online_discount_pct`, `minimum_fare`, `waiting_fee_15m`, `cancel_fee`, `loyalty_reward`, `effective_from`, `updated_by_staff_id`
- **places**: `place_id`, `name`, `area`, `place_type`, `airport_type`, `lat`, `lng`
- **routes**: `from_place_id`, `to_place_id`, `miles`
- **bookings**: `booking_id`, `booking_ref`, `customer_id`, `created_by_staff_id`, `channel`, `booking_type`, `service_type`, `type_code`, `pickup_place_id`, `dropoff_place_id`, `pickup_address`, `dropoff_address`, `pickup_at`, `duration_minutes`, `passengers`, `flight_number`, `flight_type`, `actual_landing_at`, `meet_and_greet`, `hire_days`, `daily_hire_type`, `planned_itinerary`, `distance_miles`, `planned_miles`, `actual_miles`, `overtime_hours`, `nights_count`, `notify_channel`, `payment_option`, `payment_method`, `payment_token`, `status`, `vehicle_id`, `driver_id`, `tariff_id`, `base_fare`, `surcharges`, `online_discount`, `promo_discount`, `total_amount`, `driver_assigned_at`, `en_route_at`, `estimated_arrival_at`, `arrived_at`, `extra_wait_extended`, `boarded_at`, `completed_at`, `no_show_at`, `cancelled_at`, `cancelled_by`, `cancelled_by_staff_id`, `cancel_reason`, `is_late_cancel`, `created_at`
- **booking_legs**: `leg_id`, `booking_id`, `day_number`, `leg_date`, `driver_id`, `vehicle_id`, `status`, `actual_miles`, `overtime_hours`, `en_route_at`, `arrived_at`, `boarded_at`, `completed_at`, `cancelled_at`
- **booking_fees**: `fee_id`, `booking_id`, `leg_id`, `fee_type`, `amount`, `quantity`, `created_at`
- **payments**: `payment_id`, `booking_id`, `card_id`, `method`, `direction`, `purpose`, `amount`, `status`, `provider_ref`, `collected_by_driver_id`, `created_at`
- **payment_links**: `link_id`, `token`, `customer_id`, `booking_id`, `debt_id`, `purpose`, `quote_snapshot`, `amount`, `expires_at`, `status`, `sent_by_staff_id`, `created_at`, `paid_at`
- **outstanding_balances**: `debt_id`, `customer_id`, `booking_id`, `reason`, `amount`, `status`, `created_at`, `paid_at`, `payment_id`
- **notifications**: `notification_id`, `customer_id`, `booking_id`, `channel`, `type`, `recipient`, `subject`, `body`, `status`, `sent_at`
- **otp_codes**: `otp_id`, `mobile`, `code_hash`, `purpose`, `attempts`, `expires_at`, `verified_at`, `created_at`
- **auth_tokens**: `token_id`, `customer_id`, `staff_id`, `token_hash`, `purpose`, `new_email`, `expires_at`, `used_at`, `created_at`
- **audit_logs**: `log_id`, `actor_staff_id`, `action`, `entity_type`, `entity_id`, `reason`, `details`, `created_at`
- **booking_changes**: `change_id`, `booking_id`, `changed_by_staff_id`, `change_type`, `reason`, `old_values`, `new_values`, `price_difference`, `created_at`
- **incidents**: `incident_id`, `booking_id`, `leg_id`, `driver_id`, `vehicle_id`, `incident_group`, `reason`, `booking_status_at_report`, `reported_at`, `video_ref`, `evidence_due_at`, `evidence_attached_at`, `handled_by_staff_id`, `resolution`, `resolved_at`
- **app_settings**: `setting_key`, `setting_value`
