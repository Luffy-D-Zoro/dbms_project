<?php

function organization_role(int $userId, int $orgId): ?string
{
    $membership = db_one(
        "SELECT r.name FROM memberships m JOIN roles r ON r.role_id = m.role_id
         WHERE m.user_id = ? AND m.org_id = ? AND m.status = 'ACTIVE'",
        [$userId, $orgId]
    );
    return $membership['name'] ?? null;
}

function has_org_permission(int $userId, int $orgId, string $permission): bool
{
    return db_one(
        "SELECT 1 FROM memberships m
         JOIN role_permissions rp ON rp.role_id = m.role_id
         JOIN permissions p ON p.permission_id = rp.permission_id
         WHERE m.user_id = ? AND m.org_id = ? AND m.status = 'ACTIVE' AND p.code = ?",
        [$userId, $orgId, $permission]
    ) !== null;
}

function require_org_permission(int $userId, int $orgId, string $permission): void
{
    if (!has_org_permission($userId, $orgId, $permission)) {
        abort_page(403, 'Your role in this organization does not allow that action.');
    }
}

function accessible_project(int $projectId, int $userId): array
{
    $project = db_one(
        'SELECT p.*, o.name AS organization FROM projects p
         JOIN organizations o ON o.org_id = p.org_id WHERE p.project_id = ?',
        [$projectId]
    );
    if (!$project) {
        abort_page(404, 'Project not found.');
    }
    if ($project['visibility'] !== 'PUBLIC' && !organization_role($userId, $project['org_id'])) {
        abort_page(403, 'This is a private project.');
    }
    return $project;
}

function accessible_repository(int $repositoryId, int $userId): array
{
    $repo = db_one(
        'SELECT r.*, p.org_id, p.visibility AS project_visibility, p.name AS project_name
         FROM repositories r JOIN projects p ON p.project_id = r.project_id WHERE r.repo_id = ?',
        [$repositoryId]
    );
    if (!$repo || ($repo['is_demo'] && !app_config()['demo_enabled'])) {
        abort_page(404, 'Repository not found.');
    }
    if (($repo['visibility'] !== 'PUBLIC' || $repo['project_visibility'] !== 'PUBLIC')
        && !organization_role($userId, $repo['org_id'])) {
        abort_page(403, 'This repository belongs to a private workspace.');
    }
    return $repo;
}
