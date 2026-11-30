-- Apply once after 001. Existing rows keep their identifiers and relationships.
ALTER TABLE branches
    MODIFY name VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    MODIFY created_by INT NULL,
    MODIFY created_at TIMESTAMP NULL DEFAULT NULL;

ALTER TABLE commits
    MODIFY author_id INT NULL,
    MODIFY message MEDIUMTEXT NOT NULL,
    MODIFY committed_at TIMESTAMP NULL DEFAULT NULL,
    ADD COLUMN github_author_login VARCHAR(100) NULL,
    ADD COLUMN author_name VARCHAR(255) NULL,
    DROP INDEX commit_hash,
    ADD UNIQUE KEY uq_branch_commit (branch_id, commit_hash);

ALTER TABLE pull_requests
    ADD COLUMN reviews_synced_at DATETIME NULL,
    ADD COLUMN reviews_limited BOOLEAN NOT NULL DEFAULT FALSE;

ALTER TABLE reviews
    MODIFY reviewer_id INT NULL,
    MODIFY state ENUM('COMMENTED', 'CHANGES_REQUESTED', 'APPROVED', 'DISMISSED', 'PENDING') NOT NULL,
    MODIFY body MEDIUMTEXT NULL,
    MODIFY submitted_at TIMESTAMP NULL DEFAULT NULL,
    ADD COLUMN github_review_id BIGINT UNSIGNED NULL,
    ADD COLUMN github_reviewer_id BIGINT UNSIGNED NULL,
    ADD COLUMN github_reviewer_login VARCHAR(100) NULL,
    ADD UNIQUE KEY uq_pr_github_review (pr_id, github_review_id);

ALTER TABLE review_comments
    MODIFY file_path VARCHAR(1024) NOT NULL,
    MODIFY line_number INT NULL,
    MODIFY comment_text MEDIUMTEXT NOT NULL,
    MODIFY created_at TIMESTAMP NULL DEFAULT NULL,
    ADD COLUMN github_comment_id BIGINT UNSIGNED NULL UNIQUE,
    ADD COLUMN github_author_login VARCHAR(100) NULL;
