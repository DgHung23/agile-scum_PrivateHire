-- PrivateHire Cars database schema (MySQL / MariaDB on XAMPP).
-- Built from the ERD (erd-00 to erd-05). Table and column names follow the ERD.
-- Money columns are DECIMAL(8,2) in pounds; the code calculates in whole pence (NFR-06).
-- Tables for stories outside the MVP (reviews, promo codes, chat) are added with those stories.

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------- fleet and staff (erd-03)
CREATE TABLE vehicle_types (
    type_code   VARCHAR(10) PRIMARY KEY,
    name        VARCHAR(30) NOT NULL,
    seats       TINYINT NOT NULL
) ENGINE=InnoDB;

CREATE TABLE vehicles (
    vehicle_id      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    registration_no VARCHAR(10) NOT NULL UNIQUE,
    make            VARCHAR(30) NOT NULL,
    model           VARCHAR(30) NOT NULL,
    colour          VARCHAR(20) NOT NULL,
    type_code       VARCHAR(10) NOT NULL,
    is_reserve      BOOLEAN NOT NULL DEFAULT FALSE,
    status          ENUM('active','maintenance') NOT NULL DEFAULT 'active',
    CONSTRAINT fk_vehicle_type FOREIGN KEY (type_code) REFERENCES vehicle_types(type_code)
) ENGINE=InnoDB;

-- H11: one fixed shift and one fixed cab per driver; UNIQUE(cab, shift) keeps a cab to at most
-- three drivers on three different shifts.
CREATE TABLE drivers (
    driver_id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name        VARCHAR(100) NOT NULL,
    licence_no       VARCHAR(20) NOT NULL UNIQUE,
    phone            VARCHAR(20) NOT NULL,
    status           ENUM('working','stopped') NOT NULL DEFAULT 'working',
    fixed_shift      ENUM('morning','afternoon','night') NOT NULL,
    fixed_vehicle_id INT UNSIGNED NULL,
    weekly_day_off   TINYINT NOT NULL COMMENT '1 = Monday ... 7 = Sunday',
    has_opt_out      BOOLEAN NOT NULL DEFAULT FALSE,
    created_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_cab_shift (fixed_vehicle_id, fixed_shift),
    CONSTRAINT fk_driver_vehicle FOREIGN KEY (fixed_vehicle_id) REFERENCES vehicles(vehicle_id)
) ENGINE=InnoDB;

CREATE TABLE staff_accounts (
    staff_id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name          VARCHAR(100) NOT NULL,
    email              VARCHAR(150) NOT NULL UNIQUE,
    password_hash      VARCHAR(255) NOT NULL,
    role               ENUM('callcentre','control','driver','manager','admin') NOT NULL,
    is_locked          BOOLEAN NOT NULL DEFAULT FALSE,
    failed_login_count TINYINT NOT NULL DEFAULT 0,
    locked_until       DATETIME NULL,
    driver_id          INT UNSIGNED NULL UNIQUE,
    created_by         INT UNSIGNED NULL,
    last_login_at      DATETIME NULL,
    created_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_staff_driver FOREIGN KEY (driver_id) REFERENCES drivers(driver_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- customers (erd-02)
-- A profile created by Call Centre Staff has no password until it is activated (B3, B5).
CREATE TABLE customers (
    customer_id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name           VARCHAR(100) NOT NULL,
    email               VARCHAR(150) NULL UNIQUE,
    mobile              VARCHAR(20) NULL UNIQUE,
    address_line        VARCHAR(255) NULL,
    postcode            VARCHAR(10) NULL,
    password_hash       VARCHAR(255) NULL,
    marketing_opt_in    BOOLEAN NOT NULL DEFAULT FALSE,
    created_channel     ENUM('online','phone','walk_in') NOT NULL DEFAULT 'online',
    created_by_staff_id INT UNSIGNED NULL,
    failed_login_count  TINYINT NOT NULL DEFAULT 0,
    locked_until        DATETIME NULL,
    is_deleted          BOOLEAN NOT NULL DEFAULT FALSE,
    anonymized_at       DATETIME NULL,
    created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_customer_staff FOREIGN KEY (created_by_staff_id) REFERENCES staff_accounts(staff_id)
) ENGINE=InnoDB;

CREATE TABLE payment_cards (
    card_id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id    INT UNSIGNED NOT NULL,
    provider_token VARCHAR(100) NOT NULL,
    brand          ENUM('visa','mastercard','amex','other') NOT NULL,
    last4          CHAR(4) NOT NULL,
    expiry_month   TINYINT NOT NULL,
    expiry_year    SMALLINT NOT NULL,
    is_default     BOOLEAN NOT NULL DEFAULT FALSE,
    CONSTRAINT fk_card_customer FOREIGN KEY (customer_id) REFERENCES customers(customer_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- tariff (E1-E9, versioned)
CREATE TABLE tariffs (
    tariff_id               INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    first_tier_miles        TINYINT NOT NULL,
    first_tier_rate         DECIMAL(5,2) NOT NULL,
    second_tier_rate        DECIMAL(5,2) NOT NULL,
    airport_fee             DECIMAL(5,2) NOT NULL,
    meet_greet_fee          DECIMAL(5,2) NOT NULL,
    day_rate                DECIMAL(6,2) NOT NULL,
    half_day_rate           DECIMAL(6,2) NOT NULL,
    day_included_miles      SMALLINT NOT NULL,
    half_day_included_miles SMALLINT NOT NULL,
    excess_mile_rate        DECIMAL(5,2) NOT NULL,
    overnight_driver_fee    DECIMAL(6,2) NOT NULL,
    overtime_hour_rate      DECIMAL(5,2) NOT NULL,
    saloon_factor           DECIMAL(3,2) NOT NULL,
    mpv_factor              DECIMAL(3,2) NOT NULL,
    minibus_factor          DECIMAL(3,2) NOT NULL,
    online_discount_pct     DECIMAL(4,2) NOT NULL,
    minimum_fare            DECIMAL(5,2) NOT NULL,
    waiting_fee_15m         DECIMAL(5,2) NOT NULL,
    cancel_fee              DECIMAL(5,2) NOT NULL,
    loyalty_reward          DECIMAL(5,2) NOT NULL,
    effective_from          DATETIME NOT NULL,
    updated_by_staff_id     INT UNSIGNED NULL
) ENGINE=InnoDB;

-- Simulated route data (E8): the customer picks places; the system works out the miles.
CREATE TABLE places (
    place_id     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name         VARCHAR(100) NOT NULL,
    area         VARCHAR(60) NOT NULL,
    place_type   ENUM('general','airport','hotel','station') NOT NULL DEFAULT 'general',
    airport_type ENUM('international','domestic') NULL,
    lat          DECIMAL(9,6) NOT NULL,
    lng          DECIMAL(9,6) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE routes (
    from_place_id INT UNSIGNED NOT NULL,
    to_place_id   INT UNSIGNED NOT NULL,
    miles         DECIMAL(6,2) NOT NULL,
    PRIMARY KEY (from_place_id, to_place_id),
    CONSTRAINT fk_route_from FOREIGN KEY (from_place_id) REFERENCES places(place_id),
    CONSTRAINT fk_route_to FOREIGN KEY (to_place_id) REFERENCES places(place_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- bookings (erd-01)
CREATE TABLE bookings (
    booking_id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_ref           VARCHAR(12) NOT NULL UNIQUE,
    customer_id           INT UNSIGNED NOT NULL,
    created_by_staff_id   INT UNSIGNED NULL,
    channel               ENUM('online','phone','walk_in') NOT NULL,
    booking_type          ENUM('asap','advance') NOT NULL,
    service_type          ENUM('local','long_distance','airport','hotel','daily_hire') NOT NULL,
    type_code             VARCHAR(10) NOT NULL,
    pickup_place_id       INT UNSIGNED NULL,
    dropoff_place_id      INT UNSIGNED NULL,
    pickup_address        VARCHAR(255) NOT NULL,
    dropoff_address       VARCHAR(255) NULL,
    via_place_id          INT UNSIGNED NULL,
    via_address           VARCHAR(255) NULL,
    pickup_at             DATETIME NOT NULL,
    duration_minutes      SMALLINT NOT NULL,
    passengers            TINYINT NOT NULL,
    flight_number         VARCHAR(10) NULL,
    flight_type           ENUM('international','domestic') NULL,
    actual_landing_at     DATETIME NULL,
    meet_and_greet        BOOLEAN NOT NULL DEFAULT FALSE,
    hire_days             DECIMAL(3,1) NULL,
    daily_hire_type       ENUM('london','away') NULL,
    planned_itinerary     TEXT NULL,
    distance_miles        DECIMAL(6,2) NULL,
    planned_miles         DECIMAL(6,2) NULL,
    actual_miles          DECIMAL(6,2) NULL,
    overtime_hours        TINYINT NULL,
    nights_count          TINYINT NOT NULL DEFAULT 0,
    notify_channel        ENUM('email','sms') NOT NULL,
    payment_option        ENUM('prepay','pay_driver') NOT NULL,
    payment_method        ENUM('card','paypal','cash','card_in_car') NULL,
    payment_token         VARCHAR(120) NULL,
    status                ENUM('confirmed','driver_assigned','en_route','arrived','on_board','completed','cancelled','no_show') NOT NULL DEFAULT 'confirmed',
    vehicle_id            INT UNSIGNED NULL,
    driver_id             INT UNSIGNED NULL,
    tariff_id             INT UNSIGNED NOT NULL,
    base_fare             DECIMAL(8,2) NOT NULL,
    surcharges            DECIMAL(8,2) NOT NULL,
    online_discount       DECIMAL(8,2) NOT NULL,
    promo_discount        DECIMAL(8,2) NOT NULL DEFAULT 0,
    total_amount          DECIMAL(8,2) NOT NULL,
    driver_assigned_at    DATETIME NULL,
    en_route_at           DATETIME NULL,
    estimated_arrival_at  DATETIME NULL,
    arrived_at            DATETIME NULL,
    extra_wait_extended   BOOLEAN NOT NULL DEFAULT FALSE,
    boarded_at            DATETIME NULL,
    completed_at          DATETIME NULL,
    no_show_at            DATETIME NULL,
    cancelled_at          DATETIME NULL,
    cancelled_by          ENUM('customer','staff','company') NULL,
    cancelled_by_staff_id INT UNSIGNED NULL,
    cancel_reason         VARCHAR(255) NULL,
    is_late_cancel        BOOLEAN NOT NULL DEFAULT FALSE,
    created_at            DATETIME NOT NULL,
    KEY idx_booking_slot (type_code, status, pickup_at),
    KEY idx_booking_driver (driver_id, status),
    CONSTRAINT fk_booking_customer FOREIGN KEY (customer_id) REFERENCES customers(customer_id),
    CONSTRAINT fk_booking_staff FOREIGN KEY (created_by_staff_id) REFERENCES staff_accounts(staff_id),
    CONSTRAINT fk_booking_type FOREIGN KEY (type_code) REFERENCES vehicle_types(type_code),
    CONSTRAINT fk_booking_vehicle FOREIGN KEY (vehicle_id) REFERENCES vehicles(vehicle_id),
    CONSTRAINT fk_booking_driver FOREIGN KEY (driver_id) REFERENCES drivers(driver_id),
    CONSTRAINT fk_booking_tariff FOREIGN KEY (tariff_id) REFERENCES tariffs(tariff_id)
) ENGINE=InnoDB;

-- Daily hire: each hire day is its own leg (C8, H4, I13).
CREATE TABLE booking_legs (
    leg_id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id     INT UNSIGNED NOT NULL,
    day_number     TINYINT NOT NULL,
    leg_date       DATE NOT NULL,
    driver_id      INT UNSIGNED NULL,
    vehicle_id     INT UNSIGNED NULL,
    status         ENUM('scheduled','en_route','on_board','completed','cancelled','no_show') NOT NULL DEFAULT 'scheduled',
    actual_miles   DECIMAL(6,2) NULL,
    overtime_hours TINYINT NOT NULL DEFAULT 0,
    en_route_at    DATETIME NULL,
    arrived_at     DATETIME NULL,
    boarded_at     DATETIME NULL,
    completed_at   DATETIME NULL,
    cancelled_at   DATETIME NULL,
    UNIQUE KEY uq_leg_day (booking_id, day_number),
    CONSTRAINT fk_leg_booking FOREIGN KEY (booking_id) REFERENCES bookings(booking_id)
) ENGINE=InnoDB;

-- Later charges and fees: waiting fee, overtime, extra miles, cancellation fee (E6, F7).
CREATE TABLE booking_fees (
    fee_id     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id INT UNSIGNED NOT NULL,
    leg_id     INT UNSIGNED NULL,
    fee_type   ENUM('waiting','overtime','extra_miles','cancel') NOT NULL,
    amount     DECIMAL(6,2) NOT NULL,
    quantity   SMALLINT NULL,
    created_at DATETIME NOT NULL,
    CONSTRAINT fk_fee_booking FOREIGN KEY (booking_id) REFERENCES bookings(booking_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- payments (erd-02)
CREATE TABLE payments (
    payment_id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id             INT UNSIGNED NOT NULL,
    card_id                INT UNSIGNED NULL,
    method                 ENUM('card','paypal','cash','card_in_car') NOT NULL,
    direction              ENUM('in','refund') NOT NULL DEFAULT 'in',
    purpose                ENUM('fare','later_charge','refund','balance') NOT NULL,
    amount                 DECIMAL(8,2) NOT NULL,
    status                 ENUM('succeeded','failed') NOT NULL,
    provider_ref           VARCHAR(100) NULL,
    collected_by_driver_id INT UNSIGNED NULL,
    created_at             DATETIME NOT NULL,
    CONSTRAINT fk_payment_booking FOREIGN KEY (booking_id) REFERENCES bookings(booking_id)
) ENGINE=InnoDB;

-- SMS payment links for phone and walk-in customers (F3). The booking is created only when paid.
CREATE TABLE payment_links (
    link_id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    token            VARCHAR(64) NOT NULL UNIQUE,
    customer_id      INT UNSIGNED NOT NULL,
    booking_id       INT UNSIGNED NULL,
    debt_id          INT UNSIGNED NULL,
    purpose          ENUM('booking','balance') NOT NULL,
    quote_snapshot   JSON NULL,
    amount           DECIMAL(8,2) NOT NULL,
    expires_at       DATETIME NOT NULL,
    status           ENUM('sent','paid','expired','cancelled') NOT NULL DEFAULT 'sent',
    sent_by_staff_id INT UNSIGNED NOT NULL,
    created_at       DATETIME NOT NULL,
    paid_at          DATETIME NULL,
    CONSTRAINT fk_link_customer FOREIGN KEY (customer_id) REFERENCES customers(customer_id)
) ENGINE=InnoDB;

-- F9. In the MVP a fee owed is only recorded here; collecting it waits for US-65.
CREATE TABLE outstanding_balances (
    debt_id     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id INT UNSIGNED NOT NULL,
    booking_id  INT UNSIGNED NOT NULL,
    reason      ENUM('cancel_fee','no_show','failed_charge','disruptive') NOT NULL,
    amount      DECIMAL(8,2) NOT NULL,
    status      ENUM('open','paid','waived') NOT NULL DEFAULT 'open',
    created_at  DATETIME NOT NULL,
    paid_at     DATETIME NULL,
    payment_id  INT UNSIGNED NULL UNIQUE,
    CONSTRAINT fk_debt_customer FOREIGN KEY (customer_id) REFERENCES customers(customer_id),
    CONSTRAINT fk_debt_booking FOREIGN KEY (booking_id) REFERENCES bookings(booking_id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------- messages and security (erd-04)
CREATE TABLE notifications (
    notification_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id     INT UNSIGNED NULL,
    booking_id      INT UNSIGNED NULL,
    channel         ENUM('email','sms') NOT NULL,
    type            VARCHAR(40) NOT NULL,
    recipient       VARCHAR(150) NOT NULL,
    subject         VARCHAR(150) NULL,
    body            TEXT NOT NULL,
    status          ENUM('sent','failed') NOT NULL DEFAULT 'sent',
    sent_at         DATETIME NULL,
    KEY idx_notif_recipient (recipient)
) ENGINE=InnoDB;

-- N2: 6 digits, 5 minutes, 3 attempts, at most 3 sends per hour.
CREATE TABLE otp_codes (
    otp_id      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    mobile      VARCHAR(20) NOT NULL,
    code_hash   VARCHAR(255) NOT NULL,
    purpose     ENUM('register','caller_verify','new_profile','password_reset','activation') NOT NULL,
    attempts    TINYINT NOT NULL DEFAULT 0,
    expires_at  DATETIME NOT NULL,
    verified_at DATETIME NULL,
    created_at  DATETIME NOT NULL,
    KEY idx_otp_mobile (mobile, purpose)
) ENGINE=InnoDB;

-- Password-reset and email-change links (A7, A9, N1).
CREATE TABLE auth_tokens (
    token_id    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id INT UNSIGNED NULL,
    staff_id    INT UNSIGNED NULL,
    token_hash  VARCHAR(255) NOT NULL UNIQUE,
    purpose     ENUM('password_reset','email_change') NOT NULL,
    new_email   VARCHAR(150) NULL,
    expires_at  DATETIME NOT NULL,
    used_at     DATETIME NULL,
    created_at  DATETIME NOT NULL
) ENGINE=InnoDB;

-- M5: every staff, driver and Admin action (who, what, when, reason).
CREATE TABLE audit_logs (
    log_id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    actor_staff_id INT UNSIGNED NULL,
    action         VARCHAR(50) NOT NULL,
    entity_type    VARCHAR(30) NOT NULL,
    entity_id      INT UNSIGNED NULL,
    reason         VARCHAR(255) NULL,
    details        JSON NULL,
    created_at     DATETIME NOT NULL
) ENGINE=InnoDB;

-- US-37, US-38: every amendment keeps the old and new values and the price difference (I7, F8, I10).
CREATE TABLE booking_changes (
    change_id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id          INT UNSIGNED NOT NULL,
    changed_by_staff_id INT UNSIGNED NULL,
    change_type         ENUM('customer_amend','staff_amend','flight_delay') NOT NULL,
    reason              VARCHAR(255) NULL,
    old_values          JSON NOT NULL,
    new_values          JSON NOT NULL,
    price_difference    DECIMAL(8,2) NOT NULL DEFAULT 0,
    created_at          DATETIME NOT NULL,
    CONSTRAINT fk_change_booking FOREIGN KEY (booking_id) REFERENCES bookings(booking_id),
    CONSTRAINT fk_change_staff FOREIGN KEY (changed_by_staff_id) REFERENCES staff_accounts(staff_id)
) ENGINE=InnoDB;

-- US-34, US-66: a driver reports an incident in one of three groups; Control Centre handles it (H10, M6).
CREATE TABLE incidents (
    incident_id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    booking_id               INT UNSIGNED NOT NULL,
    leg_id                   INT UNSIGNED NULL,
    driver_id                INT UNSIGNED NOT NULL,
    vehicle_id               INT UNSIGNED NULL,
    incident_group           ENUM('driver','vehicle','customer') NOT NULL,
    reason                   VARCHAR(100) NOT NULL,
    booking_status_at_report ENUM('confirmed','driver_assigned','en_route','arrived','on_board','completed','cancelled','no_show') NOT NULL,
    reported_at              DATETIME NOT NULL,
    video_ref                VARCHAR(255) NULL,
    evidence_due_at          DATETIME NULL,
    evidence_attached_at     DATETIME NULL,
    handled_by_staff_id      INT UNSIGNED NULL,
    resolution               ENUM('replaced','customer_closed','refunded_no_evidence') NULL,
    resolved_at              DATETIME NULL,
    KEY idx_incident_driver (driver_id),
    CONSTRAINT fk_incident_booking FOREIGN KEY (booking_id) REFERENCES bookings(booking_id),
    CONSTRAINT fk_incident_leg FOREIGN KEY (leg_id) REFERENCES booking_legs(leg_id),
    CONSTRAINT fk_incident_driver FOREIGN KEY (driver_id) REFERENCES drivers(driver_id),
    CONSTRAINT fk_incident_vehicle FOREIGN KEY (vehicle_id) REFERENCES vehicles(vehicle_id),
    CONSTRAINT fk_incident_staff FOREIGN KEY (handled_by_staff_id) REFERENCES staff_accounts(staff_id)
) ENGINE=InnoDB;

-- Prototype settings (simulated clock offset and similar). Not part of the ERD.
CREATE TABLE app_settings (
    setting_key   VARCHAR(50) PRIMARY KEY,
    setting_value VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

SET FOREIGN_KEY_CHECKS = 1;
