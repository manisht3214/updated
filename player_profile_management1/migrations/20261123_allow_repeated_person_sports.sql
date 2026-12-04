ALTER TABLE person_sports
    ADD INDEX IF NOT EXISTS idx_person_sports_person_id (person_id);

ALTER TABLE person_sports
    DROP INDEX IF EXISTS unique_person_sport_role;
