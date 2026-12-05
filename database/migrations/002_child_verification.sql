-- Apply once after 001_child_login.sql. Existing child rows are marked Verified.
ALTER TABLE dependentUsers
  ADD COLUMN email VARCHAR(254) NULL AFTER full_name,
  ADD COLUMN student_id_photo_document_id BIGINT UNSIGNED NULL AFTER school_id,
  ADD COLUMN VerificationStatus ENUM('Pending','Verified') NOT NULL DEFAULT 'Verified' AFTER deviceHash,
  ADD UNIQUE KEY uq_dependent_photo_document (student_id_photo_document_id),
  ADD CONSTRAINT fk_dependent_student_id_photo
    FOREIGN KEY (student_id_photo_document_id) REFERENCES verification_documents(id) ON DELETE SET NULL;

UPDATE dependentUsers SET VerificationStatus = 'Verified';

INSERT INTO dependentUsers
  (ParentID, student_profile_id, full_name, email, birth_date, grade, school_id, VerificationStatus)
SELECT g.parent_user_id, sp.id, sp.full_name, NULL, sp.birth_date, sp.grade, sp.school_id, 'Verified'
FROM student_profiles sp
JOIN guardianships g ON g.student_profile_id = sp.id
WHERE sp.birth_date > DATE_SUB(CURDATE(), INTERVAL 18 YEAR)
  AND g.proof_method <> 'adult_student_link'
  AND g.status IN ('pending','approved','rejected')
  AND g.id = (
    SELECT MIN(g2.id)
    FROM guardianships g2
    WHERE g2.student_profile_id = sp.id
      AND g2.proof_method <> 'adult_student_link'
      AND g2.status IN ('pending','approved','rejected')
  )
  AND NOT EXISTS (
    SELECT 1 FROM dependentUsers d WHERE d.student_profile_id = sp.id
  );
