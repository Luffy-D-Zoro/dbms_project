-- Phase 1 adaptation of ../oss_platform/schema.sql. Load into a fresh database.
-- See projectContext.md for the ER mapping and changes.

-- 1. USERS & ACCESS CONTROL
CREATE TABLE IF NOT EXISTS users (
    user_id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(120) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    status ENUM('ACTIVE', 'SUSPENDED', 'INACTIVE') DEFAULT 'ACTIVE',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    github_user_id BIGINT UNSIGNED NULL UNIQUE,
    github_username VARCHAR(100),
    is_demo BOOLEAN NOT NULL DEFAULT FALSE,
    last_login TIMESTAMP NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS profiles (
    profile_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL UNIQUE,
    full_name VARCHAR(100) NOT NULL,
    bio TEXT,
    avatar_url VARCHAR(255) DEFAULT '',
    location VARCHAR(100),
    website VARCHAR(255),
    CONSTRAINT fk_profiles_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS roles (
    role_id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(50) NOT NULL UNIQUE,
    description VARCHAR(255)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS permissions (
    permission_id INT AUTO_INCREMENT PRIMARY KEY,
    code VARCHAR(80) NOT NULL UNIQUE,
    description VARCHAR(255)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS user_roles (
    user_id INT NOT NULL,
    role_id INT NOT NULL,
    PRIMARY KEY (user_id, role_id),
    CONSTRAINT fk_ur_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    CONSTRAINT fk_ur_role FOREIGN KEY (role_id) REFERENCES roles(role_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS role_permissions (
    role_id INT NOT NULL,
    permission_id INT NOT NULL,
    PRIMARY KEY (role_id, permission_id),
    CONSTRAINT fk_rp_role FOREIGN KEY (role_id) REFERENCES roles(role_id) ON DELETE CASCADE,
    CONSTRAINT fk_rp_perm FOREIGN KEY (permission_id) REFERENCES permissions(permission_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 2. ORGANIZATIONS & TEAMS
CREATE TABLE IF NOT EXISTS organizations (
    org_id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE,
    description TEXT,
    website VARCHAR(255),
    created_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_org_creator FOREIGN KEY (created_by) REFERENCES users(user_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS teams (
    team_id INT AUTO_INCREMENT PRIMARY KEY,
    org_id INT NOT NULL,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_org_team (org_id, name),
    CONSTRAINT fk_teams_org FOREIGN KEY (org_id) REFERENCES organizations(org_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS memberships (
    membership_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    org_id INT NOT NULL,
    role_id INT NOT NULL,
    status ENUM('ACTIVE', 'INVITED', 'REMOVED') DEFAULT 'ACTIVE',
    joined_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_user_org (user_id, org_id),
    CONSTRAINT fk_mem_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    CONSTRAINT fk_mem_org FOREIGN KEY (org_id) REFERENCES organizations(org_id) ON DELETE CASCADE,
    CONSTRAINT fk_mem_role FOREIGN KEY (role_id) REFERENCES roles(role_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS team_members (
    team_id INT NOT NULL,
    user_id INT NOT NULL,
    team_role ENUM('LEAD', 'MEMBER') DEFAULT 'MEMBER',
    added_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (team_id, user_id),
    CONSTRAINT fk_tm_team FOREIGN KEY (team_id) REFERENCES teams(team_id) ON DELETE CASCADE,
    CONSTRAINT fk_tm_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 3. PROJECTS, REPOSITORIES & ISSUES
CREATE TABLE IF NOT EXISTS projects (
    project_id INT AUTO_INCREMENT PRIMARY KEY,
    org_id INT NOT NULL,
    team_id INT NULL,
    name VARCHAR(100) NOT NULL,
    description TEXT,
    status ENUM('ACTIVE', 'ARCHIVED', 'PLANNING') DEFAULT 'ACTIVE',
    visibility ENUM('PUBLIC', 'PRIVATE') DEFAULT 'PUBLIC',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_proj_org FOREIGN KEY (org_id) REFERENCES organizations(org_id) ON DELETE CASCADE,
    CONSTRAINT fk_proj_team FOREIGN KEY (team_id) REFERENCES teams(team_id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS repositories (
    repo_id INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT NOT NULL,
    name VARCHAR(100) NOT NULL,
    url VARCHAR(255),
    default_branch VARCHAR(255),
    github_repo_id BIGINT UNSIGNED NULL UNIQUE,
    github_owner_id BIGINT UNSIGNED,
    github_full_name VARCHAR(255),
    description TEXT,
    is_demo BOOLEAN NOT NULL DEFAULT FALSE,
    last_synced_at DATETIME NULL,
    sync_limited BOOLEAN NOT NULL DEFAULT FALSE,
    visibility ENUM('PUBLIC', 'PRIVATE') DEFAULT 'PUBLIC',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_proj_repo (project_id, name),
    CONSTRAINT fk_repo_proj FOREIGN KEY (project_id) REFERENCES projects(project_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS milestones (
    milestone_id INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT NOT NULL,
    title VARCHAR(100) NOT NULL,
    description TEXT,
    due_date DATE NULL,
    state ENUM('OPEN', 'CLOSED') DEFAULT 'OPEN',
    CONSTRAINT fk_mile_proj FOREIGN KEY (project_id) REFERENCES projects(project_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS issues (
    issue_id INT AUTO_INCREMENT PRIMARY KEY,
    repo_id INT NOT NULL,
    milestone_id INT NULL,
    reporter_id INT NULL,
    github_issue_id BIGINT UNSIGNED NULL,
    github_number INT UNSIGNED,
    github_author_id BIGINT UNSIGNED,
    github_author_login VARCHAR(100),
    github_updated_at DATETIME,
    github_assignees_synced BOOLEAN NOT NULL DEFAULT FALSE,
    UNIQUE KEY uq_repo_issue_number (repo_id, github_number),
    UNIQUE KEY uq_repo_github_issue (repo_id, github_issue_id),
    title VARCHAR(512) NOT NULL,
    body MEDIUMTEXT,
    status ENUM('OPEN', 'IN_PROGRESS', 'CLOSED') DEFAULT 'OPEN',
    priority ENUM('LOW', 'MEDIUM', 'HIGH', 'CRITICAL') DEFAULT 'MEDIUM',
    created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    closed_at DATETIME NULL,
    CONSTRAINT fk_iss_repo FOREIGN KEY (repo_id) REFERENCES repositories(repo_id) ON DELETE CASCADE,
    CONSTRAINT fk_iss_mile FOREIGN KEY (milestone_id) REFERENCES milestones(milestone_id) ON DELETE SET NULL,
    CONSTRAINT fk_iss_rep FOREIGN KEY (reporter_id) REFERENCES users(user_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS issue_github_assignees (
    issue_id INT NOT NULL,
    github_user_id BIGINT UNSIGNED NOT NULL,
    github_login VARCHAR(100) NOT NULL,
    PRIMARY KEY (issue_id, github_user_id),
    CONSTRAINT fk_iga_issue FOREIGN KEY (issue_id) REFERENCES issues(issue_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS labels (
    label_id INT AUTO_INCREMENT PRIMARY KEY,
    project_id INT NOT NULL,
    name VARCHAR(50) NOT NULL,
    color VARCHAR(7) DEFAULT '#0d6efd',
    UNIQUE KEY uq_proj_label (project_id, name),
    CONSTRAINT fk_lbl_proj FOREIGN KEY (project_id) REFERENCES projects(project_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS issue_labels (
    issue_id INT NOT NULL,
    label_id INT NOT NULL,
    PRIMARY KEY (issue_id, label_id),
    CONSTRAINT fk_il_issue FOREIGN KEY (issue_id) REFERENCES issues(issue_id) ON DELETE CASCADE,
    CONSTRAINT fk_il_label FOREIGN KEY (label_id) REFERENCES labels(label_id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 4. BRANCHES, ASSIGNMENTS, PULL REQUESTS & CONTRIBUTIONS
CREATE TABLE IF NOT EXISTS branches (
    branch_id INT AUTO_INCREMENT PRIMARY KEY,
    repo_id INT NOT NULL,
    name VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
    created_by INT NULL,
    is_protected BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP NULL DEFAULT NULL,
    UNIQUE KEY uq_repo_branch (repo_id, name),
    CONSTRAINT fk_br_repo FOREIGN KEY (repo_id) REFERENCES repositories(repo_id) ON DELETE CASCADE,
    CONSTRAINT fk_br_user FOREIGN KEY (created_by) REFERENCES users(user_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS pull_requests (
    pr_id INT AUTO_INCREMENT PRIMARY KEY,
    repo_id INT NOT NULL,
    author_id INT NULL,
    source_branch_id INT NULL,
    target_branch_id INT NULL,
    github_pr_id BIGINT UNSIGNED NULL,
    github_number INT UNSIGNED,
    github_author_id BIGINT UNSIGNED,
    github_author_login VARCHAR(100),
    github_updated_at DATETIME,
    head_ref VARCHAR(255),
    base_ref VARCHAR(255),
    UNIQUE KEY uq_repo_pr_number (repo_id, github_number),
    UNIQUE KEY uq_repo_github_pr (repo_id, github_pr_id),
    title VARCHAR(512) NOT NULL,
    description MEDIUMTEXT,
    status ENUM('OPEN', 'APPROVED', 'MERGED', 'CLOSED') DEFAULT 'OPEN',
    created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
    merged_at DATETIME NULL,
    reviews_synced_at DATETIME NULL,
    reviews_limited BOOLEAN NOT NULL DEFAULT FALSE,
    CONSTRAINT fk_pr_repo FOREIGN KEY (repo_id) REFERENCES repositories(repo_id) ON DELETE CASCADE,
    CONSTRAINT fk_pr_author FOREIGN KEY (author_id) REFERENCES users(user_id) ON DELETE RESTRICT,
    CONSTRAINT fk_pr_src FOREIGN KEY (source_branch_id) REFERENCES branches(branch_id) ON DELETE RESTRICT,
    CONSTRAINT fk_pr_tgt FOREIGN KEY (target_branch_id) REFERENCES branches(branch_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS assignments (
    assignment_id INT AUTO_INCREMENT PRIMARY KEY,
    issue_id INT NOT NULL,
    user_id INT NOT NULL,
    assigned_by INT NOT NULL,
    status ENUM('ASSIGNED', 'COMPLETED', 'UNASSIGNED') DEFAULT 'ASSIGNED',
    assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    due_date DATE NULL,
    linked_pr_id INT NULL,
    CONSTRAINT uq_assignment_pr UNIQUE (linked_pr_id),
    CONSTRAINT fk_asg_pull FOREIGN KEY (linked_pr_id) REFERENCES pull_requests(pr_id) ON DELETE SET NULL,
    KEY idx_assignment_issue_status (issue_id, status),
    CONSTRAINT fk_asg_issue FOREIGN KEY (issue_id) REFERENCES issues(issue_id) ON DELETE CASCADE,
    CONSTRAINT fk_asg_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    CONSTRAINT fk_asg_by FOREIGN KEY (assigned_by) REFERENCES users(user_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Pending and rejected requests have no assignment. Approval creates one.
CREATE TABLE IF NOT EXISTS assignment_requests (
    request_id INT AUTO_INCREMENT PRIMARY KEY,
    issue_id INT NOT NULL,
    user_id INT NOT NULL,
    status ENUM('PENDING', 'APPROVED', 'REJECTED') NOT NULL DEFAULT 'PENDING',
    requested_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_by INT NULL,
    reviewed_at DATETIME NULL,
    assignment_id INT NULL UNIQUE,
    UNIQUE KEY uq_issue_requester (issue_id, user_id),
    KEY idx_issue_request_status (issue_id, status),
    CONSTRAINT fk_req_issue FOREIGN KEY (issue_id) REFERENCES issues(issue_id) ON DELETE CASCADE,
    CONSTRAINT fk_req_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    CONSTRAINT fk_req_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(user_id) ON DELETE RESTRICT,
    CONSTRAINT fk_req_assignment FOREIGN KEY (assignment_id) REFERENCES assignments(assignment_id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS pr_issue_relations (
    pr_id INT NOT NULL,
    issue_id INT NOT NULL,
    relation_type ENUM('FIXES', 'CLOSES', 'REFERENCES') DEFAULT 'FIXES',
    PRIMARY KEY (pr_id, issue_id),
    CONSTRAINT fk_pir_pr FOREIGN KEY (pr_id) REFERENCES pull_requests(pr_id) ON DELETE CASCADE,
    CONSTRAINT fk_pir_issue FOREIGN KEY (issue_id) REFERENCES issues(issue_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS contributions (
    contribution_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    repo_id INT NOT NULL,
    pr_id INT NULL,
    type ENUM('PR_MERGED', 'ISSUE_RESOLVED', 'CODE_REVIEW', 'DOCUMENTATION') NOT NULL,
    description VARCHAR(255),
    points INT DEFAULT 10,
    contributed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_con_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE,
    CONSTRAINT fk_con_repo FOREIGN KEY (repo_id) REFERENCES repositories(repo_id) ON DELETE CASCADE,
    CONSTRAINT fk_con_pr FOREIGN KEY (pr_id) REFERENCES pull_requests(pr_id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- 5. COMMITS, REVIEWS & APPROVALS
CREATE TABLE IF NOT EXISTS commits (
    commit_id INT AUTO_INCREMENT PRIMARY KEY,
    branch_id INT NOT NULL,
    pr_id INT NULL,
    author_id INT NULL,
    commit_hash VARCHAR(40) NOT NULL,
    message MEDIUMTEXT NOT NULL,
    committed_at TIMESTAMP NULL DEFAULT NULL,
    github_author_login VARCHAR(100) NULL,
    author_name VARCHAR(255) NULL,
    UNIQUE KEY uq_branch_commit (branch_id, commit_hash),
    CONSTRAINT fk_com_branch FOREIGN KEY (branch_id) REFERENCES branches(branch_id) ON DELETE CASCADE,
    CONSTRAINT fk_com_pr FOREIGN KEY (pr_id) REFERENCES pull_requests(pr_id) ON DELETE SET NULL,
    CONSTRAINT fk_com_author FOREIGN KEY (author_id) REFERENCES users(user_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reviews (
    review_id INT AUTO_INCREMENT PRIMARY KEY,
    pr_id INT NOT NULL,
    reviewer_id INT NULL,
    state ENUM('COMMENTED', 'CHANGES_REQUESTED', 'APPROVED', 'DISMISSED', 'PENDING') NOT NULL,
    body MEDIUMTEXT,
    submitted_at TIMESTAMP NULL DEFAULT NULL,
    github_review_id BIGINT UNSIGNED NULL,
    github_reviewer_id BIGINT UNSIGNED NULL,
    github_reviewer_login VARCHAR(100) NULL,
    UNIQUE KEY uq_pr_github_review (pr_id, github_review_id),
    CONSTRAINT fk_rev_pr FOREIGN KEY (pr_id) REFERENCES pull_requests(pr_id) ON DELETE CASCADE,
    CONSTRAINT fk_rev_user FOREIGN KEY (reviewer_id) REFERENCES users(user_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS approvals (
    approval_id INT AUTO_INCREMENT PRIMARY KEY,
    pr_id INT NOT NULL,
    reviewer_id INT NOT NULL,
    review_id INT NULL,
    approved_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_app_pr FOREIGN KEY (pr_id) REFERENCES pull_requests(pr_id) ON DELETE CASCADE,
    CONSTRAINT fk_app_user FOREIGN KEY (reviewer_id) REFERENCES users(user_id) ON DELETE RESTRICT,
    CONSTRAINT fk_app_rev FOREIGN KEY (review_id) REFERENCES reviews(review_id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS review_comments (
    review_comment_id INT AUTO_INCREMENT PRIMARY KEY,
    review_id INT NOT NULL,
    commit_id INT NULL,
    file_path VARCHAR(1024) NOT NULL,
    line_number INT NULL,
    comment_text MEDIUMTEXT NOT NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    github_comment_id BIGINT UNSIGNED NULL UNIQUE,
    github_author_login VARCHAR(100) NULL,
    CONSTRAINT fk_rc_rev FOREIGN KEY (review_id) REFERENCES reviews(review_id) ON DELETE CASCADE,
    CONSTRAINT fk_rc_com FOREIGN KEY (commit_id) REFERENCES commits(commit_id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- 6. DISCUSSIONS, COMMENTS, SUBSCRIPTIONS, NOTIFICATIONS & AUDIT LOGS
CREATE TABLE IF NOT EXISTS discussions (
    discussion_id INT AUTO_INCREMENT PRIMARY KEY,
    repo_id INT NOT NULL,
    author_id INT NOT NULL,
    title VARCHAR(200) NOT NULL,
    body TEXT NOT NULL,
    category ENUM('GENERAL', 'Q_AND_A', 'IDEAS', 'ANNOUNCEMENTS') DEFAULT 'GENERAL',
    is_locked BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_disc_repo FOREIGN KEY (repo_id) REFERENCES repositories(repo_id) ON DELETE CASCADE,
    CONSTRAINT fk_disc_author FOREIGN KEY (author_id) REFERENCES users(user_id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS comments (
    comment_id INT AUTO_INCREMENT PRIMARY KEY,
    author_id INT NOT NULL,
    discussion_id INT NULL,
    issue_id INT NULL,
    pr_id INT NULL,
    parent_comment_id INT NULL,
    body TEXT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_cmt_author FOREIGN KEY (author_id) REFERENCES users(user_id) ON DELETE RESTRICT,
    CONSTRAINT fk_cmt_disc FOREIGN KEY (discussion_id) REFERENCES discussions(discussion_id) ON DELETE CASCADE,
    CONSTRAINT fk_cmt_issue FOREIGN KEY (issue_id) REFERENCES issues(issue_id) ON DELETE CASCADE,
    CONSTRAINT fk_cmt_pr FOREIGN KEY (pr_id) REFERENCES pull_requests(pr_id) ON DELETE CASCADE,
    CONSTRAINT fk_cmt_parent FOREIGN KEY (parent_comment_id) REFERENCES comments(comment_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS subscriptions (
    subscription_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    target_type ENUM('REPO', 'ISSUE', 'PR', 'DISCUSSION') NOT NULL,
    target_id INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_sub (user_id, target_type, target_id),
    CONSTRAINT fk_sub_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS notifications (
    notification_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    type VARCHAR(50) NOT NULL,
    message VARCHAR(255) NOT NULL,
    target_type VARCHAR(30),
    target_id INT,
    is_read BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_not_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS activity_logs (
    log_id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    action VARCHAR(80) NOT NULL,
    entity_type VARCHAR(50) NOT NULL,
    entity_id INT NOT NULL,
    details VARCHAR(255),
    ip_address VARCHAR(45),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_log_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Foundation role catalog. Permissions are applied through memberships.
INSERT INTO roles (name, description) VALUES
('Admin', 'Organization administrator'),
('Maintainer', 'Project and repository maintainer'),
('Contributor', 'Organization contributor')
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT INTO permissions (code, description) VALUES
('ORG_MANAGE', 'Manage the local organization'),
('REPO_CREATE', 'Create projects, import repositories and synchronize GitHub'),
('ISSUE_ASSIGN', 'Decide local assignment requests'),
('PR_MERGE', 'Reserved for future local review permissions'),
('CONTRIBUTE', 'Participate in local coordination')
ON DUPLICATE KEY UPDATE code = VALUES(code);

INSERT INTO role_permissions (role_id, permission_id)
SELECT role_id, permission_id FROM roles CROSS JOIN permissions
WHERE (name = 'Admin' AND code IN ('ORG_MANAGE', 'REPO_CREATE', 'ISSUE_ASSIGN', 'PR_MERGE', 'CONTRIBUTE'))
   OR (name = 'Maintainer' AND code IN ('REPO_CREATE', 'ISSUE_ASSIGN', 'PR_MERGE', 'CONTRIBUTE'))
   OR (name = 'Contributor' AND code = 'CONTRIBUTE')
ON DUPLICATE KEY UPDATE role_id = VALUES(role_id);
