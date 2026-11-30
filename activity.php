<?php
// Module 6: activity logs, notifications and subscriptions (watch).
// Loaded by includes/bootstrap.php so every page can log actions and show the unread count.

const WATCH_TARGETS = ['REPO', 'ISSUE', 'PR', 'DISCUSSION'];

// Text columns are VARCHAR(255): cut long titles instead of failing the insert.
function short_text(string $value, int $length = 255): string
{
    return mb_strlen($value) > $length ? mb_substr($value, 0, $length - 1) . '…' : $value;
}

function client_ip(): ?string
{
    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
    return filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null;
}

// activity_logs is append-only: rows are inserted here and never updated.
function log_activity(?int $userId, string $action, string $entityType, int $entityId, string $details = ''): void
{
    db_run(
        'INSERT INTO activity_logs (user_id, action, entity_type, entity_id, details, ip_address)
         VALUES (?, ?, ?, ?, ?, ?)',
        [$userId, $action, $entityType, $entityId, short_text($details), client_ip()]
    );
}

function notify_user(int $userId, string $type, string $message, ?string $targetType = null, ?int $targetId = null): void
{
    db_run(
        'INSERT INTO notifications (user_id, type, message, target_type, target_id) VALUES (?, ?, ?, ?, ?)',
        [$userId, $type, short_text($message), $targetType, $targetId]
    );
}

// One INSERT ... SELECT: every watcher of the target gets a row, except the person who acted.
// The notification links to the watched target unless another link target is given
// (for example, repository watchers are sent to the new discussion).
function notify_watchers(string $watchType, int $watchId, int $actorId, string $type, string $message,
    ?string $linkType = null, ?int $linkId = null): int
{
    db_run(
        'INSERT INTO notifications (user_id, type, message, target_type, target_id)
         SELECT user_id, ?, ?, ?, ? FROM subscriptions
         WHERE target_type = ? AND target_id = ? AND user_id <> ?',
        [$type, short_text($message), $linkType ?? $watchType, $linkId ?? $watchId, $watchType, $watchId, $actorId]
    );
    return db()->affected_rows;
}

// Notify every active member of an organization whose role has the given permission.
function notify_org_permission(int $orgId, string $permission, int $actorId, string $type, string $message,
    string $targetType, int $targetId): void
{
    db_run(
        "INSERT INTO notifications (user_id, type, message, target_type, target_id)
         SELECT DISTINCT m.user_id, ?, ?, ?, ? FROM memberships m
         JOIN role_permissions rp ON rp.role_id = m.role_id
         JOIN permissions p ON p.permission_id = rp.permission_id
         WHERE m.org_id = ? AND m.status = 'ACTIVE' AND p.code = ? AND m.user_id <> ?",
        [$type, short_text($message), $targetType, $targetId, $orgId, $permission, $actorId]
    );
}

function unread_notification_count(int $userId): int
{
    return (int) db_one('SELECT COUNT(*) AS total FROM notifications WHERE user_id = ? AND is_read = FALSE', [$userId])['total'];
}

function is_watching(int $userId, string $targetType, int $targetId): bool
{
    return db_one('SELECT 1 FROM subscriptions WHERE user_id = ? AND target_type = ? AND target_id = ?',
        [$userId, $targetType, $targetId]) !== null;
}

// The UNIQUE (user_id, target_type, target_id) key makes a second watch a no-op.
// ON DUPLICATE KEY skips only that duplicate; INSERT IGNORE would also hide other errors.
function watch_target(int $userId, string $targetType, int $targetId): void
{
    if (!in_array($targetType, WATCH_TARGETS, true)) {
        throw new InvalidArgumentException('Unknown watch target.');
    }
    db_run('INSERT INTO subscriptions (user_id, target_type, target_id) VALUES (?, ?, ?)
            ON DUPLICATE KEY UPDATE subscription_id = subscription_id',
        [$userId, $targetType, $targetId]);
}

function unwatch_target(int $userId, string $targetType, int $targetId): void
{
    db_run('DELETE FROM subscriptions WHERE user_id = ? AND target_type = ? AND target_id = ?',
        [$userId, $targetType, $targetId]);
}

// Where a notification or log entry points to. The target is polymorphic, so the page decides the link.
function target_link(?string $targetType, ?int $targetId): ?string
{
    if ($targetId === null) {
        return null;
    }
    return match ($targetType) {
        'DISCUSSION' => '/modules/discussions/view.php?id=' . $targetId,
        'REPO' => '/modules/repositories/view.php?id=' . $targetId,
        'ISSUE' => '/modules/repositories/issue.php?id=' . $targetId,
        default => null,
    };
}
