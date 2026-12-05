ALTER TABLE dependentUsers
  DROP FOREIGN KEY fk_dependent_student_id_photo,
  DROP INDEX uq_dependent_photo_document,
  DROP COLUMN student_id_photo_document_id;
