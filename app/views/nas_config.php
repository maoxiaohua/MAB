<?php
$vendorLabel = SwitchConfig::label((string) $nas['vendor']);
?>
<div class="page-head">
    <div class="page-head-copy">
        <a class="back-link" href="<?= e(url('nas')) ?>"><?= icon('arrow-left', 15) ?> 返回交换机列表</a>
        <h1>交换机配置命令</h1>
        <p><?= e($nas['shortname']) ?> · <?= e($nas['nasname']) ?> · <?= e($vendorLabel) ?></p>
    </div>
    <div class="page-actions">
        <a class="btn btn-secondary" href="<?= e(url('nas_edit', ['id' => $nas['id']])) ?>"><?= icon('edit', 16) ?> 编辑参数</a>
        <a class="btn btn-secondary" href="<?= e(url('nas_config', ['id' => $nas['id'], 'download' => '1'])) ?>"><?= icon('download', 16) ?> 下载 .txt</a>
        <button class="btn btn-primary" type="button" data-copy-target="#switch-config"><?= icon('copy', 16) ?> 复制命令</button>
    </div>
</div>

<div class="alert alert-success">
        <span><?= icon('check', 18) ?></span>
        <div><strong>动态客户端已启用</strong><p>NAS 变更会自动生效，无需重启 FreeRADIUS。交换机第一次请求时会按源 IP 从 SQL 加载该客户端。</p></div>
    </div>

<div class="config-layout">
    <section class="card code-card">
        <div class="card-header">
            <div><h2><?= e($vendorLabel) ?></h2><p>在交换机上按版本调整接口名称后粘贴执行</p></div>
            <span class="badge is-warning"><?= icon('lock', 13) ?> 含共享密钥</span>
        </div>
        <div class="card-body code-body">
            <div class="code-toolbar">
                <span class="code-lang">CLI</span>
                <button class="btn btn-ghost btn-sm" type="button" data-copy-target="#switch-config"><?= icon('copy', 15) ?> 复制</button>
            </div>
            <pre class="code-block" id="switch-config"><code><?= e($config) ?></code></pre>
            <p class="code-note"><?= icon('info', 15) ?> 生成的配置仅作为起点。Cisco、H3C、华为等平台在不同软件版本中的 MAB 命令可能略有差异，请在测试窗口验证后再批量下发。</p>
        </div>
    </section>

    <aside class="config-side">
        <section class="card">
            <div class="card-header"><div><h2>连接参数</h2><p>与 RADIUS 服务器保持一致</p></div></div>
            <div class="card-body">
                <ul class="info-list">
                    <li><span>服务器</span><strong class="mono"><?= e($server_ip) ?></strong></li>
                    <li><span>认证端口</span><strong class="mono">UDP <?= (int) $auth_port ?></strong></li>
                    <li><span>计费端口</span><strong class="mono">UDP <?= (int) $acct_port ?></strong></li>
                    <li><span>NAS 地址</span><strong class="mono"><?= e($nas['nasname']) ?></strong></li>
                    <li><span>短名</span><strong class="mono"><?= e($nas['shortname']) ?></strong></li>
                    <li><span>厂商模板</span><strong><?= e($vendorLabel) ?></strong></li>
                    <li><span>端口范围</span><strong class="mono"><?= e($nas['port_range'] !== '' ? $nas['port_range'] : '模板默认') ?></strong></li>
                    <li><span>报文校验</span><strong><?= (($nas['require_ma'] ?? 'auto') === 'no') ? '兼容模式（不校验 MA）' : '要求 Message-Authenticator' ?></strong></li>
                    <?php if ($nas['location'] !== ''): ?><li><span>位置</span><strong><?= e($nas['location']) ?></strong></li><?php endif; ?>
                </ul>
            </div>
        </section>

        <section class="card">
            <div class="card-header"><div><h2>下发后检查</h2><p>快速确认 MAB 是否工作</p></div></div>
            <div class="card-body">
                <ol class="compact-steps">
                    <li>确认交换机使用配置的源 IP 联系 RADIUS 服务器。</li>
                    <li>在端口接入一台已登记 MAC，观察是否收到 Access-Accept。</li>
                    <li>在“认证日志”确认来源 NAS 与终端 MAC 正确。</li>
                    <li>如果 VLAN 未下发，检查交换机的授权 VLAN 配置。</li>
                </ol>
                <a class="btn btn-secondary btn-block" href="<?= e(url('test_auth')) ?>"><?= icon('test', 16) ?> 打开认证测试</a>
            </div>
        </section>

        <section class="card card-hint">
            <div class="card-body">
                <span class="hint-icon"><?= icon('shield', 20) ?></span>
                <h3>密钥安全</h3>
                <p>下载文件和本页代码均包含明文共享密钥。请勿通过群聊或邮件传输；下发完成后删除临时文件。轮换密钥后重新生成配置即可，客户端缓存会自动刷新。</p>
            </div>
        </section>
    </aside>
</div>
