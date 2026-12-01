<?php
$title = $title ?? '出错了';
$message = $message ?? '处理请求时发生错误。';
$code = $code ?? 500;
$safeBack = $safeBack ?? url('dashboard');
$appName = $appName ?? 'MAB 准入管理';
?>
<!doctype html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title><?= e($title) ?> · <?= e($appName) ?></title>
    <link rel="stylesheet" href="<?= e(asset_url('app.css')) ?>">
</head>
<body class="fatal-body">
<main class="fatal-card">
    <div class="fatal-code"><?= (int) $code ?></div>
    <span class="fatal-icon"><?= icon('alert', 28) ?></span>
    <h1><?= e($title) ?></h1>
    <p><?= e($message) ?></p>
    <a class="btn btn-primary" href="<?= e($safeBack) ?>"><?= icon('arrow-left', 16) ?> 返回控制台</a>
    <small><?= e($appName) ?></small>
</main>
</body>
</html>
