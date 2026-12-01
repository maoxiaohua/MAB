<?php
$hasGroups = (bool) $groups;
?>
<div class="page-head">
    <div class="page-head-copy">
        <span class="eyebrow">Access Policy</span>
        <h1>准入策略分组</h1>
        <p>把 VLAN、会话超时和计费属性组合成策略，再批量分配给 MAC 设备。</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-primary" href="<?= e(url('group_new')) ?>"><?= icon('plus', 17) ?> 新增分组</a>
    </div>
</div>

<div class="info-banner">
    <span class="info-banner-icon"><?= icon('info', 19) ?></span>
    <div>
        <strong>动态 VLAN 由 RADIUS 属性下发</strong>
        <p>分组会生成 <code>Tunnel-Type</code>、<code>Tunnel-Medium-Type</code>、<code>Tunnel-Private-Group-Id</code> 等 <code>radgroupreply</code> 属性。交换机需支持并信任 RADIUS 下发的 VLAN；修改分组后新认证即时生效，无需重启 FreeRADIUS。</p>
    </div>
    <a class="text-link" href="<?= e(url('groups')) ?>#help">配置说明</a>
</div>

<?php if ($hasGroups): ?>
    <section class="card">
        <div class="table-wrap">
            <table class="data-table group-table">
                <thead>
                <tr>
                    <th>分组</th>
                    <th>VLAN</th>
                    <th>会话超时</th>
                    <th>空闲超时</th>
                    <th>设备数</th>
                    <th>默认</th>
                    <th class="actions-cell">操作</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($groups as $group): ?>
                    <tr>
                        <td>
                            <div class="entity-cell">
                                <span class="entity-avatar is-teal"><?= icon('groups', 16) ?></span>
                                <span>
                                    <strong class="entity-name"><?= e($group['label']) ?></strong>
                                    <small class="mono"><?= e($group['name']) ?></small>
                                </span>
                            </div>
                        </td>
                        <td>
                            <?php if ($group['vlan_id']): ?>
                                <span class="badge is-neutral">VLAN <?= (int) $group['vlan_id'] ?></span>
                            <?php else: ?>
                                <span class="muted">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="muted"><?= e(format_duration($group['session_timeout'] !== null ? (int) $group['session_timeout'] : null)) ?></td>
                        <td class="muted"><?= e(format_duration($group['idle_timeout'] !== null ? (int) $group['idle_timeout'] : null)) ?></td>
                        <td><a class="text-link" href="<?= e(url('devices', ['group' => $group['id']])) ?>"><?= (int) $group['device_count'] ?> 台</a></td>
                        <td>
                            <?php if ((int) $group['is_default'] === 1): ?>
                                <span class="badge is-success"><?= icon('check', 13) ?> 默认</span>
                            <?php else: ?>
                                <span class="muted">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="actions-cell">
                            <a class="icon-btn" href="<?= e(url('group_edit', ['id' => $group['id']])) ?>" title="编辑分组"><?= icon('edit', 17) ?></a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php else: ?>
    <section class="card">
        <div class="empty-state">
            <span class="empty-icon"><?= icon('groups', 32) ?></span>
            <h2>还没有策略分组</h2>
            <p>创建一个分组并设置 VLAN，再把它分配给 MAC 设备。</p>
            <a class="btn btn-primary" href="<?= e(url('group_new')) ?>"><?= icon('plus', 17) ?> 创建第一个分组</a>
        </div>
    </section>
<?php endif; ?>

<section class="card help-card" id="help">
    <div class="card-header"><div><h2>属性说明</h2><p>这些值会通过 FreeRADIUS 的 <code>radgroupreply</code> 返回给交换机</p></div></div>
    <div class="card-body help-grid">
        <div>
            <h3>VLAN</h3>
            <p>同时写入 Tunnel-Type=VLAN、Tunnel-Medium-Type=IEEE-802 和 Tunnel-Private-Group-Id。留空则不向交换机下发 VLAN。</p>
        </div>
        <div>
            <h3>超时</h3>
            <p>Session-Timeout 控制重新认证周期，Idle-Timeout 控制空闲下线的秒数。留空表示不返回对应属性。</p>
        </div>
        <div>
            <h3>计费间隔</h3>
            <p>Acct-Interim-Interval 让交换机按周期发送计费更新，常用于在线会话统计。需交换机开启 RADIUS 计费。</p>
        </div>
        <div>
            <h3>Filter-Id</h3>
            <p>可选的 ACL / 角色名称，具体含义取决于交换机厂商和版本；不需要时留空。</p>
        </div>
    </div>
</section>
