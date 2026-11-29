<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> | OSS Management Platform</title>
    <link rel="stylesheet" href="/assets/css/style.css">
</head>
<body>
<header>
    <div class="wrap">
        <a class="site-name" href="/">OSS Management Platform</a>
        <?php require __DIR__ . '/sidebar.php'; ?>
    </div>
</header>
<main class="wrap">
    <?php if (app_config()['demo_enabled']): ?>
        <p class="notice"><strong>Offline demo environment.</strong> Sample repositories contain fictional activity.</p>
    <?php endif; ?>
    <?php if (isset($_SESSION['flash'])): ?>
        <p class="notice" role="status"><?= e($_SESSION['flash']) ?></p>
        <?php unset($_SESSION['flash']); ?>
    <?php endif; ?>
    <h1><?= e($title) ?></h1>
