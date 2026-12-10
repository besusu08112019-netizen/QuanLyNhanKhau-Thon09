-- External party members do not need a resident link.
-- Probationary members do not yet have an official membership date.
ALTER TABLE party_members
    MODIFY COLUMN citizen_id BIGINT UNSIGNED NULL,
    MODIFY COLUMN official_party_date DATE NULL;
