-- RideBuddy schema (MySQL 8+, utf8mb4). Import via phpMyAdmin or: mysql -u root < schema.sql
DROP DATABASE IF EXISTS ridebuddy;
CREATE DATABASE ridebuddy CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE ridebuddy;
SET FOREIGN_KEY_CHECKS = 0;

-- ===== ACCOUNTS =====
CREATE TABLE users (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_type ENUM('adult','student') NOT NULL,
  full_name VARCHAR(120) NOT NULL,
  phone VARCHAR(20) NULL,
  phone_verified_at DATETIME NULL,
  password_hash VARCHAR(255) NOT NULL,
  birth_date DATE NULL,
  birth_date_source ENUM('typed','id_confirmed') NOT NULL DEFAULT 'typed',
  home_lat DECIMAL(9,6) NULL,
  home_lng DECIMAL(9,6) NULL,
  presence_opt_in TINYINT(1) NOT NULL DEFAULT 0,
  last_heartbeat_at DATETIME NULL,
  status ENUM('active','suspended','deleted') NOT NULL DEFAULT 'active',
  locale VARCHAR(5) NOT NULL DEFAULT 'en',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_users_phone (phone),
  KEY ix_users_status (status)
) ENGINE=InnoDB;

CREATE TABLE student_profiles (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NULL UNIQUE,
  full_name VARCHAR(120) NOT NULL,
  birth_date DATE NOT NULL,
  school_id BIGINT UNSIGNED NULL,
  grade VARCHAR(30) NULL,
  school_proof_status ENUM('none','pending','approved','rejected') NOT NULL DEFAULT 'none',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  KEY ix_sp_school (school_id)
) ENGINE=InnoDB;

CREATE TABLE guardianships (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  parent_user_id BIGINT UNSIGNED NOT NULL,
  student_profile_id BIGINT UNSIGNED NOT NULL,
  proof_method ENUM('school_otp','document','adult_student_link') NOT NULL,
  status ENUM('pending','approved','rejected','revoked') NOT NULL DEFAULT 'pending',
  student_visibility TINYINT(1) NOT NULL DEFAULT 0,   -- adult-student links: student decides if the parent sees them
  reviewed_by BIGINT UNSIGNED NULL,
  assigned_staff_id BIGINT UNSIGNED NULL,
  decision_note VARCHAR(500) NULL,
  decided_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_guardian (parent_user_id, student_profile_id),
  FOREIGN KEY (parent_user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (student_profile_id) REFERENCES student_profiles(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE authorized_collectors (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  student_profile_id BIGINT UNSIGNED NOT NULL,
  added_by_user_id BIGINT UNSIGNED NOT NULL,
  full_name VARCHAR(120) NOT NULL,
  phone VARCHAR(20) NOT NULL,
  relationship VARCHAR(40) NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (student_profile_id) REFERENCES student_profiles(id) ON DELETE CASCADE,
  FOREIGN KEY (added_by_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE staff (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(160) NOT NULL UNIQUE,
  full_name VARCHAR(120) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('reviewer','safety_officer','super_admin') NOT NULL,
  totp_secret_enc VARCHAR(255) NULL,
  totp_enabled TINYINT(1) NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- ===== AUTH =====
CREATE TABLE auth_tokens (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  token_hash CHAR(64) NOT NULL UNIQUE,
  subject_type ENUM('user','staff') NOT NULL DEFAULT 'user',
  subject_id BIGINT UNSIGNED NOT NULL,
  device_label VARCHAR(120) NULL,
  ip_hash CHAR(64) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  expires_at DATETIME NOT NULL,
  revoked_at DATETIME NULL,
  KEY ix_tok_subject (subject_type, subject_id),
  KEY ix_tok_exp (expires_at)
) ENGINE=InnoDB;

CREATE TABLE login_attempts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  identifier_hash CHAR(64) NOT NULL,
  ip_hash CHAR(64) NOT NULL,
  success TINYINT(1) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_la_ident (identifier_hash, created_at),
  KEY ix_la_ip (ip_hash, created_at)
) ENGINE=InnoDB;

CREATE TABLE otp_codes (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  phone VARCHAR(20) NOT NULL,
  purpose ENUM('register','login','reset','phone_change','guardian_link') NOT NULL,
  code_hash CHAR(64) NOT NULL,
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  max_attempts TINYINT UNSIGNED NOT NULL DEFAULT 5,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_otp_lookup (phone, purpose, created_at)
) ENGINE=InnoDB;

-- ===== VERIFICATION =====
CREATE TABLE rejection_reasons (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  layer VARCHAR(30) NOT NULL,
  code VARCHAR(40) NOT NULL,
  UNIQUE KEY uq_reason (layer, code),
  message_en VARCHAR(255) NOT NULL,
  message_my VARCHAR(255) NULL
) ENGINE=InnoDB;

CREATE TABLE verifications (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  layer ENUM('phone','identity','selfie','driving_licence','insurance','police','school_proof') NOT NULL,
  status ENUM('not_started','pending','approved','rejected','needs_info','expired','invalidated') NOT NULL DEFAULT 'not_started',
  value_hash CHAR(64) NULL,
  typed_birth_date DATE NULL,
  confirmed_birth_date DATE NULL,
  expires_at DATE NULL,
  reviewer_id BIGINT UNSIGNED NULL,
  assigned_staff_id BIGINT UNSIGNED NULL,
  rejection_reason_id INT UNSIGNED NULL,
  decision_note VARCHAR(500) NULL,
  submitted_at DATETIME NULL,
  decided_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_ver_user_layer (user_id, layer),
  KEY ix_ver_value (layer, value_hash),          -- duplicates are FLAGGED for reviewers, not silently rejected
  KEY ix_ver_queue (status, submitted_at),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (rejection_reason_id) REFERENCES rejection_reasons(id)
) ENGINE=InnoDB;

CREATE TABLE verification_documents (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  verification_id BIGINT UNSIGNED NULL,
  guardianship_id BIGINT UNSIGNED NULL,
  storage_name CHAR(40) NOT NULL UNIQUE,
  mime VARCHAR(60) NOT NULL,
  size_bytes INT UNSIGNED NOT NULL,
  delete_after DATE NULL,
  deleted_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (verification_id) REFERENCES verifications(id) ON DELETE CASCADE,
  FOREIGN KEY (guardianship_id) REFERENCES guardianships(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE vehicles (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  owner_user_id BIGINT UNSIGNED NOT NULL,
  make VARCHAR(40) NOT NULL,
  model VARCHAR(40) NOT NULL,
  colour VARCHAR(30) NULL,
  plate_display VARCHAR(20) NOT NULL,
  plate_hash CHAR(64) NOT NULL UNIQUE,
  capacity TINYINT UNSIGNED NOT NULL,
  status ENUM('pending','approved','rejected','invalidated') NOT NULL DEFAULT 'pending',
  reviewer_id BIGINT UNSIGNED NULL,
  assigned_staff_id BIGINT UNSIGNED NULL,
  decision_note VARCHAR(500) NULL,
  decided_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (owner_user_id) REFERENCES users(id) ON DELETE CASCADE,
  KEY ix_veh_owner (owner_user_id, status)
) ENGINE=InnoDB;

-- ===== SCHOOLS =====
CREATE TABLE schools (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(160) NOT NULL,
  township VARCHAR(80) NOT NULL,
  lat DECIMAL(9,6) NOT NULL,
  lng DECIMAL(9,6) NOT NULL,
  start_time TIME NOT NULL,
  end_time TIME NOT NULL,
  notes VARCHAR(500) NULL,
  is_partner TINYINT(1) NOT NULL DEFAULT 0,
  FULLTEXT KEY ft_school_name (name),
  KEY ix_school_township (township)
) ENGINE=InnoDB;

CREATE TABLE school_roster (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  school_id BIGINT UNSIGNED NOT NULL,
  student_ref_hash CHAR(64) NOT NULL,
  guardian_phone_enc VARCHAR(255) NOT NULL,   -- encrypted; needed to send the link-OTP to the number the school holds
  UNIQUE KEY uq_roster (school_id, student_ref_hash),
  FOREIGN KEY (school_id) REFERENCES schools(id) ON DELETE CASCADE
) ENGINE=InnoDB;
ALTER TABLE student_profiles ADD FOREIGN KEY (school_id) REFERENCES schools(id) ON DELETE SET NULL;

CREATE TABLE dependentUsers (
  ChildID BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ParentID BIGINT UNSIGNED NOT NULL,
  student_profile_id BIGINT UNSIGNED NOT NULL UNIQUE,
  full_name VARCHAR(120) NOT NULL,
  phone VARCHAR(20) NULL,
  birth_date DATE NOT NULL,
  grade VARCHAR(30) NULL,
  school_id BIGINT UNSIGNED NULL,
  deviceHash CHAR(64) NOT NULL DEFAULT '',
  VerificationStatus ENUM('Pending','Verified') NOT NULL DEFAULT 'Verified',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (ParentID) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (student_profile_id) REFERENCES student_profiles(id) ON DELETE CASCADE,
  FOREIGN KEY (school_id) REFERENCES schools(id) ON DELETE SET NULL,
  KEY ix_dependent_parent (ParentID),
  KEY ix_dependent_device (deviceHash)
) ENGINE=InnoDB AUTO_INCREMENT=1;

CREATE TABLE connectChildOTP (
  ChildID BIGINT UNSIGNED PRIMARY KEY,
  OTP CHAR(64) NOT NULL UNIQUE,
  deviceHash CHAR(64) NOT NULL DEFAULT '',
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (ChildID) REFERENCES dependentUsers(ChildID) ON DELETE CASCADE,
  KEY ix_connect_child_otp_expiry (expires_at)
) ENGINE=InnoDB;

-- ===== GROUPS =====
CREATE TABLE ride_groups (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  school_id BIGINT UNSIGNED NOT NULL,
  creator_user_id BIGINT UNSIGNED NOT NULL,
  vehicle_id BIGINT UNSIGNED NOT NULL,
  monthly_cost_mmk INT UNSIGNED NOT NULL,
  departure_time TIME NOT NULL,
  school_days SET('mon','tue','wed','thu','fri','sat') NOT NULL DEFAULT 'mon,tue,wed,thu,fri',
  min_commitment_months TINYINT UNSIGNED NOT NULL DEFAULT 1,
  status ENUM('forming','active','closed') NOT NULL DEFAULT 'forming',
  agreement_version SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (school_id) REFERENCES schools(id),
  FOREIGN KEY (creator_user_id) REFERENCES users(id),
  FOREIGN KEY (vehicle_id) REFERENCES vehicles(id),
  KEY ix_group_school (school_id, status)
) ENGINE=InnoDB;

CREATE TABLE group_members (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  group_id BIGINT UNSIGNED NOT NULL,
  parent_user_id BIGINT UNSIGNED NOT NULL,
  student_profile_id BIGINT UNSIGNED NOT NULL,
  status ENUM('invited','requested','active','left','removed') NOT NULL DEFAULT 'invited',
  agreement_accepted_at DATETIME NULL,
  agreement_version SMALLINT UNSIGNED NULL,
  pickup_lat DECIMAL(9,6) NULL,
  pickup_lng DECIMAL(9,6) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_gm_child (group_id, student_profile_id),
  FOREIGN KEY (group_id) REFERENCES ride_groups(id) ON DELETE CASCADE,
  FOREIGN KEY (parent_user_id) REFERENCES users(id),
  FOREIGN KEY (student_profile_id) REFERENCES student_profiles(id)
) ENGINE=InnoDB;

CREATE TABLE group_drivers (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  group_id BIGINT UNSIGNED NOT NULL,
  user_id BIGINT UNSIGNED NOT NULL,
  vehicle_id BIGINT UNSIGNED NOT NULL,
  active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_gd (group_id, user_id),
  FOREIGN KEY (group_id) REFERENCES ride_groups(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id),
  FOREIGN KEY (vehicle_id) REFERENCES vehicles(id)
) ENGINE=InnoDB;

CREATE TABLE driver_rota (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  group_id BIGINT UNSIGNED NOT NULL,
  run_date DATE NOT NULL,
  direction ENUM('to_school','from_school') NOT NULL DEFAULT 'to_school',
  driver_user_id BIGINT UNSIGNED NOT NULL,
  status ENUM('scheduled','swapped','cancelled','done') NOT NULL DEFAULT 'scheduled',
  UNIQUE KEY uq_rota (group_id, run_date, direction),
  FOREIGN KEY (group_id) REFERENCES ride_groups(id) ON DELETE CASCADE,
  FOREIGN KEY (driver_user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE daily_status (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  group_id BIGINT UNSIGNED NOT NULL,
  run_date DATE NOT NULL,
  student_profile_id BIGINT UNSIGNED NOT NULL,
  status ENUM('confirmed','absent','late','unanswered') NOT NULL DEFAULT 'unanswered',
  note VARCHAR(255) NULL,
  responded_at DATETIME NULL,
  UNIQUE KEY uq_ds (group_id, run_date, student_profile_id),
  FOREIGN KEY (group_id) REFERENCES ride_groups(id) ON DELETE CASCADE,
  FOREIGN KEY (student_profile_id) REFERENCES student_profiles(id)
) ENGINE=InnoDB;

CREATE TABLE ratings (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  group_id BIGINT UNSIGNED NOT NULL,
  from_user_id BIGINT UNSIGNED NOT NULL,
  to_user_id BIGINT UNSIGNED NOT NULL,
  stars TINYINT UNSIGNED NOT NULL,
  comment VARCHAR(300) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_rating (group_id, from_user_id, to_user_id),
  FOREIGN KEY (group_id) REFERENCES ride_groups(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ===== TRIPS =====
CREATE TABLE trips (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  group_id BIGINT UNSIGNED NOT NULL,
  rota_id BIGINT UNSIGNED NULL,
  driver_user_id BIGINT UNSIGNED NOT NULL,
  vehicle_id BIGINT UNSIGNED NOT NULL,
  status ENUM('scheduled','live','completed','cancelled') NOT NULL DEFAULT 'scheduled',
  is_demo TINYINT(1) NOT NULL DEFAULT 0,
  started_at DATETIME NULL,
  ended_at DATETIME NULL,
  FOREIGN KEY (group_id) REFERENCES ride_groups(id),
  FOREIGN KEY (driver_user_id) REFERENCES users(id),
  KEY ix_trip_live (status, group_id)
) ENGINE=InnoDB;

CREATE TABLE trip_locations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  trip_id BIGINT UNSIGNED NOT NULL,
  lat DECIMAL(9,6) NOT NULL,
  lng DECIMAL(9,6) NOT NULL,
  accuracy_m SMALLINT UNSIGNED NULL,
  recorded_at DATETIME NOT NULL,
  FOREIGN KEY (trip_id) REFERENCES trips(id) ON DELETE CASCADE,
  KEY ix_tl (trip_id, recorded_at)
) ENGINE=InnoDB;

CREATE TABLE trip_checkins (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  trip_id BIGINT UNSIGNED NOT NULL,
  student_profile_id BIGINT UNSIGNED NOT NULL,
  event ENUM('boarded','checkpoint','dropped_off','self_on_board','self_arrived','sos') NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (trip_id) REFERENCES trips(id) ON DELETE CASCADE,
  FOREIGN KEY (student_profile_id) REFERENCES student_profiles(id),
  KEY ix_tc (trip_id, student_profile_id)
) ENGINE=InnoDB;

CREATE TABLE dropoff_codes (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  trip_id BIGINT UNSIGNED NOT NULL,
  student_profile_id BIGINT UNSIGNED NOT NULL,
  code_hash CHAR(64) NOT NULL,             -- HMAC, never the plain code
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,                   -- single use
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (trip_id) REFERENCES trips(id) ON DELETE CASCADE,
  KEY ix_dc (trip_id, student_profile_id, used_at)
) ENGINE=InnoDB;

CREATE TABLE trusted_share_links (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  trip_id BIGINT UNSIGNED NOT NULL,
  student_profile_id BIGINT UNSIGNED NOT NULL,
  created_by_user_id BIGINT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL UNIQUE,
  expires_at DATETIME NOT NULL,
  revoked_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (trip_id) REFERENCES trips(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ===== MESSAGING =====
CREATE TABLE conversations (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_a_id BIGINT UNSIGNED NOT NULL,
  user_b_id BIGINT UNSIGNED NOT NULL,
  requested_by_id BIGINT UNSIGNED NOT NULL,
  status ENUM('request','active','declined','blocked') NOT NULL DEFAULT 'request',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_conv (user_a_id, user_b_id),
  FOREIGN KEY (user_a_id) REFERENCES users(id),
  FOREIGN KEY (user_b_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE messages (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  conversation_id BIGINT UNSIGNED NOT NULL,
  sender_id BIGINT UNSIGNED NOT NULL,
  body VARCHAR(500) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  delete_after DATETIME NOT NULL,
  FOREIGN KEY (conversation_id) REFERENCES conversations(id) ON DELETE CASCADE,
  KEY ix_msg_conv (conversation_id, id),
  KEY ix_msg_del (delete_after)
) ENGINE=InnoDB;

CREATE TABLE blocks (
  blocker_id BIGINT UNSIGNED NOT NULL,
  blocked_id BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (blocker_id, blocked_id),
  FOREIGN KEY (blocker_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (blocked_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE notifications (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  type VARCHAR(40) NOT NULL,
  message VARCHAR(255) NOT NULL,
  link VARCHAR(255) NULL,
  read_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  KEY ix_notif (user_id, read_at, created_at)
) ENGINE=InnoDB;

-- ===== SAFETY =====
CREATE TABLE reports (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reporter_user_id BIGINT UNSIGNED NOT NULL,
  subject_user_id BIGINT UNSIGNED NULL,
  trip_id BIGINT UNSIGNED NULL,
  conversation_id BIGINT UNSIGNED NULL,
  category ENUM('safety','behaviour','trip_problem','messaging','other') NOT NULL,
  details VARCHAR(1000) NOT NULL,
  status ENUM('open','in_review','resolved','dismissed') NOT NULL DEFAULT 'open',
  assigned_staff_id BIGINT UNSIGNED NULL,
  resolution_note VARCHAR(500) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (reporter_user_id) REFERENCES users(id),
  KEY ix_rep_subject (subject_user_id, created_at),
  KEY ix_rep_queue (status, created_at)
) ENGINE=InnoDB;

CREATE TABLE suspensions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  reason VARCHAR(255) NOT NULL,
  source ENUM('auto_reports','staff') NOT NULL,
  staff_id BIGINT UNSIGNED NULL,
  starts_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ends_at DATETIME NULL,
  lifted_at DATETIME NULL,
  FOREIGN KEY (user_id) REFERENCES users(id),
  KEY ix_susp (user_id, lifted_at, ends_at)
) ENGINE=InnoDB;

CREATE TABLE audit_log (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  staff_id BIGINT UNSIGNED NOT NULL,
  action VARCHAR(60) NOT NULL,
  target_type VARCHAR(40) NOT NULL,
  target_id BIGINT UNSIGNED NOT NULL,
  detail JSON NULL,
  ip_hash CHAR(64) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_audit_target (target_type, target_id)
) ENGINE=InnoDB;

CREATE TABLE document_access_log (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  staff_id BIGINT UNSIGNED NOT NULL,
  document_id BIGINT UNSIGNED NULL,
  conversation_id BIGINT UNSIGNED NULL,
  purpose VARCHAR(120) NOT NULL,
  ip_hash CHAR(64) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY ix_dal (staff_id, created_at)
) ENGINE=InnoDB;

-- ===== PRIVACY =====
CREATE TABLE privacy_consents (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  student_profile_id BIGINT UNSIGNED NULL,
  kind ENUM('terms','location','child_data','messaging') NOT NULL,
  version VARCHAR(10) NOT NULL,
  granted TINYINT(1) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  KEY ix_consent (user_id, kind, created_at)
) ENGINE=InnoDB;

CREATE TABLE data_requests (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  kind ENUM('export','deletion') NOT NULL,
  status ENUM('pending','processing','done','rejected') NOT NULL DEFAULT 'pending',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  completed_at DATETIME NULL,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ===== ROUTING (demo road network used by the combined-trip planner) =====
CREATE TABLE road_nodes (
  id INT UNSIGNED PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  lat DECIMAL(9,6) NOT NULL,
  lng DECIMAL(9,6) NOT NULL,
  school_id BIGINT UNSIGNED NULL,                 -- the node where this school's gate is
  FOREIGN KEY (school_id) REFERENCES schools(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE road_edges (
  id INT UNSIGNED PRIMARY KEY,
  node_a INT UNSIGNED NOT NULL,
  node_b INT UNSIGNED NOT NULL,
  distance_m INT UNSIGNED NOT NULL,
  free_speed_kmh SMALLINT UNSIGNED NOT NULL DEFAULT 30,
  name VARCHAR(80) NOT NULL,
  capacity_vehicles TINYINT UNSIGNED NOT NULL DEFAULT 8,   -- groups' vehicles per 15-min window before the road clogs
  FOREIGN KEY (node_a) REFERENCES road_nodes(id) ON DELETE CASCADE,
  FOREIGN KEY (node_b) REFERENCES road_nodes(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- delay_factor 1.0 = free flow, 2.0 = twice as slow, blocked = road closed in that time band
CREATE TABLE edge_traffic (
  edge_id INT UNSIGNED NOT NULL,
  band ENUM('morning','afternoon') NOT NULL,      -- morning 06:30–09:30, afternoon 14:00–18:00, otherwise free flow
  delay_factor DECIMAL(4,2) NOT NULL DEFAULT 1.00,
  blocked TINYINT(1) NOT NULL DEFAULT 0,
  note VARCHAR(120) NULL,
  PRIMARY KEY (edge_id, band),
  FOREIGN KEY (edge_id) REFERENCES road_edges(id) ON DELETE CASCADE
) ENGINE=InnoDB;


SET FOREIGN_KEY_CHECKS = 1;

-- audit_log is append-only: triggers block UPDATE/DELETE
DELIMITER //
CREATE TRIGGER audit_no_update BEFORE UPDATE ON audit_log FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_log is append-only'; END//
CREATE TRIGGER audit_no_delete BEFORE DELETE ON audit_log FOR EACH ROW
BEGIN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit_log is append-only'; END//
DELIMITER ;