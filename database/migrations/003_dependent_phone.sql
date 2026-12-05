ALTER TABLE dependentUsers
  ADD COLUMN phone VARCHAR(20) NULL AFTER full_name,
  DROP COLUMN email;
