<?php
$services = $status['services'] ?? [];
$serviceLabels = ['freeradius' => 'FreeRADIUS', 'mariadb' => 'MariaDB', 'apache2' => 'Apache', 'database' => '数据库查询'];
$isOk = static fn (string $state): bool => $state === 'active';
?>
<div class="page-head">
    <div class="page-head-copy">
        <span class="eyebrow">System</span>
        <h1>系统设置</h1>
        <p>站点参数、管理员密码以及 FreeRADIUS 服务维护。</p>
    </div>
</div>

<?php if ($system_result): ?>
    <div class="alert <?= $system_result['ok'] ? 'alert-success' : 'alert-error' ?>">
        <span><?= icon($system_result['ok'] ? 'check' : 'alert', 18) ?></span>
        <div>
            <strong><?= e((string) $system_result['title']) ?></strong>
            <?php if (!empty($system_result['output'])): ?>
                <details class="inline-details">
                    <summary>查看命令输出</summary>
                    <pre class="code-block code-block-sm"><code><?= e((string) $system_result['output']) ?></code></pre>
                </details>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<div class="settings-layout">
    <div class="settings-main">
        <section class="card">
            <div class="card-header"><div><h2>基础设置</h2><p>这些值用于页面标题和交换机配置模板</p></div></div>
            <form method="post" action="<?= e(url('settings')) ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_general">
                <div class="card-body">
                    <div class="form-grid">
                        <div class="field">
                            <label for="site_name">站点名称</label>
                            <input type="text" id="site_name" name="site_name" value="<?= e($settings['site_name']) ?>" maxlength="80" required>
                            <span class="field-help">显示在登录页和侧边栏，默认 “MAB 准入管理”。</span>
                        </div>
                        <div class="field">
                            <label for="display_name">管理员显示名称</label>
                            <input type="text" id="display_name" name="display_name" value="<?= e($admin['display_name'] ?? '') ?>" maxlength="120" placeholder="RADIUS 管理员">
                        </div>
                        <div class="field">
                            <label for="radius_server_ip">RADIUS 服务器地址</label>
                            <input class="mono" type="text" id="radius_server_ip" name="radius_server_ip" value="<?= e($settings['radius_server_ip']) ?>" required>
                            <span class="field-help">交换机模板中使用的服务器 IP 或主机名，通常为管理台地址。</span>
                        </div>
                        <div class="field">
                            <label>RADIUS 端口</label>
                            <div class="field-pair">
                                <div class="input-wrap">
                                    <span class="input-prefix">认证</span>
                                    <input class="mono" type="number" name="radius_auth_port" value="<?= e($settings['radius_auth_port']) ?>" min="1" max="65535" required>
                                </div>
                                <div class="input-wrap">
                                    <span class="input-prefix">计费</span>
                                    <input class="mono" type="number" name="radius_acct_port" value="<?= e($settings['radius_acct_port']) ?>" min="1" max="65535" required>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="form-actions">
                    <button class="btn btn-primary" type="submit"><?= icon('check', 17) ?> 保存设置</button>
                </div>
            </form>
        </section>

        <section class="card" id="security">
            <div class="card-header"><div><h2>管理员密码</h2><p>密码使用 Argon2id 哈希存储</p></div></div>
            <form method="post" action="<?= e(url('settings')) ?>" id="password-form">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="change_password">
                <div class="card-body">
                    <div class="form-grid">
                        <div class="field field-span-2">
                            <label for="current_password">当前密码</label>
                            <input type="password" id="current_password" name="current_password" autocomplete="current-password" required>
                        </div>
                        <div class="field">
                            <label for="new_password">新密码</label>
                            <div class="input-wrap">
                                <input type="password" id="new_password" name="new_password" autocomplete="new-password" minlength="12" required>
                                <button class="input-action" type="button" data-toggle-password="new_password" aria-label="显示密码"><?= icon('eye', 17) ?></button>
                            </div>
                            <span class="field-help">至少 12 个字符。</span>
                        </div>
                        <div class="field">
                            <label for="confirm_password">确认新密码</label>
                            <input type="password" id="confirm_password" name="confirm_password" autocomplete="new-password" minlength="12" required>
                        </div>
                    </div>
                </div>
                <div class="form-actions">
                    <button class="btn btn-secondary" type="submit"><?= icon('key', 16) ?> 更新密码</button>
                </div>
            </form>
        </section>

        <section class="card danger-zone">
            <div class="card-header"><div><h2>FreeRADIUS 维护</h2><p>动态客户端、配置检查与重启</p></div></div>
            <div class="card-body">
                <div class="alert alert-success alert-compact">
                    <span><?= icon('check', 17) ?></span>
                    <div><strong>NAS 动态加载已启用</strong><p>新增、修改或删除交换机后自动生效，日常操作无需重启 FreeRADIUS。</p></div>
                </div>
                <p class="side-copy">如客户端仍使用旧密钥，可手动清理动态客户端缓存，下一次请求会重新从 <code>nas</code> 表加载。重启仅用于修改了 FreeRADIUS 配置文件或升级服务，会短暂中断认证。</p>
                <div class="form-actions-inline">
                    <form method="post" action="<?= e(url('settings')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="flush_clients">
                        <button class="btn btn-secondary" type="submit"><?= icon('refresh', 16) ?> 刷新客户端缓存</button>
                    </form>
                    <form method="post" action="<?= e(url('settings')) ?>">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="check_config">
                        <button class="btn btn-secondary" type="submit"><?= icon('shield', 16) ?> 检查配置</button>
                    </form>
                    <form method="post" action="<?= e(url('settings')) ?>" data-confirm="确认重启 FreeRADIUS？认证会短暂中断。">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="restart_radius">
                        <button class="btn btn-warning" type="submit"><?= icon('refresh', 16) ?> 重启 FreeRADIUS</button>
                    </form>
                </div>
            </div>
        </section>
    </div>

    <aside class="settings-side">
        <section class="card">
            <div class="card-header"><div><h2>服务状态</h2><p>实时读取 systemd</p></div></div>
            <div class="card-body service-list">
                <?php if ($status_error): ?>
                    <div class="alert alert-error alert-compact"><span><?= icon('alert', 16) ?></span><div><?= e($status_error) ?></div></div>
                <?php elseif ($status): ?>
                    <?php foreach ($serviceLabels as $key => $label): ?>
                        <?php $state = (string) ($services[$key] ?? 'unknown'); ?>
                        <div class="service-row">
                            <span class="service-name"><?= e($label) ?></span>
                            <span class="service-state state-<?= $isOk($state) ? 'ok' : 'bad' ?>">
                                <i class="status-dot <?= $isOk($state) ? 'is-online' : 'is-offline' ?>"></i>
                                <?= $isOk($state) ? '运行中' : e($state === 'unknown' ? '未知' : $state) ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                    <div class="service-row service-row-meta">
                        <span class="service-name">UDP 1812</span>
                        <span class="mono"><?= (int) $status['radius_udp'] > 0 ? '监听中' : '未监听' ?></span>
                    </div>
                <?php endif; ?>
                <a class="btn btn-secondary btn-block" href="<?= e(url('test_auth')) ?>"><?= icon('test', 16) ?> 认证测试</a>
            </div>
        </section>

        <section class="card">
            <div class="card-header"><div><h2>运行环境</h2><p>只读信息</p></div></div>
            <div class="card-body">
                <ul class="info-list info-list-compact">
                    <li><span>应用版本</span><strong>v<?= e(app_version()) ?></strong></li>
                    <li><span>PHP</span><strong><?= e(PHP_VERSION) ?></strong></li>
                    <li><span>MariaDB</span><strong><?= e($db_version !== '' ? $db_version : '未知') ?></strong></li>
                    <li><span>管理员</span><strong><?= e($admin['username'] ?? '') ?></strong></li>
                    <li><span>服务器时间</span><strong><?= e(date('Y-m-d H:i:s')) ?></strong></li>
                    <li><span>数据库</span><strong class="mono">radius</strong></li>
                </ul>
            </div>
        </section>

        <section class="card card-hint">
            <div class="card-body">
                <span class="hint-icon"><?= icon('info', 20) ?></span>
                <h3>原生 FreeRADIUS</h3>
                <p>本管理台直接读写 FreeRADIUS 的 <code>radcheck</code>、<code>radusergroup</code>、<code>radgroupreply</code>、<code>nas</code> 与 <code>radpostauth</code> 表。NAS 使用按源 IP 的 SQL 动态客户端，保存后即时生效。</p>
            </div>
        </section>
    </aside>
</div>
