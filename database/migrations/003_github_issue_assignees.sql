-- Apply after 002. The next issue sync fills the GitHub assignee snapshot.
ALTER TABLE issues ADD COLUMN github_assignees_synced BOOLEAN NOT NULL DEFAULT FALSE;

CREATE TABLE IF NOT EXISTS issue_github_assignees (
    issue_id INT NOT NULL,
    github_user_id BIGINT UNSIGNED NOT NULL,
    github_login VARCHAR(100) NOT NULL,
    PRIMARY KEY (issue_id, github_user_id),
    CONSTRAINT fk_iga_issue FOREIGN KEY (issue_id) REFERENCES issues(issue_id) ON DELETE CASCADE
) ENGINE=InnoDB;
