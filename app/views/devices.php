<?php
$filterParams = [];
if ($filters['q'] !== '') {
    $filterParams['q'] = $filters['q'];
}
if ($filters['status'] !== 'all') {
    $filterParams['status'] = $filters['status'];
}
if ($filters['group'] > 0) {
    $filterParams['group'] = $filters['group'];
}
$exportUrl = url('devices_export', $filterParams);
$hasDevices = (bool) $devices;
$statusLabels = ['active' => '启用', 'disabled' => '停用', 'expired' => '已到期'];
?>
<div class="page-head">
    <div class="page-head-copy">
        <span class="eyebrow">MAB Inventory</span>
        <h1>MAC 准入设备</h1>
        <p>维护允许通过 MAB 认证的终端，支持批量导入和策略分组。</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-secondary" href="<?= e($exportUrl) ?>"><?= icon('download', 17) ?> 导出 CSV</a>
        <a class="btn btn-secondary" href="<?= e(url('devices_import')) ?>"><?= icon('upload', 17) ?> 批量导入</a>
        <a class="btn btn-primary" href="<?= e(url('device_new')) ?>"><?= icon('plus', 17) ?> 添加 MAC</a>
    </div>
</div>

<div class="summary-strip">
    <span class="summary-item"><strong><?= number_format((int) $summary['total']) ?></strong> 台设备</span>
    <span class="summary-divider"></span>
    <span class="summary-item"><i class="status-dot is-online"></i>启用 <strong><?= number_format((int) $summary['active']) ?></strong></span>
    <span class="summary-item"><i class="status-dot is-offline"></i>停用 <strong><?= number_format((int) $summary['disabled']) ?></strong></span>
    <span class="summary-item"><i class="status-dot is-warning"></i>到期 <strong><?= number_format((int) $summary['expired']) ?></strong></span>
</div>

<section class="card filter-card">
    <form class="filter-bar" method="get" action="<?= e(base_url()) ?>">
        <input type="hidden" name="r" value="devices">
        <div class="search-field">
            <span><?= icon('search', 17) ?></span>
            <input type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="搜索 MAC、备注、厂商或内部备注" aria-label="搜索设备">
        </div>
        <label class="select-field">
            <span class="sr-only">状态</span>
            <select name="status">
                <option value="all" <?= $filters['status'] === 'all' ? 'selected' : '' ?>>全部状态</option>
                <option value="active" <?= $filters['status'] === 'active' ? 'selected' : '' ?>>启用</option>
                <option value="disabled" <?= $filters['status'] === 'disabled' ? 'selected' : '' ?>>停用</option>
                <option value="expired" <?= $filters['status'] === 'expired' ? 'selected' : '' ?>>已到期</option>
            </select>
        </label>
        <label class="select-field">
            <span class="sr-only">分组</span>
            <select name="group">
                <option value="">全部分组</option>
                <?php foreach ($groups as $group): ?>
                    <option value="<?= (int) $group['id'] ?>" <?= $filters['group'] === (int) $group['id'] ? 'selected' : '' ?>>
                        <?= e($group['label']) ?><?= $group['vlan_id'] ? ' · VLAN ' . (int) $group['vlan_id'] : '' ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
        <button class="btn btn-secondary" type="submit"><?= icon('filter', 16) ?> 筛选</button>
        <?php if ($filterParams): ?>
            <a class="btn btn-ghost" href="<?= e(url('devices')) ?>">重置</a>
        <?php endif; ?>
    </form>
</section>

<?php if ($hasDevices): ?>
    <form method="post" action="<?= e(url('devices')) ?>" id="devices-bulk-form">
        <?= csrf_field() ?>
        <section class="card">
            <div class="bulk-bar">
                <label class="checkbox-inline">
                    <input type="checkbox" id="select-all-devices" data-check-all="devices-table">
                    <span>全选</span>
                </label>
                <span class="bulk-count" id="selected-count">未选择设备</span>
                <div class="bulk-actions">
                    <select name="bulk_action" class="compact-select" aria-label="批量操作">
                        <option value="">批量操作…</option>
                        <option value="enable">启用所选</option>
                        <option value="disable">停用所选</option>
                        <option value="assign_group">调整到分组</option>
                        <option value="delete">删除所选</option>
                    </select>
                    <select name="bulk_group_id" class="compact-select" aria-label="目标分组">
                        <option value="">目标分组…</option>
                        <?php foreach ($groups as $group): ?>
                            <option value="<?= (int) $group['id'] ?>"><?= e($group['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button class="btn btn-secondary btn-sm" type="submit">执行</button>
                </div>
            </div>
            <div class="table-wrap">
                <table class="data-table" id="devices-table">
                    <thead>
                    <tr>
                        <th class="check-cell"></th>
                        <th>MAC 地址</th>
                        <th>设备 / 备注</th>
                        <th>策略分组</th>
                        <th>状态</th>
                        <th>到期</th>
                        <th>最近认证</th>
                        <th class="actions-cell">操作</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($devices as $device): ?>
                        <?php
                        $status = (string) $device['status'];
                        $badge = $status === 'active' ? 'is-success' : ($status === 'expired' ? 'is-warning' : 'is-muted');
                        $expirySoon = $device['expires_at'] && strtotime((string) $device['expires_at']) <= strtotime('+7 days');
                        ?>
                        <tr class="<?= $status !== 'active' ? 'row-muted' : '' ?>">
                            <td class="check-cell"><input type="checkbox" name="ids[]" value="<?= (int) $device['id'] ?>" aria-label="选择 <?= e($device['mac']) ?>"></td>
                            <td>
                                <a class="mono mac-link" href="<?= e(url('device_edit', ['id' => $device['id']])) ?>"><?= e($device['mac']) ?></a>
                            </td>
                            <td>
                                <div class="stacked-cell">
                                    <strong><?= e($device['label'] !== '' ? $device['label'] : '未命名设备') ?></strong>
                                    <?php if ($device['vendor'] !== ''): ?><small><?= e($device['vendor']) ?></small><?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <?php if (!empty($device['group_id'])): ?>
                                    <span class="group-chip"><?= e($device['group_label'] ?? $device['group_name']) ?></span>
                                    <?php if (!empty($device['vlan_id'])): ?><small class="vlan-note">VLAN <?= (int) $device['vlan_id'] ?></small><?php endif; ?>
                                <?php else: ?>
                                    <span class="muted">未分组</span>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge <?= $badge ?>"><?= e($statusLabels[$status] ?? $status) ?></span></td>
                            <td class="<?= $expirySoon ? 'text-warning' : 'muted' ?> nowrap"><?= $device['expires_at'] ? e(format_date($device['expires_at'])) : '长期' ?></td>
                            <td class="muted nowrap"><?= e(relative_time($device['last_auth'] ?? null)) ?></td>
                            <td class="actions-cell">
                                <a class="icon-btn" href="<?= e(url('device_edit', ['id' => $device['id']])) ?>" title="编辑设备"><?= icon('edit', 17) ?></a>
                                <a class="icon-btn" href="<?= e(url('auth_logs', ['q' => $device['mac']])) ?>" title="认证日志"><?= icon('activity', 17) ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="card-footer">
                <?= pagination_html($pager, 'devices', $filterParams) ?>
            </div>
        </section>
    </form>
<?php else: ?>
    <section class="card">
        <div class="empty-state">
            <span class="empty-icon"><?= icon('devices', 32) ?></span>
            <h2>还没有 MAC 设备</h2>
            <p><?= $filterParams ? '当前筛选条件下没有结果，可以重置筛选或添加新 MAC。' : '添加第一台终端，或从 CSV 批量导入 MAC 白名单。' ?></p>
            <div class="empty-actions">
                <?php if ($filterParams): ?>
                    <a class="btn btn-secondary" href="<?= e(url('devices')) ?>">重置筛选</a>
                <?php endif; ?>
                <a class="btn btn-primary" href="<?= e(url('device_new')) ?>"><?= icon('plus', 17) ?> 添加 MAC</a>
                <a class="btn btn-secondary" href="<?= e(url('devices_import')) ?>"><?= icon('upload', 17) ?> 批量导入</a>
            </div>
        </div>
    </section>
<?php endif; ?>
