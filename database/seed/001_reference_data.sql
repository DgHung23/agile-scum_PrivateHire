-- Reference data: cab types (C4), tariff v1 (E1-E9) and simulated London places and routes (E8).

INSERT INTO vehicle_types (type_code, name, seats) VALUES
('SALOON',  'Saloon',  4),
('MPV',     'MPV',     6),
('MINIBUS', 'Minibus', 8);

-- Tariff v1: the figures are team assumptions in business rules E1 to E6 and H7, I3.
INSERT INTO tariffs (first_tier_miles, first_tier_rate, second_tier_rate, airport_fee, meet_greet_fee,
    day_rate, half_day_rate, day_included_miles, half_day_included_miles, excess_mile_rate,
    overnight_driver_fee, overtime_hour_rate, saloon_factor, mpv_factor, minibus_factor,
    online_discount_pct, minimum_fare, waiting_fee_15m, cancel_fee, loyalty_reward, effective_from)
VALUES (10, 3.00, 2.50, 10.00, 15.00,
    250.00, 140.00, 100, 50, 1.50,
    160.00, 30.00, 1.00, 1.30, 1.50,
    15.00, 8.00, 10.00, 5.00, 5.00, '2026-01-01 00:00:00');

-- Places the customer can choose. Distances come from the routes table when a fixed route is
-- stored, otherwise from the straight-line distance x 1.3 (see RouteService).
INSERT INTO places (place_id, name, area, place_type, airport_type, lat, lng) VALUES
(1,  'Paddington Station',            'Paddington, W2',      'station', NULL,            51.516600, -0.177000),
(2,  'Westfield London',              'White City, W12',     'general', NULL,            51.507400, -0.221400),
(3,  'King''s Cross St Pancras',      'King''s Cross, N1C',  'station', NULL,            51.530800, -0.123800),
(4,  'Canary Wharf',                  'Canary Wharf, E14',   'general', NULL,            51.505400, -0.023500),
(5,  'Heathrow Airport Terminal 5',   'Heathrow, TW6',       'airport', 'international', 51.472400, -0.489300),
(6,  'Gatwick Airport North',         'Gatwick, RH6',        'airport', 'international', 51.162100, -0.177000),
(7,  'London City Airport',           'Royal Docks, E16',    'airport', 'domestic',      51.503800,  0.049800),
(8,  'The Savoy Hotel',               'Strand, WC2R',        'hotel',   NULL,            51.510100, -0.120600),
(9,  'Hilton London Metropole',       'Edgware Road, W2',    'hotel',   NULL,            51.519600, -0.171500),
(10, 'Camden Market',                 'Camden, NW1',         'general', NULL,            51.541500, -0.146300),
(11, 'University of Greenwich',       'Greenwich, SE10',     'general', NULL,            51.483300, -0.006000),
(12, 'Wembley Stadium',               'Wembley, HA9',        'general', NULL,            51.556000, -0.279600),
(13, 'Oxford Circus',                 'West End, W1',        'general', NULL,            51.515200, -0.141900),
(14, 'Windsor Castle',                'Windsor, SL4',        'general', NULL,            51.483900, -0.604200),
(15, 'Brighton Palace Pier',          'Brighton, BN2',       'general', NULL,            50.816600, -0.137200);

-- Fixed routes used by the team's worked examples (TC-01: 6 miles, TC-02: 22 miles).
INSERT INTO routes (from_place_id, to_place_id, miles) VALUES
(1, 2, 6.00), (2, 1, 6.00),
(5, 4, 22.00), (4, 5, 22.00),
(3, 10, 2.00), (10, 3, 2.00),
(5, 8, 16.00), (8, 5, 16.00),
(7, 11, 4.00), (11, 7, 4.00);
