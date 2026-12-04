-- Update admin password hash to a freshly generated bcrypt for 'admin123'
UPDATE admins SET password_hash = '$2y$12$UXPfQ9kqLrS79BTDYYm5geSArY9TnLkhe.B8R7A7..IE6W05TWlk.' WHERE email = 'admin@gmail.com';
