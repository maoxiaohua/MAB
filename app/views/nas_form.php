<?php
$isEdit = $mode === 'edit';
$vendor = (string) ($old['vendor'] ?? 'generic');
$maMode = (($old['require_ma'] ?? 'yes') === 'no') ? 'no' : 'yes';
?>
<div class="page-head">
    <div class="page-head-copy">
        <a class="back-link" href="<?= e(url('nas')) ?>"><?= icon('arrow-left', 15) ?> 返回交换机列表</a>
        <h1><?= $isEdit ? '编辑交换机' : '添加交换机' ?></h1>
        <p>登记 RADIUS 客户端参数，保存后生成厂商配置命令。</p>
    </div>
    <?php if ($isEdit): ?>
        <div class="page-actions">
            <a class="btn btn-secondary" href="<?= e(url('nas_config', ['id' => $nas['id']])) ?>"><?= icon('key', 16) ?> 查看配置</a>
        </div>
    <?php endif; ?>
</div>

<?php if ($errors): ?>
    <div class="alert alert-error">
        <span><?= icon('alert', 18) ?></span>
        <div><strong>请修正以下问题</strong><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div>
    </div>
<?php endif; ?>

<div class="form-layout">
    <div class="form-main">
        <form method="post" action="<?= e(url($isEdit ? 'nas_edit' : 'nas_new', $isEdit ? ['id' => $nas['id']] : [])) ?>" class="card" id="nas-form">
            <?= csrf_field() ?>
            <div class="card-header"><div><h2>交换机参数</h2><p>IP 和共享密钥用于 RADIUS 报文校验</p></div></div>
            <div class="card-body">
                <div class="form-grid">
                    <div class="field">
                        <label for="nasname">交换机 IP / CIDR <span class="required-mark">*</span></label>
                        <div class="input-wrap">
                            <span class="input-icon"><?= icon('nas', 17) ?></span>
                            <input class="mono" type="text" id="nasname" name="nasname" value="<?= e($old['nasname'] ?? '') ?>" placeholder="例如 192.168.10.1 或 192.168.10.0/24" required>
                        </div>
                        <span class="field-help">必须与交换机发送 RADIUS 请求时使用的源 IP 匹配。</span>
                    </div>
                    <div class="field">
                        <label for="shortname">设备短名 <span class="required-mark">*</span></label>
                        <input class="mono" type="text" id="shortname" name="shortname" value="<?= e($old['shortname'] ?? '') ?>" maxlength="32" placeholder="例如 core-sw-01" required>
                        <span class="field-help">用于 FreeRADIUS 日志和配置模板，留空会按 IP 自动生成。仅限字母、数字、点、下划线、横线。</span>
                    </div>

                    <div class="field">
                        <label for="vendor">交换机厂商</label>
                        <select id="vendor" name="vendor" data-vendor-select data-port-target="port_range" data-hint-target="vendor-hint">
                            <?php foreach ($vendors as $key => $meta): ?>
                                <option value="<?= e($key) ?>" data-default-ports="<?= e((string) $meta['default_ports']) ?>" data-hint="<?= e((string) $meta['hint']) ?>" <?= $vendor === $key ? 'selected' : '' ?>>
                                    <?= e((string) $meta['label']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <span class="field-help" id="vendor-hint"><?= e((string) ($vendors[$vendor]['hint'] ?? '')) ?></span>
                    </div>
                    <div class="field">
                        <label for="port_range">端口范围</label>
                        <input class="mono" type="text" id="port_range" name="port_range" value="<?= e($old['port_range'] ?? '') ?>" maxlength="120" placeholder="例如 GigabitEthernet1/0/1-24">
                        <span class="field-help">生成配置时使用；不同厂商的接口/端口语法不同。</span>
                    </div>

                    <div class="field">
                        <label for="secret">共享密钥</label>
                        <div class="input-wrap">
                            <span class="input-icon"><?= icon('key', 17) ?></span>
                            <input class="mono" type="password" id="secret" name="secret" value="" maxlength="60" autocomplete="new-password" placeholder="<?= $isEdit ? '留空表示不修改当前密钥' : '留空自动生成 32 位随机密钥' ?>">
                            <button class="input-action" type="button" data-toggle-password="secret" aria-label="显示密钥"><?= icon('eye', 17) ?></button>
                        </div>
                        <span class="field-help">8–60 个字母、数字或 <code>_.+=:@-</code>，不能包含空白。建议使用自动生成值。</span>
                        <?php if ($isEdit): ?>
                            <span class="field-help">当前密钥：<code><?= e(mask_secret((string) $nas['secret'])) ?></code></span>
                        <?php endif; ?>
                    </div>
                    <div class="field">
                        <label for="require_ma">认证报文校验</label>
                        <select id="require_ma" name="require_ma">
                            <option value="yes" <?= $maMode === 'yes' ? 'selected' : '' ?>>要求 Message-Authenticator（推荐）</option>
                            <option value="no" <?= $maMode === 'no' ? 'selected' : '' ?>>兼容模式（不校验）</option>
                        </select>
                        <span class="field-help">推荐保持校验；仅当旧交换机不支持 Message-Authenticator 时选择兼容模式。</span>
                    </div>
                    <div class="field">
                        <label for="description">描述</label>
                        <input type="text" id="description" name="description" value="<?= e($old['description'] ?? '') ?>" maxlength="200" placeholder="例如 3 楼弱电间接入交换机">
                    </div>

                    <div class="field">
                        <label for="location">安装位置</label>
                        <input type="text" id="location" name="location" value="<?= e($old['location'] ?? '') ?>" maxlength="120" placeholder="例如 A 栋 3F 弱电间">
                    </div>
                    <div class="field">
                        <label for="notes">内部备注</label>
                        <input type="text" id="notes" name="notes" value="<?= e($old['notes'] ?? '') ?>" maxlength="500" placeholder="维护窗口、责任人等">
                    </div>
                </div>
            </div>
            <div class="form-actions">
                <a class="btn btn-secondary" href="<?= e(url('nas')) ?>">取消</a>
                <button class="btn btn-primary" type="submit"><?= icon($isEdit ? 'check' : 'plus', 17) ?> <?= $isEdit ? '保存交换机' : '添加并生成配置' ?></button>
            </div>
        </form>
    </div>

    <aside class="form-side">
        <section class="card card-hint">
            <div class="card-body">
                <span class="hint-icon"><?= icon('check', 20) ?></span>
                <h3>保存后立即生效</h3>
                <p>FreeRADIUS 会按来源 IP 从 SQL <code>nas</code> 表动态加载客户端。新增或修改后管理台会自动清理客户端缓存，无需重启服务；交换机首次请求可能有毫秒级查询延迟。</p>
            </div>
        </section>

        <section class="card">
            <div class="card-header"><div><h2>安全提示</h2><p>共享密钥与报文校验</p></div></div>
            <div class="card-body">
                <p class="side-copy">共享密钥用于校验 RADIUS 报文完整性和加密 User-Password。默认要求 Message-Authenticator；兼容模式只依据源 IP 和 MAC 白名单，无法校验密钥签名，不建议长期使用。</p>
            </div>
        </section>

        <?php if ($isEdit): ?>
            <section class="card danger-zone">
                <div class="card-body">
                    <h3>删除交换机</h3>
                    <p>删除后该交换机将无法通过 RADIUS 认证；管理台会立即清理动态客户端缓存。</p>
                    <form method="post" action="<?= e(url('nas_edit', ['id' => $nas['id']])) ?>" data-confirm="确认删除该交换机？删除后其 RADIUS 请求将被拒绝。">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete">
                        <button class="btn btn-danger btn-sm" type="submit"><?= icon('trash', 16) ?> 删除交换机</button>
                    </form>
                </div>
            </section>
        <?php endif; ?>
    </aside>
</div>
