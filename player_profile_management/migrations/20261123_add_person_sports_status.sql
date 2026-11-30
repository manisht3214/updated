ALTER TABLE person_sports
    ADD COLUMN is_active ENUM('Y', 'N') NOT NULL DEFAULT 'N' AFTER qualification;

UPDATE person_sports AS career
INNER JOIN (
    SELECT person_id, MAX(id) AS active_id
    FROM person_sports
    GROUP BY person_id
) AS latest ON latest.person_id = career.person_id
SET career.is_active = IF(career.id = latest.active_id, 'Y', 'N');
