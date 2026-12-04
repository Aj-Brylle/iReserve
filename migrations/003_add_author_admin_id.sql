yes-- Migration: add author_admin_id column to announcements if it doesn't exist

ALTER TABLE announcements
ADD COLUMN IF NOT EXISTS author_admin_id INT NULL;

-- Optionally add foreign key (commented out in case DB doesn't support IF NOT EXISTS for FK)
-- ALTER TABLE announcements ADD CONSTRAINT fk_ann_admin FOREIGN KEY (author_admin_id) REFERENCES admins(id) ON DELETE SET NULL;
