<?php
$flashes = $flashes ?? [];
?>
<!doctype html>
<html lang="zh-CN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title><?= e($pageTitle ?? '登录') ?></title>
    <link rel="stylesheet" href="<?= e(asset_url('app.css')) ?>">
</head>
<body class="login-body">
<main class="login-shell">
    <section class="login-visual" aria-hidden="true">
        <div class="login-orbit login-orbit-a"></div>
        <div class="login-orbit login-orbit-b"></div>
        <div class="login-visual-inner">
            <div class="brand brand-on-dark">
                <span class="brand-mark"><?= icon('shield', 22) ?></span>
                <span class="brand-text">
                    <strong><?= e(app_name()) ?></strong>
                    <span>MAB Access Manager</span>
                </span>
            </div>
            <div class="login-copy">
                <span class="eyebrow">MAC Authentication Bypass</span>
                <h2>让每一台终端<br>都有据可查。</h2>
                <p>基于原生 FreeRADIUS 的 MAB 准入管理台。集中管理 MAC 白名单、动态 VLAN、交换机客户端与认证审计。</p>
                <ul class="login-features">
                    <li><span><?= icon('check', 17) ?></span>批量粘贴或导入 MAC，自动去重与校验</li>
                    <li><span><?= icon('check', 17) ?></span>按策略组下发 VLAN、超时与计费属性</li>
                    <li><span><?= icon('check', 17) ?></span>一键生成 Cisco / H3C / 华为 / Aruba 等配置</li>
                </ul>
            </div>
            <div class="login-visual-foot">
                <span class="status-dot is-online"></span>
                仅需 MAB，不启用 802.1X
            </div>
        </div>
    </section>

    <section class="login-panel">
        <div class="login-card">
            <div class="login-card-head">
                <span class="login-lock"><?= icon('lock', 22) ?></span>
                <div>
                    <h1>管理员登录</h1>
                    <p>请输入管理控制台凭据</p>
                </div>
            </div>

            <?php if (!empty($error)): ?>
                <div class="alert alert-error" role="alert">
                    <span><?= icon('alert', 18) ?></span>
                    <div><?= e($error) ?></div>
                </div>
            <?php endif; ?>
            <?php foreach ($flashes as $flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?>" role="alert">
                    <span><?= icon('info', 18) ?></span>
                    <div><?= e($flash['message']) ?></div>
                </div>
            <?php endforeach; ?>

            <form method="post" action="<?= e(url('login')) ?>" class="login-form" autocomplete="on">
                <?= csrf_field() ?>
                <div class="field">
                    <label for="username">管理员账号</label>
                    <div class="input-wrap">
                        <span class="input-icon"><?= icon('user', 17) ?></span>
                        <input type="text" id="username" name="username" value="<?= e($username ?? '') ?>" placeholder="请输入账号" autocomplete="username" autofocus required>
                    </div>
                </div>
                <div class="field">
                    <label for="password">登录密码</label>
                    <div class="input-wrap">
                        <span class="input-icon"><?= icon('key', 17) ?></span>
                        <input type="password" id="password" name="password" placeholder="请输入密码" autocomplete="current-password" required>
                        <button class="input-action" type="button" data-toggle-password="password" aria-label="显示密码">
                            <?= icon('eye', 17) ?>
                        </button>
                    </div>
                </div>
                <button class="btn btn-primary btn-block btn-lg" type="submit">进入控制台</button>
            </form>

            <div class="login-hint">
                <span class="status-dot is-online"></span>
                原生 FreeRADIUS 数据源 · 会话闲置 8 小时自动退出
            </div>
        </div>
        <div class="login-footer">
            <span><?= e(app_name()) ?></span>
            <span>v<?= e(app_version()) ?></span>
        </div>
    </section>
</main>
<script src="<?= e(asset_url('app.js')) ?>" defer></script>
</body>
</html>
