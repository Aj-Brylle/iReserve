-- Migration: ensure an admin exists in admins table (id=1)

INSERT INTO admins (id, email, password_hash, name)
VALUES (1, 'admin@gmail.com', '$2y$10$Rz2r7O.mR4o.qI0Yx0uKFeInM.Q4U3Y0T6R2/x80l4T3.O1Z/Bf4e', 'Administrator')
ON DUPLICATE KEY UPDATE email = VALUES(email), password_hash = VALUES(password_hash), name = VALUES(name);

-- Optionally remove or alter legacy users.admin row if present
-- DELETE FROM users WHERE id = 1 AND role = 'Admin';
