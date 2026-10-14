-- Installation data for the pilot (MVP section 8.5): cabs, drivers with fixed shifts, staff
-- accounts with roles and driver links. Until US-58 and US-59 are built, new staff are added here.
-- Every demo password is: Password123

INSERT INTO vehicles (vehicle_id, registration_no, make, model, colour, type_code, is_reserve, status) VALUES
(1, 'LX21 ABC', 'Toyota',        'Prius',    'Silver', 'SALOON',  FALSE, 'active'),
(2, 'LX22 BCD', 'Toyota',        'Corolla',  'White',  'SALOON',  FALSE, 'active'),
(3, 'LY23 CDE', 'Skoda',         'Octavia',  'Black',  'SALOON',  FALSE, 'active'),
(4, 'LM21 DEF', 'Ford',          'Galaxy',   'Blue',   'MPV',     FALSE, 'active'),
(5, 'LM22 EFG', 'Volkswagen',    'Sharan',   'Grey',   'MPV',     FALSE, 'active'),
(6, 'LB20 FGH', 'Mercedes-Benz', 'Vito',     'Black',  'MINIBUS', FALSE, 'active'),
(7, 'LR19 GHJ', 'Toyota',        'Prius',    'Grey',   'SALOON',  TRUE,  'active');

-- Shifts (H11): morning 06-14, afternoon 14-22, night 22-06. Day off: 1 = Monday ... 7 = Sunday.
INSERT INTO drivers (driver_id, full_name, licence_no, phone, status, fixed_shift, fixed_vehicle_id, weekly_day_off, has_opt_out) VALUES
(1,  'James Wilson',  'WILSO801017JW9', '+447700900101', 'working', 'morning',   1, 7, FALSE),
(2,  'Aisha Khan',    'KHANA905123AK1', '+447700900102', 'working', 'afternoon', 1, 1, TRUE),
(3,  'Tom Davies',    'DAVIE712308TD2', '+447700900103', 'working', 'night',     1, 2, FALSE),
(4,  'Priya Patel',   'PATEL854049PP3', '+447700900104', 'working', 'morning',   2, 3, FALSE),
(5,  'Daniel Brown',  'BROWN791110DB4', '+447700900105', 'working', 'afternoon', 2, 4, FALSE),
(6,  'Sofia Rossi',   'ROSSI866215SR5', '+447700900106', 'working', 'morning',   3, 5, TRUE),
(7,  'Michael Green', 'GREEN750621MG6', '+447700900107', 'working', 'afternoon', 4, 6, FALSE),
(8,  'Olivia Taylor', 'TAYLO883107OT7', '+447700900108', 'working', 'morning',   4, 7, FALSE),
(9,  'Ahmed Hassan',  'HASSA798012AH8', '+447700900109', 'working', 'night',     5, 1, TRUE),
(10, 'Emma Clarke',   'CLARK901224EC9', '+447700900110', 'working', 'afternoon', 5, 3, TRUE),
(11, 'George Evans',  'EVANS770903GE1', '+447700900111', 'working', 'morning',   6, 6, FALSE),
(12, 'Lucy Martin',   'MARTI895517LM2', '+447700900112', 'working', 'afternoon', 6, 2, FALSE);

-- Staff accounts and roles (M3). Driver accounts are linked to one driver profile each.
INSERT INTO staff_accounts (staff_id, full_name, email, password_hash, role, driver_id) VALUES
(1,  'Sam Admin',        'admin@privatehire.test',    '$2y$10$cpui53DMq2fMuwkTAEfmhuAXihl/0Qun28tkJIvjdxuuz49AEXdJi', 'admin',      NULL),
(2,  'Chloe Call',       'callcentre@privatehire.test','$2y$10$cpui53DMq2fMuwkTAEfmhuAXihl/0Qun28tkJIvjdxuuz49AEXdJi', 'callcentre', NULL),
(3,  'Connor Control',   'control@privatehire.test',  '$2y$10$cpui53DMq2fMuwkTAEfmhuAXihl/0Qun28tkJIvjdxuuz49AEXdJi', 'control',    NULL),
(4,  'Maya Manager',     'manager@privatehire.test',  '$2y$10$cpui53DMq2fMuwkTAEfmhuAXihl/0Qun28tkJIvjdxuuz49AEXdJi', 'manager',    NULL),
(11, 'James Wilson',     'driver1@privatehire.test',  '$2y$10$cpui53DMq2fMuwkTAEfmhuAXihl/0Qun28tkJIvjdxuuz49AEXdJi', 'driver',     1),
(12, 'Aisha Khan',       'driver2@privatehire.test',  '$2y$10$cpui53DMq2fMuwkTAEfmhuAXihl/0Qun28tkJIvjdxuuz49AEXdJi', 'driver',     2),
(13, 'Tom Davies',       'driver3@privatehire.test',  '$2y$10$cpui53DMq2fMuwkTAEfmhuAXihl/0Qun28tkJIvjdxuuz49AEXdJi', 'driver',     3),
(14, 'Priya Patel',      'driver4@privatehire.test',  '$2y$10$cpui53DMq2fMuwkTAEfmhuAXihl/0Qun28tkJIvjdxuuz49AEXdJi', 'driver',     4),
(15, 'Daniel Brown',     'driver5@privatehire.test',  '$2y$10$cpui53DMq2fMuwkTAEfmhuAXihl/0Qun28tkJIvjdxuuz49AEXdJi', 'driver',     5),
(16, 'Sofia Rossi',      'driver6@privatehire.test',  '$2y$10$cpui53DMq2fMuwkTAEfmhuAXihl/0Qun28tkJIvjdxuuz49AEXdJi', 'driver',     6),
(17, 'Michael Green',    'driver7@privatehire.test',  '$2y$10$cpui53DMq2fMuwkTAEfmhuAXihl/0Qun28tkJIvjdxuuz49AEXdJi', 'driver',     7),
(18, 'Olivia Taylor',    'driver8@privatehire.test',  '$2y$10$cpui53DMq2fMuwkTAEfmhuAXihl/0Qun28tkJIvjdxuuz49AEXdJi', 'driver',     8),
(19, 'Ahmed Hassan',     'driver9@privatehire.test',  '$2y$10$cpui53DMq2fMuwkTAEfmhuAXihl/0Qun28tkJIvjdxuuz49AEXdJi', 'driver',     9),
(20, 'Emma Clarke',      'driver10@privatehire.test', '$2y$10$cpui53DMq2fMuwkTAEfmhuAXihl/0Qun28tkJIvjdxuuz49AEXdJi', 'driver',     10),
(21, 'George Evans',     'driver11@privatehire.test', '$2y$10$cpui53DMq2fMuwkTAEfmhuAXihl/0Qun28tkJIvjdxuuz49AEXdJi', 'driver',     11),
(22, 'Lucy Martin',      'driver12@privatehire.test', '$2y$10$cpui53DMq2fMuwkTAEfmhuAXihl/0Qun28tkJIvjdxuuz49AEXdJi', 'driver',     12);

-- Demo customers: one online customer, one phone customer created by Call Centre Staff (no password).
INSERT INTO customers (customer_id, full_name, email, mobile, address_line, postcode, password_hash, marketing_opt_in, created_channel, created_by_staff_id, created_at) VALUES
(1, 'Alice Morgan', 'alice@example.test', '+447700900201', '12 Park Lane, London', 'W1K 1AA', '$2y$10$cpui53DMq2fMuwkTAEfmhuAXihl/0Qun28tkJIvjdxuuz49AEXdJi', TRUE,  'online', NULL, '2026-11-01 10:00:00'),
(2, 'Bob Turner',   NULL,                 '+447700900202', '5 Church Street, London', 'SE10 9BL', NULL, FALSE, 'phone', 2, '2026-11-05 15:30:00');
