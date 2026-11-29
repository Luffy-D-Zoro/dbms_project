<?php

function github_configured(): bool
{
    $config = app_config();
    return $config['github_client_id'] !== '' && $config['github_client_secret'] !== '';
}

// Both callers supply fixed GitHub hosts. Do not follow redirects with credentials.
function github_json(string $url, array $headers, ?array $form = null): array
{
    $curl = curl_init($url);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => true,
        CURLOPT_USERAGENT => 'OSS-Management-Platform',
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_TIMEOUT => 8,
    ]);
    if ($form !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, http_build_query($form));
    }
    $response = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $headerLength = curl_getinfo($curl, CURLINFO_HEADER_SIZE);
    if ($response === false) {
        throw new RuntimeException('GitHub could not be reached. Check your connection and try again.');
    }
    $responseHeaders = substr($response, 0, $headerLength);
    if ($status === 429 || ($status === 403 && preg_match('/^(retry-after:|x-ratelimit-remaining:\s*0\s*$)/mi', $responseHeaders))) {
        throw new RuntimeException('GitHub rate limit reached. Wait and try again.', 429);
    }
    if ($status < 200 || $status >= 300) {
        $message = match ($status) {
            401 => 'GitHub rejected the session token. Reconnect your GitHub account.',
            403 => 'GitHub denied access.',
            404 => 'GitHub could not find the requested resource.',
            301, 302, 307, 308 => 'GitHub redirected the request. Try the current repository URL or synchronize again.',
            default => 'GitHub returned HTTP ' . $status . '. Try again later.',
        };
        throw new RuntimeException($message, $status);
    }
    $data = json_decode(substr($response, $headerLength), true, 512, JSON_BIGINT_AS_STRING);
    if (!is_array($data)) {
        throw new RuntimeException('GitHub returned an unexpected response.');
    }
    return ['data' => $data, 'has_next' => preg_match('/^link:.*rel="next"/mi', $responseHeaders) === 1];
}

function github_api(string $path, string $token): array
{
    if (!str_starts_with($path, '/')) {
        throw new InvalidArgumentException('GitHub API paths must begin with a slash.');
    }
    return github_json('https://api.github.com' . $path, [
        'Accept: application/vnd.github+json',
        'X-GitHub-Api-Version: 2022-11-28',
        'Authorization: Bearer ' . $token,
    ]);
}

function github_id(mixed $value): ?string
{
    if ((is_int($value) || is_string($value)) && preg_match('/^[1-9][0-9]{0,19}$/D', (string) $value)) {
        return (string) $value;
    }
    return null;
}

function github_identity(string $token): array
{
    $data = github_api('/user', $token)['data'];
    $id = github_id($data['id'] ?? null);
    $login = $data['login'] ?? null;
    if (!$id || !is_string($login) || $login === '') {
        throw new RuntimeException('GitHub did not return a valid account identity.');
    }
    return ['id' => $id, 'login' => $login];
}

function github_repository_path(string $value): ?string
{
    if (preg_match('~^https://github\.com/([a-zA-Z0-9-]{1,100})/([a-zA-Z0-9_.-]{1,104})/?$~Di', $value, $parts)) {
        $name = preg_replace('/\.git$/i', '', $parts[2]);
        if ($name !== '' && $name !== '.' && $name !== '..') {
            return '/repos/' . $parts[1] . '/' . $name;
        }
    }
    return null;
}

// Recheck the current token and external ownership on every import or sync.
function github_owned_repository(string $path, array $viewer): array
{
    $token = $_SESSION['github_token'] ?? '';
    if ($viewer['is_demo'] || !$viewer['github_user_id'] || !$token) {
        throw new RuntimeException('Connect GitHub in this login session before managing a repository.');
    }

    $identity = github_identity($token);
    if ($identity['id'] !== (string) $viewer['github_user_id']) {
        throw new RuntimeException('Reconnect the GitHub identity linked to your local account.');
    }
    $repo = github_api($path, $token)['data'];
    $owner = $repo['owner'] ?? [];
    $ownerId = github_id($owner['id'] ?? null);
    $repoId = github_id($repo['id'] ?? null);
    $fullName = $repo['full_name'] ?? '';
    if (!$repoId || !$ownerId || ($repo['private'] ?? null) !== false
        || ($repo['visibility'] ?? 'public') !== 'public'
        || !is_string($fullName) || !preg_match('~^[a-zA-Z0-9-]+/[a-zA-Z0-9_.-]+$~D', $fullName)) {
        throw new RuntimeException('A verifiable public GitHub repository is required.');
    }

    if (($owner['type'] ?? '') === 'Organization') {
        if (!in_array('read:org', $_SESSION['github_scopes'] ?? [], true)) {
            throw new RuntimeException('Connect with organization read access to verify an active GitHub organization owner.');
        }
        $org = explode('/', $fullName)[0];
        try {
            $membership = github_api('/user/memberships/orgs/' . $org, $token)['data'];
        } catch (RuntimeException $error) {
            throw new RuntimeException('GitHub organization ownership could not be verified. ' . $error->getMessage());
        }
        if (($membership['state'] ?? '') !== 'active' || ($membership['role'] ?? '') !== 'admin'
            || github_id($membership['organization']['id'] ?? null) !== $ownerId
            || github_id($membership['user']['id'] ?? null) !== $identity['id']) {
            throw new RuntimeException('Only an active GitHub organization owner can manage this repository.');
        }
    } elseif (($owner['type'] ?? '') !== 'User' || $ownerId !== $identity['id']) {
        throw new RuntimeException('Only the personal GitHub owner can manage this repository.');
    }

    return [
        'id' => $repoId,
        'owner_id' => $ownerId,
        'full_name' => $fullName,
        'name' => explode('/', $fullName)[1],
        'url' => 'https://github.com/' . $fullName,
        'description' => $repo['description'] ?? null,
        'default_branch' => $repo['default_branch'] ?? null,
        'issues_enabled' => $repo['has_issues'] ?? true,
    ];
}

// Explicit page numbers keep all authenticated requests on the fixed API host.
function github_recent(string $path, string $token): array
{
    $items = [];
    for ($page = 1; $page <= 2; $page++) {
        $result = github_api($path . '?state=all&sort=updated&direction=desc&per_page=25&page=' . $page, $token);
        if (!array_is_list($result['data'])) {
            throw new RuntimeException('GitHub returned an unexpected list.');
        }
        array_push($items, ...$result['data']);
        if (!$result['has_next']) {
            break;
        }
    }
    return ['items' => $items, 'limited' => $result['has_next']];
}
