<?php
// Module 6: repository discussions and threaded comments.

const DISCUSSION_CATEGORIES = [
    'GENERAL' => 'General',
    'Q_AND_A' => 'Q&A',
    'IDEAS' => 'Ideas',
    'ANNOUNCEMENTS' => 'Announcements',
];
const DISCUSSION_TITLE_MAX = 200;
const DISCUSSION_BODY_MAX = 10000;

function accessible_discussion(int $discussionId, int $userId): array
{
    $discussion = db_one(
        'SELECT d.*, u.username FROM discussions d JOIN users u ON u.user_id = d.author_id
         WHERE d.discussion_id = ?',
        [$discussionId]
    );
    if (!$discussion) {
        abort_page(404, 'Discussion not found.');
    }
    $repo = accessible_repository($discussion['repo_id'], $userId);
    return ['discussion' => $discussion, 'repository' => $repo];
}

// Same rule as assignments: sample accounts write only to demo repositories, real accounts only to real ones.
function can_participate(array $viewer, array $repo): bool
{
    if ($repo['is_demo']) {
        return (bool) $viewer['is_demo'] && app_config()['demo_enabled'];
    }
    return !$viewer['is_demo'];
}

// Maintainers (repository or assignment managers in the organization) can lock a discussion.
function can_moderate(array $viewer, array $repo): bool
{
    return can_participate($viewer, $repo)
        && (has_org_permission($viewer['user_id'], $repo['org_id'], 'REPO_CREATE')
            || has_org_permission($viewer['user_id'], $repo['org_id'], 'ISSUE_ASSIGN'));
}

function require_text(string $value, int $max, string $label): string
{
    if ($value === '') {
        throw new DomainException($label . ' cannot be empty.');
    }
    if (mb_strlen($value) > $max) {
        throw new DomainException($label . ' can have at most ' . $max . ' characters.');
    }
    return $value;
}

function create_discussion(array $repo, array $viewer, string $title, string $body, string $category): int
{
    require_text($title, DISCUSSION_TITLE_MAX, 'The title');
    require_text($body, DISCUSSION_BODY_MAX, 'The description');
    if (!array_key_exists($category, DISCUSSION_CATEGORIES)) {
        throw new DomainException('Choose a category.');
    }

    // The discussion, the author's watch, the notifications and the log succeed or fail together.
    db()->begin_transaction();
    try {
        db_run('INSERT INTO discussions (repo_id, author_id, title, body, category) VALUES (?, ?, ?, ?, ?)',
            [$repo['repo_id'], $viewer['user_id'], $title, $body, $category]);
        $discussionId = db()->insert_id;
        watch_target($viewer['user_id'], 'DISCUSSION', $discussionId);
        notify_watchers('REPO', $repo['repo_id'], $viewer['user_id'], 'NEW_DISCUSSION',
            $viewer['username'] . ' started "' . $title . '" in ' . $repo['name'], 'DISCUSSION', $discussionId);
        log_activity($viewer['user_id'], 'DISCUSSION_CREATED', 'DISCUSSION', $discussionId,
            'Started "' . $title . '" in ' . $repo['name']);
        db()->commit();
    } catch (Throwable $error) {
        db()->rollback();
        throw $error;
    }
    return $discussionId;
}

function add_comment(array $discussion, array $viewer, string $body, ?int $parentId): int
{
    require_text($body, DISCUSSION_BODY_MAX, 'The comment');
    $discussionId = $discussion['discussion_id'];

    db()->begin_transaction();
    try {
        // Lock the discussion row so a new comment and a lock cannot cross each other.
        $current = db_one('SELECT title, is_locked FROM discussions WHERE discussion_id = ? FOR UPDATE', [$discussionId]);
        if (!$current) {
            throw new DomainException('This discussion no longer exists.');
        }
        if ($current['is_locked']) {
            throw new DomainException('This discussion is locked. New comments are not allowed.');
        }
        // A reply must stay in the same thread as its parent comment.
        if ($parentId !== null) {
            $parent = db_one('SELECT discussion_id FROM comments WHERE comment_id = ?', [$parentId]);
            if (!$parent || $parent['discussion_id'] !== $discussionId) {
                throw new DomainException('You can only reply to a comment in this discussion.');
            }
        }
        db_run('INSERT INTO comments (author_id, discussion_id, parent_comment_id, body) VALUES (?, ?, ?, ?)',
            [$viewer['user_id'], $discussionId, $parentId, $body]);
        $commentId = db()->insert_id;
        watch_target($viewer['user_id'], 'DISCUSSION', $discussionId);
        notify_watchers('DISCUSSION', $discussionId, $viewer['user_id'], $parentId ? 'NEW_REPLY' : 'NEW_COMMENT',
            $viewer['username'] . ($parentId ? ' replied in "' : ' commented on "') . $current['title'] . '"');
        log_activity($viewer['user_id'], 'COMMENT_POSTED', 'DISCUSSION', $discussionId,
            'Comment #' . $commentId . ' on "' . $current['title'] . '"');
        db()->commit();
    } catch (Throwable $error) {
        db()->rollback();
        throw $error;
    }
    return $commentId;
}

function set_discussion_lock(array $discussion, array $viewer, bool $locked): void
{
    $discussionId = $discussion['discussion_id'];
    db()->begin_transaction();
    try {
        db_run('UPDATE discussions SET is_locked = ? WHERE discussion_id = ?', [(int) $locked, $discussionId]);
        notify_watchers('DISCUSSION', $discussionId, $viewer['user_id'], $locked ? 'DISCUSSION_LOCKED' : 'DISCUSSION_UNLOCKED',
            '"' . $discussion['title'] . '" was ' . ($locked ? 'locked' : 'unlocked') . ' by ' . $viewer['username']);
        log_activity($viewer['user_id'], $locked ? 'DISCUSSION_LOCKED' : 'DISCUSSION_UNLOCKED', 'DISCUSSION',
            $discussionId, ($locked ? 'Locked "' : 'Unlocked "') . $discussion['title'] . '"');
        db()->commit();
    } catch (Throwable $error) {
        db()->rollback();
        throw $error;
    }
}
