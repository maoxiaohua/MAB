<?php
$total = (int) $summary['total'];
$accepts = (int) $summary['accepts'];
$rejects = (int) $summary['rejects'];
$rate = $total > 0 ? round($accepts / $total * 100, 1) : null;
$pageParams = ['q' => $filters['q'], 'result' => $filters['result'], 'range' => $filters['range']];
?>
<div class="page-head">
    <div class="page-head-copy">
        <span class="eyebrow">Authentication Log</span>
        <h1>认证日志</h1>
        <p>来自 FreeRADIUS <code>radpostauth</code> 的 MAB 认证结果。</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-secondary" href="<?= e(url('test_auth')) ?>"><?= icon('test', 16) ?> 认证测试</a>
    </div>
</div>

<div class="summary-strip summary-strip-tiles">
    <span class="summary-item"><strong><?= number_format($total) ?></strong> 次请求</span>
    <span class="summary-item"><i class="status-dot is-online"></i>通过 <strong><?= number_format($accepts) ?></strong></span>
    <span class="summary-item"><i class="status-dot is-offline"></i>拒绝 <strong><?= number_format($rejects) ?></strong></span>
    <span class="summary-item">成功率 <strong><?= $rate === null ? '—' : number_format($rate, 1) . '%' ?></strong></span>
</div>

<section class="card filter-card">
    <form class="filter-bar" method="get" action="<?= e(base_url()) ?>">
        <input type="hidden" name="r" value="auth_logs">
        <div class="search-field">
            <span><?= icon('search', 17) ?></span>
            <input type="search" name="q" value="<?= e($filters['q']) ?>" placeholder="搜索 MAC 或设备备注" aria-label="搜索认证日志">
        </div>
        <label class="select-field">
            <span class="sr-only">结果</span>
            <select name="result">
                <option value="all" <?= $filters['result'] === 'all' ? 'selected' : '' ?>>全部结果</option>
                <option value="accept" <?= $filters['result'] === 'accept' ? 'selected' : '' ?>>通过</option>
                <option value="reject" <?= $filters['result'] === 'reject' ? 'selected' : '' ?>>拒绝</option>
            </select>
        </label>
        <label class="select-field">
            <span class="sr-only">时间范围</span>
            <select name="range">
                <option value="today" <?= $filters['range'] === 'today' ? 'selected' : '' ?>>今天</option>
                <option value="7d" <?= $filters['range'] === '7d' ? 'selected' : '' ?>>近 7 天</option>
                <option value="30d" <?= $filters['range'] === '30d' ? 'selected' : '' ?>>近 30 天</option>
                <option value="all" <?= $filters['range'] === 'all' ? 'selected' : '' ?>>全部时间</option>
            </select>
        </label>
        <button class="btn btn-secondary" type="submit"><?= icon('filter', 16) ?> 筛选</button>
        <?php if ($filters['q'] !== '' || $filters['result'] !== 'all' || $filters['range'] !== '7d'): ?>
            <a class="btn btn-ghost" href="<?= e(url('auth_logs')) ?>">重置</a>
        <?php endif; ?>
    </form>
</section>

<section class="card">
    <?php if ($logs): ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                <tr>
                    <th>时间</th>
                    <th>终端</th>
                    <th>结果</th>
                    <th>来源 NAS</th>
                    <th>接入终端 MAC</th>
                    <th>策略分组</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($logs as $log): ?>
                    <?php $accepted = $log['reply'] === 'Access-Accept'; $rejected = $log['reply'] === 'Access-Reject'; ?>
                    <tr>
                        <td class="nowrap muted"><?= e(format_dt($log['authdate'])) ?></td>
                        <td>
                            <div class="entity-cell">
                                <span class="entity-avatar <?= $accepted ? 'is-green' : ($rejected ? 'is-red' : 'is-neutral') ?>"><?= icon('devices', 16) ?></span>
                                <span>
                                    <?php if (!empty($log['device_id'])): ?>
                                        <a class="entity-name" href="<?= e(url('device_edit', ['id' => $log['device_id']])) ?>"><?= e($log['device_label'] !== '' ? $log['device_label'] : $log['username']) ?></a>
                                    <?php else: ?>
                                        <strong class="entity-name"><?= e($log['device_label'] ?? '') !== '' ? e($log['device_label']) : '未登记设备' ?></strong>
                                    <?php endif; ?>
                                    <small class="mono"><?= e($log['username']) ?></small>
                                </span>
                            </div>
                        </td>
                        <td>
                            <span class="badge <?= $accepted ? 'is-success' : ($rejected ? 'is-danger' : 'is-muted') ?>">
                                <?= icon($accepted ? 'check' : ($rejected ? 'x-circle' : 'info'), 13) ?>
                                <?= $accepted ? '通过' : ($rejected ? '拒绝' : e($log['reply'])) ?>
                            </span>
                        </td>
                        <td>
                            <?php if (!empty($log['nasipaddress'])): ?>
                                <span><?= e($nas_names[$log['nasipaddress']] ?? $log['nasipaddress']) ?></span>
                                <small class="mono muted block"><?= e($log['nasipaddress']) ?></small>
                            <?php else: ?><span class="muted">—</span><?php endif; ?>
                        </td>
                        <td class="mono muted"><?= !empty($log['callingstationid']) ? e($log['callingstationid']) : '—' ?></td>
                        <td><?= !empty($log['group_label']) ? '<span class="group-chip">' . e($log['group_label']) . '</span>' : '<span class="muted">—</span>' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="card-footer"><?= pagination_html($pager, 'auth_logs', $pageParams) ?></div>
    <?php else: ?>
        <div class="empty-state">
            <span class="empty-icon"><?= icon('activity', 32) ?></span>
            <h2>没有匹配的认证记录</h2>
            <p>调整时间范围或筛选条件后再试。交换机发起认证后，记录会写入 FreeRADIUS 数据库。</p>
            <a class="btn btn-secondary" href="<?= e(url('auth_logs')) ?>">查看近 7 天</a>
        </div>
    <?php endif; ?>
</section>
