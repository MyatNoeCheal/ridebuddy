-- Apply once to an existing RideBuddy database. This migration preserves existing data.
ALTER TABLE users MODIFY phone VARCHAR(20) NULL;

CREATE TABLE dependentUsers (
  ChildID BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ParentID BIGINT UNSIGNED NOT NULL,
  student_profile_id BIGINT UNSIGNED NOT NULL UNIQUE,
  full_name VARCHAR(120) NOT NULL,
  birth_date DATE NOT NULL,
  grade VARCHAR(30) NULL,
  school_id BIGINT UNSIGNED NULL,
  deviceHash CHAR(64) NOT NULL DEFAULT '',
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
