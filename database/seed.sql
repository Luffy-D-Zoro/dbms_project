-- Offline demonstration only. Load once into a separate database after schema.sql.
START TRANSACTION;

INSERT INTO users (username, email, password_hash, is_demo) VALUES
('demo_maintainer', 'maintainer@example.test', '$2y$12$N0BOSTVwT1kRPjQIOAlNPOqmI0rKn9WhQU97.pdLm2cULYHORumve', TRUE),
('demo_contributor', 'contributor@example.test', '$2y$12$N0BOSTVwT1kRPjQIOAlNPOqmI0rKn9WhQU97.pdLm2cULYHORumve', TRUE),
('demo_editor', 'editor@example.test', '$2y$12$N0BOSTVwT1kRPjQIOAlNPOqmI0rKn9WhQU97.pdLm2cULYHORumve', TRUE);

SELECT user_id INTO @maintainer FROM users WHERE email = 'maintainer@example.test';
SELECT user_id INTO @contributor FROM users WHERE email = 'contributor@example.test';
SELECT user_id INTO @editor FROM users WHERE email = 'editor@example.test';

INSERT INTO organizations (name, description, created_by)
VALUES ('Campus Open Source (Demo)', 'An example community that maintains tools for student clubs.', @maintainer);
SET @org = LAST_INSERT_ID();
INSERT INTO memberships (org_id, user_id, role_id)
SELECT @org, @maintainer, role_id FROM roles WHERE name = 'Maintainer';

INSERT INTO projects (org_id, name, description, visibility) VALUES
(@org, 'Campus Event Tools (Demo)', 'Shared software for scheduling campus events and publishing an accessible calendar.', 'PUBLIC');
SET @project = LAST_INSERT_ID();

INSERT INTO repositories (project_id, name, default_branch, description, is_demo)
VALUES (@project, 'campus-calendar-demo', 'main', 'Fictional calendar repository for the offline assignment demo.', TRUE);
SET @repo = LAST_INSERT_ID();

INSERT INTO issues (repo_id, reporter_id, title, body) VALUES
(@repo, @maintainer, 'Add keyboard navigation to the calendar', 'Document the expected arrow-key behavior and preserve visible focus when the month changes.');
SET @keyboard = LAST_INSERT_ID();

INSERT INTO issues (repo_id, reporter_id, title, body) VALUES
(@repo, @maintainer, 'Document how clubs publish events', 'Add a short walkthrough of the calendar submission process to the contributor guide.');
SET @docs = LAST_INSERT_ID();

INSERT INTO issues (repo_id, reporter_id, title, body) VALUES
(@repo, @maintainer, 'Improve error text for invalid dates', 'Explain the expected date format when an event date cannot be read.');
SET @dates = LAST_INSERT_ID();

INSERT INTO issues (repo_id, reporter_id, title, body, status, closed_at) VALUES
(@repo, @maintainer, 'Fix the repeat-event preview', 'The preview now displays the correct date for weekly events.', 'CLOSED', UTC_TIMESTAMP());

INSERT INTO assignment_requests (issue_id, user_id) VALUES (@docs, @contributor);
INSERT INTO assignments (issue_id, user_id, assigned_by, due_date)
VALUES (@dates, @editor, @maintainer, UTC_DATE() - INTERVAL 2 DAY);
SET @assignment = LAST_INSERT_ID();

INSERT INTO assignment_requests (issue_id, user_id, status, reviewed_at, reviewed_by, assignment_id)
VALUES (@dates, @editor, 'APPROVED', UTC_TIMESTAMP(), @maintainer, @assignment);

INSERT INTO pull_requests (repo_id, author_id, title, head_ref, base_ref, status) VALUES
(@repo, @editor, 'Clarify invalid date messages', 'better-date-errors', 'main', 'OPEN'),
(@repo, @editor, 'Fix weekly event preview', 'weekly-preview', 'main', 'MERGED');
COMMIT;
