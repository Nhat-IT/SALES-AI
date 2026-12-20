ALTER TABLE stores MODIFY COLUMN status ENUM('active','suspended','closed') NOT NULL DEFAULT 'active';
