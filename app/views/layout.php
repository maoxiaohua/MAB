<?php
$displayName = trim((string) (($user['display_name'] ?? '') ?: ($user['username'] ?? '管理员')));
$initial = mb_strtoupper(mb_substr($displayName !== '' ? $displayName : 'A', 0, 1));
$currentDate = date('Y-m-d');
?>
<!doctype html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title><?= e($pageTitle) ?> · <?= e(app_name()) ?></title>
    <link rel="stylesheet" href="<?= e(asset_url('app.css')) ?>">
</head>
<body class="app-body">
<a class="skip-link" href="#main-content">跳到主要内容</a>
<div class="app-shell">
    <aside class="sidebar" id="sidebar" aria-label="主菜单">
        <a class="brand" href="<?= e(url('dashboard')) ?>" aria-label="<?= e(app_name()) ?> 首页">
            <span class="brand-mark"><?= icon('shield', 22) ?></span>
            <span class="brand-text">
                <strong><?= e(app_name()) ?></strong>
                <span>MAB Access Manager</span>
            </span>
        </a>

        <nav class="nav">
            <div class="nav-section">
                <span class="nav-label">概览</span>
                <a class="nav-link <?= nav_is(['dashboard']) ? 'is-active' : '' ?>" href="<?= e(url('dashboard')) ?>" <?= nav_is(['dashboard']) ? 'aria-current="page"' : '' ?>>
                    <?= icon('dashboard', 19) ?><span>运行概览</span>
                </a>
            </div>
            <div class="nav-section">
                <span class="nav-label">准入管理</span>
                <a class="nav-link <?= nav_is(['devices', 'device_new', 'device_edit', 'devices_import', 'devices_export']) ? 'is-active' : '' ?>" href="<?= e(url('devices')) ?>" <?= nav_is(['devices', 'device_new', 'device_edit', 'devices_import', 'devices_export']) ? 'aria-current="page"' : '' ?>>
                    <?= icon('devices', 19) ?><span>MAC 设备</span>
                </a>
                <a class="nav-link <?= nav_is(['groups', 'group_new', 'group_edit']) ? 'is-active' : '' ?>" href="<?= e(url('groups')) ?>" <?= nav_is(['groups', 'group_new', 'group_edit']) ? 'aria-current="page"' : '' ?>>
                    <?= icon('groups', 19) ?><span>策略分组</span>
                </a>
            </div>
            <div class="nav-section">
                <span class="nav-label">网络设备</span>
                <a class="nav-link <?= nav_is(['nas', 'nas_new', 'nas_edit', 'nas_config', 'nas_import', 'nas_bundle']) ? 'is-active' : '' ?>" href="<?= e(url('nas')) ?>" <?= nav_is(['nas', 'nas_new', 'nas_edit', 'nas_config', 'nas_import', 'nas_bundle']) ? 'aria-current="page"' : '' ?>>
                    <?= icon('nas', 19) ?><span>交换机 / NAS</span>
                </a>
            </div>
            <div class="nav-section">
                <span class="nav-label">监控与审计</span>
                <a class="nav-link <?= nav_is(['auth_logs']) ? 'is-active' : '' ?>" href="<?= e(url('auth_logs')) ?>" <?= nav_is(['auth_logs']) ? 'aria-current="page"' : '' ?>>
                    <?= icon('activity', 19) ?><span>认证日志</span>
                </a>
                <a class="nav-link <?= nav_is(['audit_logs']) ? 'is-active' : '' ?>" href="<?= e(url('audit_logs')) ?>" <?= nav_is(['audit_logs']) ? 'aria-current="page"' : '' ?>>
                    <?= icon('audit', 19) ?><span>操作审计</span>
                </a>
                <a class="nav-link <?= nav_is(['test_auth']) ? 'is-active' : '' ?>" href="<?= e(url('test_auth')) ?>" <?= nav_is(['test_auth']) ? 'aria-current="page"' : '' ?>>
                    <?= icon('test', 19) ?><span>认证测试</span>
                </a>
            </div>
            <div class="nav-section">
                <span class="nav-label">系统</span>
                <a class="nav-link <?= nav_is(['settings']) ? 'is-active' : '' ?>" href="<?= e(url('settings')) ?>" <?= nav_is(['settings']) ? 'aria-current="page"' : '' ?>>
                    <?= icon('settings', 19) ?><span>系统设置</span>
                </a>
            </div>
        </nav>

        <div class="sidebar-footer">
            <div class="sidebar-user">
                <span class="avatar"><?= e($initial) ?></span>
                <span class="sidebar-user-text">
                    <strong><?= e($displayName) ?></strong>
                    <small><?= e($user['username'] ?? '') ?></small>
                </span>
                <form method="post" action="<?= e(url('logout')) ?>" class="inline-form">
                    <?= csrf_field() ?>
                    <button class="icon-btn icon-btn-inverse" type="submit" title="退出登录" aria-label="退出登录"><?= icon('logout', 18) ?></button>
                </form>
            </div>
            <div class="sidebar-meta">FreeRADIUS · <?= e(app_version()) ?></div>
        </div>
    </aside>
    <div class="sidebar-scrim" id="sidebar-scrim" hidden></div>

    <div class="app-main">
        <header class="topbar">
            <button class="icon-btn menu-toggle" id="sidebar-toggle" type="button" aria-label="打开菜单" aria-controls="sidebar" aria-expanded="false">
                <?= icon('menu', 21) ?>
            </button>
            <div class="topbar-title">
                <nav class="breadcrumb" aria-label="面包屑"><span>控制台</span><span aria-hidden="true">/</span><strong><?= e($pageTitle) ?></strong></nav>
                <p><?= isset($pageSubtitle) && $pageSubtitle !== '' ? e($pageSubtitle) : ('MAB 准入 · ' . $currentDate) ?></p>
            </div>
            <div class="topbar-actions">
                <span class="secure-pill" title="通过 HTTPS 访问"><?= icon('lock', 14) ?> HTTPS</span>
                <span class="user-chip" title="当前管理员">
                    <span class="avatar avatar-sm"><?= e($initial) ?></span>
                    <span><?= e($displayName) ?></span>
                </span>
            </div>
        </header>

        <main class="content" id="main-content">

            <?php if ($flashes): ?>
                <div class="toast-stack" id="toast-stack">
                    <?php foreach ($flashes as $flash): ?>
                        <?php $type = in_array($flash['type'], ['success', 'error', 'warning', 'info'], true) ? $flash['type'] : 'info'; ?>
                        <div class="toast toast-<?= e($type) ?>" role="<?= $type === 'error' ? 'alert' : 'status' ?>">
                            <span class="toast-icon"><?= icon($type === 'success' ? 'check' : ($type === 'error' ? 'x-circle' : ($type === 'warning' ? 'alert' : 'info')), 19) ?></span>
                            <span class="toast-text"><?= e($flash['message']) ?></span>
                            <button class="toast-close" type="button" aria-label="关闭通知"><?= icon('x-circle', 16) ?></button>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <?= $content ?>
        </main>
    </div>
</div>
<script src="<?= e(asset_url('app.js')) ?>" defer></script>
</body>
</html>
