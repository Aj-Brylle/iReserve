-- Migration: create admins table entry from existing users admin
-- This will insert admin record into admins table using users.id=1 data if present.

INSERT INTO admins (email, password_hash, name)
SELECT username AS email, password_hash, 'Administrator'
FROM users
WHERE id = 1
ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash), email = VALUES(email);

-- Optionally: clear users role for id=1 or keep for backward compatibility
-- Uncomment below to set users.role = 'Admin' and keep the user row as is
-- UPDATE users SET role = 'Admin' WHERE id = 1;

-- If you prefer to remove admin from users table entirely, use the line below (be careful):
-- DELETE FROM users WHERE id = 1;
