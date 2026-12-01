<?php
$isEdit = $mode === 'edit';
$deviceCount = $device_count ?? 0;
$isDefault = (string) ($old['is_default'] ?? '') === '1';
?>
<div class="page-head">
    <div class="page-head-copy">
        <a class="back-link" href="<?= e(url('groups')) ?>"><?= icon('arrow-left', 15) ?> 返回策略分组</a>
        <h1><?= $isEdit ? '编辑策略分组' : '新增策略分组' ?></h1>
        <p>配置 RADIUS 返回给交换机的动态 VLAN 与超时属性。</p>
    </div>
</div>

<?php if ($errors): ?>
    <div class="alert alert-error">
        <span><?= icon('alert', 18) ?></span>
        <div><strong>请修正以下问题</strong><ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul></div>
    </div>
<?php endif; ?>

<div class="form-layout">
    <div class="form-main">
        <form method="post" action="<?= e(url($isEdit ? 'group_edit' : 'group_new', $isEdit ? ['id' => $group['id']] : [])) ?>" class="card">
            <?= csrf_field() ?>
            <div class="card-header"><div><h2>分组属性</h2><p>分组标识与显示名称用于管理台识别</p></div></div>
            <div class="card-body">
                <div class="form-grid">
                    <div class="field">
                        <label for="name">分组标识 <span class="required-mark">*</span></label>
                        <input class="mono" type="text" id="name" name="name" value="<?= e($old['name'] ?? '') ?>" maxlength="64" placeholder="例如 MAB-Printers" required>
                        <span class="field-help">即 FreeRADIUS 的 groupname，只能使用字母、数字、点、下划线和横线。</span>
                    </div>
                    <div class="field">
                        <label for="label">显示名称</label>
                        <input type="text" id="label" name="label" value="<?= e($old['label'] ?? '') ?>" maxlength="120" placeholder="例如 打印机 VLAN 20">
                        <span class="field-help">留空时使用分组标识作为显示名称。</span>
                    </div>
                    <div class="field field-span-2">
                        <label for="description">说明</label>
                        <input type="text" id="description" name="description" value="<?= e($old['description'] ?? '') ?>" maxlength="255" placeholder="这个分组用于哪些终端或区域？">
                    </div>

                    <div class="field">
                        <label for="vlan_id">VLAN ID</label>
                        <input type="number" id="vlan_id" name="vlan_id" value="<?= e($old['vlan_id'] ?? '') ?>" min="1" max="4094" inputmode="numeric" placeholder="例如 20">
                        <span class="field-help">留空表示不向交换机下发 VLAN；填写后同时返回 Tunnel 属性。</span>
                    </div>
                    <div class="field">
                        <label for="filter_id">Filter-Id</label>
                        <input type="text" id="filter_id" name="filter_id" value="<?= e($old['filter_id'] ?? '') ?>" maxlength="64" placeholder="可选，留空表示不返回">
                    </div>
                    <div class="field">
                        <label for="session_timeout">会话超时（秒）</label>
                        <input type="number" id="session_timeout" name="session_timeout" value="<?= e($old['session_timeout'] ?? '') ?>" min="1" max="31536000" inputmode="numeric" placeholder="例如 28800">
                        <span class="field-help">对应 Session-Timeout，留空表示不限制。</span>
                    </div>
                    <div class="field">
                        <label for="idle_timeout">空闲超时（秒）</label>
                        <input type="number" id="idle_timeout" name="idle_timeout" value="<?= e($old['idle_timeout'] ?? '') ?>" min="1" max="31536000" inputmode="numeric" placeholder="例如 1800">
                        <span class="field-help">对应 Idle-Timeout，留空表示不返回。</span>
                    </div>
                    <div class="field">
                        <label for="acct_interim_interval">计费更新间隔（秒）</label>
                        <input type="number" id="acct_interim_interval" name="acct_interim_interval" value="<?= e($old['acct_interim_interval'] ?? '') ?>" min="60" max="86400" inputmode="numeric" placeholder="例如 300">
                        <span class="field-help">对应 Acct-Interim-Interval，仅在交换机启用计费时生效。</span>
                    </div>
                    <div class="field field-span-2">
                        <label class="checkbox-line">
                            <input type="checkbox" name="is_default" value="1" <?= $isDefault ? 'checked' : '' ?>>
                            <span>设为新建 MAC 的默认分组</span>
                        </label>
                        <span class="field-help">勾选后，新建设备未选择分组时会自动使用该分组。同一时间只保留一个默认分组。</span>
                    </div>
                </div>
            </div>
            <div class="form-actions">
                <a class="btn btn-secondary" href="<?= e(url('groups')) ?>">取消</a>
                <button class="btn btn-primary" type="submit"><?= icon($isEdit ? 'check' : 'plus', 17) ?> <?= $isEdit ? '保存分组' : '创建分组' ?></button>
            </div>
        </form>
    </div>

    <aside class="form-side">
        <section class="card">
            <div class="card-header"><div><h2>RADIUS 属性预览</h2><p>保存后写入 radgroupreply</p></div></div>
            <div class="card-body">
                <pre class="mini-code">Tunnel-Type = VLAN
Tunnel-Medium-Type = IEEE-802
Tunnel-Private-Group-Id = <?= e($old['vlan_id'] !== '' && $old['vlan_id'] !== null ? (string) $old['vlan_id'] : '<VLAN>') ?>

Session-Timeout = <?= e($old['session_timeout'] !== '' && $old['session_timeout'] !== null ? (string) $old['session_timeout'] : '<未设置>') ?>
Idle-Timeout = <?= e($old['idle_timeout'] !== '' && $old['idle_timeout'] !== null ? (string) $old['idle_timeout'] : '<未设置>') ?></pre>
                <p class="field-help">VLAN 留空时不会生成 Tunnel 属性；超时留空时不会生成对应属性。</p>
            </div>
        </section>

        <?php if ($isEdit): ?>
            <section class="card">
                <div class="card-body">
                    <ul class="info-list">
                        <li><span>组内设备</span><strong><?= (int) $deviceCount ?> 台</strong></li>
                        <li><span>创建时间</span><strong><?= e(format_dt($group['created_at'])) ?></strong></li>
                        <li><span>最近更新</span><strong><?= e(format_dt($group['updated_at'])) ?></strong></li>
                    </ul>
                    <a class="btn btn-secondary btn-block" href="<?= e(url('devices', ['group' => $group['id']])) ?>"><?= icon('devices', 16) ?> 查看组内设备</a>
                </div>
            </section>
        <?php endif; ?>

        <section class="card card-hint">
            <div class="card-body">
                <span class="hint-icon"><?= icon('shield', 20) ?></span>
                <h3>交换机支持提示</h3>
                <p>如果交换机没有应用 RADIUS VLAN，请确认全局已启用 802.1X/MAB 认证、端口未配置静态 VLAN 覆盖，并允许 RADIUS 下发的 Tunnel 属性。不同厂商对 VLAN 下发方式的支持存在差异。</p>
            </div>
        </section>

        <?php if ($isEdit): ?>
            <section class="card danger-zone">
                <div class="card-body">
                    <h3>删除分组</h3>
                    <?php if ((int) $group['is_default'] === 1): ?>
                        <p>默认分组不能删除，请先设置其他默认分组。</p>
                    <?php elseif ((int) $deviceCount > 0): ?>
                        <p>组内仍有 <?= (int) $deviceCount ?> 台设备，请先移动或删除这些设备。</p>
                    <?php else: ?>
                        <p>删除后将同时清理该分组的 RADIUS 返回属性，操作不可撤销。</p>
                        <form method="post" action="<?= e(url('group_edit', ['id' => $group['id']])) ?>" data-confirm="确认删除该策略分组？">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="delete">
                            <button class="btn btn-danger btn-sm" type="submit"><?= icon('trash', 16) ?> 删除分组</button>
                        </form>
                    <?php endif; ?>
                </div>
            </section>
        <?php endif; ?>
    </aside>
</div>
