-- Apply once to a Phase 1 database. New installs already have this column.
ALTER TABLE assignments
    ADD COLUMN linked_pr_id INT NULL,
    ADD CONSTRAINT uq_assignment_pr UNIQUE (linked_pr_id),
    ADD CONSTRAINT fk_asg_pull FOREIGN KEY (linked_pr_id) REFERENCES pull_requests(pr_id) ON DELETE SET NULL;
