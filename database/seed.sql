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
SELECT @org, @maintainer, role_id FROM roles WHERE name = 'Admin';
INSERT INTO memberships (org_id, user_id, role_id)
SELECT @org, @editor, role_id FROM roles WHERE name = 'Contributor';
INSERT INTO teams (org_id, name, description) VALUES (@org, 'Calendar maintainers', 'Coordinate campus calendar releases.');
INSERT INTO team_members (team_id, user_id, team_role) VALUES (LAST_INSERT_ID(), @maintainer, 'LEAD');
INSERT INTO profiles (user_id, full_name, bio) VALUES
(@maintainer, 'Demo Maintainer', 'Coordinates campus calendar work.'),
(@contributor, 'Demo Contributor', 'Works on keyboard navigation and documentation.');


INSERT INTO projects (org_id, name, description, visibility) VALUES
(@org, 'Campus Event Tools (Demo)', 'Shared software for scheduling campus events and publishing an accessible calendar.', 'PUBLIC');
SET @project = LAST_INSERT_ID();
INSERT INTO milestones (project_id, title, due_date) VALUES (@project, 'Accessible calendar release', UTC_DATE() + INTERVAL 14 DAY);
SET @milestone = LAST_INSERT_ID();
INSERT INTO labels (project_id, name) VALUES (@project, 'accessibility');
SET @label = LAST_INSERT_ID();

INSERT INTO repositories (project_id, name, default_branch, description, is_demo)
VALUES (@project, 'campus-calendar-demo', 'main', 'Fictional calendar repository for the offline assignment demo.', TRUE);
SET @repo = LAST_INSERT_ID();

INSERT INTO issues (repo_id, reporter_id, title, body) VALUES
(@repo, @maintainer, 'Add keyboard navigation to the calendar', 'Document the expected arrow-key behavior and preserve visible focus when the month changes.');
SET @keyboard = LAST_INSERT_ID();
UPDATE issues SET milestone_id = @milestone WHERE issue_id = @keyboard;
INSERT INTO issue_labels (issue_id, label_id) VALUES (@keyboard, @label);

INSERT INTO issues (repo_id, reporter_id, title, body) VALUES
(@repo, @maintainer, 'Document how clubs publish events', 'Add a short walkthrough of the calendar submission process to the contributor guide.');
SET @docs = LAST_INSERT_ID();

INSERT INTO issues (repo_id, reporter_id, title, body) VALUES
(@repo, @maintainer, 'Improve error text for invalid dates', 'Explain the expected date format when an event date cannot be read.');
SET @dates = LAST_INSERT_ID();

INSERT INTO issues (repo_id, reporter_id, title, body, status, closed_at) VALUES
(@repo, @maintainer, 'Fix the repeat-event preview', 'The preview now displays the correct date for weekly events.', 'CLOSED', UTC_TIMESTAMP());

SET @preview = LAST_INSERT_ID();

INSERT INTO assignment_requests (issue_id, user_id) VALUES (@docs, @contributor);
INSERT INTO assignments (issue_id, user_id, assigned_by, due_date)
VALUES (@dates, @editor, @maintainer, UTC_DATE() - INTERVAL 2 DAY);
SET @assignment = LAST_INSERT_ID();

INSERT INTO assignment_requests (issue_id, user_id, status, reviewed_at, reviewed_by, assignment_id)
VALUES (@dates, @editor, 'APPROVED', UTC_TIMESTAMP(), @maintainer, @assignment);

INSERT INTO branches (repo_id, name, is_protected) VALUES (@repo, 'main', TRUE);
SET @main = LAST_INSERT_ID();
INSERT INTO branches (repo_id, name, is_protected) VALUES (@repo, 'keyboard-navigation', FALSE);
SET @keyboard_branch = LAST_INSERT_ID();

INSERT INTO pull_requests (repo_id, author_id, github_number, title, head_ref, base_ref, status, source_branch_id, target_branch_id)
VALUES (@repo, @contributor, 101, 'Add keyboard navigation for calendar dates', 'keyboard-navigation', 'main', 'OPEN', @keyboard_branch, @main);
SET @keyboard_pr = LAST_INSERT_ID();
INSERT INTO pull_requests (repo_id, author_id, github_number, title, head_ref, base_ref, status)
VALUES (@repo, @editor, 102, 'Clarify invalid date messages', 'better-date-errors', 'main', 'OPEN');
SET @dates_pr = LAST_INSERT_ID();
UPDATE assignments SET linked_pr_id = @dates_pr WHERE assignment_id = @assignment;
INSERT INTO pr_issue_relations (pr_id, issue_id) VALUES (@dates_pr, @dates);

INSERT INTO pull_requests (repo_id, author_id, github_number, title, head_ref, base_ref, status, merged_at)
VALUES (@repo, @editor, 100, 'Fix weekly event preview', 'weekly-preview', 'main', 'MERGED', UTC_TIMESTAMP() - INTERVAL 1 DAY);
SET @preview_pr = LAST_INSERT_ID();
INSERT INTO assignments (issue_id, user_id, assigned_by, due_date, status, linked_pr_id)
VALUES (@preview, @editor, @maintainer, UTC_DATE(), 'COMPLETED', @preview_pr);
SET @completed = LAST_INSERT_ID();
INSERT INTO assignment_requests (issue_id, user_id, status, reviewed_by, reviewed_at, assignment_id)
VALUES (@preview, @editor, 'APPROVED', @maintainer, UTC_TIMESTAMP() - INTERVAL 2 DAY, @completed);
INSERT INTO pr_issue_relations (pr_id, issue_id) VALUES (@preview_pr, @preview);
INSERT INTO contributions (user_id, repo_id, pr_id, type, description)
VALUES (@editor, @repo, @preview_pr, 'PR_MERGED', 'Fixed the weekly event preview');

INSERT INTO commits (branch_id, author_id, pr_id, commit_hash, message, committed_at) VALUES
(@main, @editor, @preview_pr, '1111111111111111111111111111111111111111', 'Correct dates in the weekly preview', UTC_TIMESTAMP() - INTERVAL 1 DAY),
(@keyboard_branch, @contributor, @keyboard_pr, '2222222222222222222222222222222222222222', 'Move calendar focus with arrow keys', UTC_TIMESTAMP());
INSERT INTO reviews (pr_id, reviewer_id, state, body, submitted_at)
VALUES (@keyboard_pr, @maintainer, 'CHANGES_REQUESTED', 'Keep focus visible after changing months.', UTC_TIMESTAMP() - INTERVAL 1 DAY);
INSERT INTO reviews (pr_id, reviewer_id, state, body, submitted_at)
VALUES (@keyboard_pr, @maintainer, 'APPROVED', 'Keyboard and visible focus checks passed.', UTC_TIMESTAMP());
SET @review = LAST_INSERT_ID();
INSERT INTO review_comments (review_id, file_path, line_number, comment_text, github_author_login)
VALUES (@review, 'calendar.js', 42, 'Focus now stays visible after the month changes.', 'demo_maintainer');

INSERT INTO discussions (repo_id, author_id, title, body)
VALUES (@repo, @maintainer, 'Calendar release checklist', 'Please check keyboard navigation before the next release.');
INSERT INTO comments (author_id, discussion_id, body)
VALUES (@contributor, LAST_INSERT_ID(), 'I will cover month changes and visible focus.');

INSERT INTO notifications (user_id, type, message, target_type, target_id)
VALUES (@editor, 'ASSIGNMENT_DECISION', 'Your preview issue assignment was approved.', 'ISSUE', @preview);
COMMIT;
