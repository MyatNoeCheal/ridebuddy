-- RideBuddy: demo road network + traffic + a second carpool group at the same school.
-- Safe to run on your EXISTING database (does not drop anything; re-running is harmless).
-- Requires schema.sql + seed.sql to have been imported first.
-- NOTE: the roads/coordinates/traffic below are FICTIONAL DEMO DATA around Bahan, Yangon – not real map data.
USE ridebuddy;

-- ============ 1. Road network tables ============
CREATE TABLE IF NOT EXISTS road_nodes (
  id INT UNSIGNED PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  lat DECIMAL(9,6) NOT NULL,
  lng DECIMAL(9,6) NOT NULL,
  school_id BIGINT UNSIGNED NULL,                 -- the node where this school's gate is
  FOREIGN KEY (school_id) REFERENCES schools(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS road_edges (
  id INT UNSIGNED PRIMARY KEY,
  node_a INT UNSIGNED NOT NULL,
  node_b INT UNSIGNED NOT NULL,
  distance_m INT UNSIGNED NOT NULL,
  free_speed_kmh SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  name VARCHAR(80) NOT NULL,
  FOREIGN KEY (node_a) REFERENCES road_nodes(id) ON DELETE CASCADE,
  FOREIGN KEY (node_b) REFERENCES road_nodes(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- delay_factor 1.0 = free flow, 2.0 = twice as slow, blocked = road closed in that time band
CREATE TABLE IF NOT EXISTS edge_traffic (
  edge_id INT UNSIGNED NOT NULL,
  band ENUM('morning','afternoon') NOT NULL,      -- morning 06:30–09:30, afternoon 14:00–18:00, otherwise free flow
  delay_factor DECIMAL(4,2) NOT NULL DEFAULT 1.00,
  blocked TINYINT(1) NOT NULL DEFAULT 0,
  note VARCHAR(120) NULL,
  PRIMARY KEY (edge_id, band),
  FOREIGN KEY (edge_id) REFERENCES road_edges(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ============ 2. Demo road map around Yangon Sunrise International School ============
INSERT IGNORE INTO road_nodes (id, name, lat, lng, school_id) VALUES
 (1, 'Bahan School Gate',          16.816700, 96.150000, 1),
 (2, 'Bahan Junction',             16.815000, 96.153000, NULL),
 (3, 'Inya Road South',            16.812000, 96.152000, NULL),
 (4, 'Lake View Corner',           16.810000, 96.155000, NULL),
 (5, 'Kyaikkasan Corner',          16.818000, 96.158000, NULL),
 (6, 'Shwe Taung Gyar Road',       16.816500, 96.156000, NULL),
 (7, 'Pyay Road Junction',         16.821000, 96.150000, NULL),
 (8, 'University Avenue Junction', 16.820000, 96.146500, NULL),
 (9, 'Mayangone North Gate',       16.826500, 96.144500, NULL),
 (10,'Inya Road East',             16.823500, 96.140500, NULL),
 (11,'Kamayut Market',             16.822500, 96.147000, NULL);

INSERT IGNORE INTO road_edges (id, node_a, node_b, distance_m, free_speed_kmh, name) VALUES
 (1, 1, 2, 340, 30, 'Bahan Road'),
 (2, 2, 6, 420, 30, 'Shwe Taung Gyar Road'),
 (3, 6, 5, 300, 30, 'Kyaikkasan Road'),
 (4, 2, 3, 380, 30, 'Inya Road'),
 (5, 3, 4, 450, 30, 'Lake View Road'),
 (6, 4, 6, 600, 30, 'Lake Side Lane'),
 (7, 1, 7, 520, 40, 'Pyay Road (south)'),
 (8, 7, 11, 380, 40, 'Pyay Road (north)'),
 (9, 11, 9, 650, 30, 'Mayangone Road'),
 (10, 11, 8, 330, 30, 'University Avenue'),
 (11, 8, 1, 650, 30, 'Back Lane to School'),
 (12, 9, 10, 520, 30, 'Inya Road East link'),
 (13, 10, 8, 780, 30, 'Inya Lake Road'),
 (14, 7, 5, 700, 40, 'Pyay Road to Kyaikkasan'),
 (15, 8, 2, 800, 30, 'Bahan Connector');

-- Traffic: Pyay Road is the short but jammed road in the morning; Inya Lake Road is closed for roadworks.
-- (REPLACE so you can edit these numbers and re-run the file to change the demo.)
DELETE FROM edge_traffic;
REPLACE INTO edge_traffic (edge_id, band, delay_factor, blocked, note) VALUES
 (7,  'morning',   3.50, 0, 'Heavy rush-hour traffic'),
 (8,  'morning',   3.20, 0, 'Heavy rush-hour traffic'),
 (14, 'morning',   2.60, 0, 'Slow-moving traffic'),
 (6,  'morning',   1.20, 0, 'Light traffic'),
 (13, 'morning',   1.00, 1, 'Road closed: drainage works'),
 (7,  'afternoon', 2.20, 0, 'School pick-up traffic'),
 (8,  'afternoon', 2.00, 0, 'School pick-up traffic'),
 (9,  'afternoon', 1.60, 0, 'Market traffic');

-- ============ 3. Second group at the SAME school (so two groups can share one trip) ============
-- Two more parents. Password for both: Demo#2026pass (same as the other demo accounts)
INSERT IGNORE INTO users (id, account_type, full_name, phone, phone_verified_at, password_hash, birth_date, birth_date_source, home_lat, home_lng, presence_opt_in) VALUES
 (7, 'adult', 'U Min Thant', '+959770000007', NOW(), '$2y$10$MQIZNe95BDO.lh5rZzG/FuUtGcv/QwGnlUqXm7H4OPJzXkUhSkgt6', '1982-05-10', 'id_confirmed', 16.826200, 96.144800, 1),
 (8, 'adult', 'Daw Khin Mar', '+959770000008', NOW(), '$2y$10$MQIZNe95BDO.lh5rZzG/FuUtGcv/QwGnlUqXm7H4OPJzXkUhSkgt6', '1986-02-21', 'id_confirmed', 16.823300, 96.140800, 0);

INSERT IGNORE INTO student_profiles (id, user_id, full_name, birth_date, school_id, grade, school_proof_status) VALUES
 (20, NULL, 'Aung Aung', '2014-08-12', 1, 'Grade 6', 'approved'),
 (21, NULL, 'Su Su',     '2015-03-30', 1, 'Grade 5', 'approved');

INSERT IGNORE INTO guardianships (parent_user_id, student_profile_id, proof_method, status, decided_at) VALUES
 (7, 20, 'school_otp', 'approved', NOW()),
 (8, 21, 'document',   'approved', NOW());

-- U Min Thant is a fully verified driver (same layers as Daw Hnin Si)
INSERT IGNORE INTO verifications (user_id, layer, status, expires_at, confirmed_birth_date, decided_at) VALUES
 (7, 'phone',           'approved', '2027-12-01', NULL,         NOW()),
 (7, 'identity',        'approved', '2030-01-01', '1982-05-10', NOW()),
 (7, 'selfie',          'approved', '2027-12-01', NULL,         NOW()),
 (7, 'driving_licence', 'approved', '2029-01-01', NULL,         NOW()),
 (7, 'insurance',       'approved', '2027-06-01', NULL,         NOW()),
 (7, 'police',          'approved', '2027-12-01', NULL,         NOW()),
 (8, 'phone',           'approved', '2027-12-01', NULL,         NOW()),
 (8, 'identity',        'approved', '2030-01-01', '1986-02-21', NOW());

INSERT IGNORE INTO vehicles (id, owner_user_id, make, model, colour, plate_display, plate_hash, capacity, status, decided_at) VALUES
 (2, 7, 'Honda', 'Odyssey', 'Silver', 'YGN 2B-6789', SHA2('YGN2B6789', 256), 6, 'approved', NOW());

INSERT IGNORE INTO ride_groups (id, name, school_id, creator_user_id, vehicle_id, monthly_cost_mmk, departure_time, status) VALUES
 (2, 'Mayangone Express', 1, 7, 2, 100000, '07:20:00', 'active');
INSERT IGNORE INTO group_members (group_id, parent_user_id, student_profile_id, status, agreement_accepted_at, agreement_version) VALUES
 (2, 7, 20, 'active', NOW(), 1),
 (2, 8, 21, 'active', NOW(), 1);
INSERT IGNORE INTO group_drivers (group_id, user_id, vehicle_id) VALUES (2, 7, 2);
INSERT IGNORE INTO driver_rota (group_id, run_date, direction, driver_user_id) VALUES
 (2, CURDATE(), 'to_school', 7), (2, CURDATE() + INTERVAL 1 DAY, 'to_school', 7), (2, CURDATE() + INTERVAL 2 DAY, 'to_school', 7);
INSERT IGNORE INTO privacy_consents (user_id, kind, version, granted)
 SELECT u.id, k.kind, '1.0', 1 FROM users u JOIN (SELECT 'terms' kind UNION SELECT 'location' UNION SELECT 'messaging' UNION SELECT 'child_data') k
 WHERE u.id IN (7, 8) AND NOT EXISTS (SELECT 1 FROM privacy_consents c WHERE c.user_id = u.id AND c.kind = k.kind);

-- Restore the demo home/pickup locations (re-running this file fixes a home location you changed during testing).
-- Pickup points = each parent's home. Private: the planner only ever shows other families the nearest ROAD JUNCTION.
UPDATE users SET home_lat = 16.810000, home_lng = 96.155000 WHERE id = 1;
UPDATE users SET home_lat = 16.818000, home_lng = 96.158000 WHERE id = 2;
UPDATE users SET home_lat = 16.826200, home_lng = 96.144800 WHERE id = 7;
UPDATE users SET home_lat = 16.823300, home_lng = 96.140800 WHERE id = 8;
UPDATE group_members m JOIN users u ON u.id = m.parent_user_id
   SET m.pickup_lat = u.home_lat, m.pickup_lng = u.home_lng
 WHERE m.group_id IN (1, 2) AND m.parent_user_id IN (1, 2, 7, 8);