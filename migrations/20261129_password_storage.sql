-- Review against a backup of the deployed schema before applying.
-- The original complete database schema was not included in this repository.
ALTER TABLE users MODIFY password VARCHAR(255) NOT NULL;
