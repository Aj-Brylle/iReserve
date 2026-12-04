-- Migration: ensure admin has Gmail identifier and known password hash
-- Sets users.id=1 username to admin@gmail.com and password_hash to bcrypt('admin123')

UPDATE users SET username = 'admin@gmail.com', password_hash = '$2y$10$Rz2r7O.mR4o.qI0Yx0uKFeInM.Q4U3Y0T6R2/x80l4T3.O1Z/Bf4e', role = 'Admin', status = 'Approved' WHERE id = 1;

-- If there is no user with id=1, insert one
INSERT INTO users (id, username, password_hash, role, status)
SELECT 1, 'admin@gmail.com', '$2y$10$Rz2r7O.mR4o.qI0Yx0uKFeInM.Q4U3Y0T6R2/x80l4T3.O1Z/Bf4e', 'Admin', 'Approved'
WHERE NOT EXISTS (SELECT 1 FROM users WHERE id = 1);
