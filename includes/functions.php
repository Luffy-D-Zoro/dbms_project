<?php

function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function input(array $source, string $key): string
{
    return is_string($source[$key] ?? null) ? trim($source[$key]) : '';
}

function input_id(array $source, string $key): int
{
    $value = filter_var(input($source, $key), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 2147483647]]);
    if ($value === false) {
        abort_page(400, 'Invalid or missing ID.');
    }
    return $value;
}

function is_post(): bool
{
    return $_SERVER['REQUEST_METHOD'] === 'POST';
}

function csrf_field(): string
{
    $_SESSION['csrf_token'] ??= bin2hex(random_bytes(32));
    return '<input type="hidden" name="csrf_token" value="' . e($_SESSION['csrf_token']) . '">';
}

function require_post(): void
{
    if (!is_post()) {
        header('Allow: POST');
        abort_page(405, 'Use the form to submit this action.');
    }
    if (!isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], input($_POST, 'csrf_token'))) {
        abort_page(403, 'This form has expired. Reload the page and try again.');
    }
}

function redirect(string $path): never
{
    header('Location: ' . $path, true, 303);
    exit;
}

function flash(string $message): void
{
    $_SESSION['flash'] = $message;
}

function abort_page(int $status, string $message): never
{
    http_response_code($status);
    page_header('Request could not be completed');
    echo '<p>' . e($message) . '</p>';
    page_footer();
    exit;
}

function page_header(string $title, ?array $viewer = null): void
{
    require __DIR__ . '/header.php';
}

function page_footer(): void
{
    require __DIR__ . '/footer.php';
}

function valid_deadline(string $value): bool
{
    if ($value === '') {
        return true;
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value && $value >= date('Y-m-d');
}
