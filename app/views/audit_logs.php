<?php
$pageParams = ['q' => $q];
?>
<div class="page-head">
    <div class="page-head-copy">
        <span class="eyebrow">Audit Trail</span>
        <h1>操作审计</h1>
        <p>记录管理员对 MAC、分组、NAS 与系统设置的变更操作。</p>
    </div>
</div>

<section class="card filter-card">
    <form class="filter-bar" method="get" action="<?= e(base_url()) ?>">
        <input type="hidden" name="r" value="audit_logs">
        <div class="search-field">
            <span><?= icon('search', 17) ?></span>
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="搜索操作人、动作、对象或详情" aria-label="搜索审计日志">
        </div>
        <button class="btn btn-secondary" type="submit"><?= icon('search', 16) ?> 搜索</button>
        <?php if ($q !== ''): ?><a class="btn btn-ghost" href="<?= e(url('audit_logs')) ?>">重置</a><?php endif; ?>
    </form>
</section>

<section class="card">
    <?php if ($logs): ?>
        <div class="table-wrap">
            <table class="data-table audit-table">
                <thead><tr><th>时间</th><th>操作人</th><th>动作</th><th>对象</th><th>详情</th><th>来源 IP</th></tr></thead>
                <tbody>
                <?php foreach ($logs as $log): ?>
                    <tr>
                        <td class="nowrap muted"><?= e(format_dt($log['created_at'])) ?></td>
                        <td>
                            <span class="actor-chip"><?= icon('user', 13) ?> <?= e($log['actor'] !== '' ? $log['actor'] : 'system') ?></span>
                        </td>
                        <td><strong><?= e($log['action']) ?></strong></td>
                        <td class="mono"><?= e($log['target'] !== '' ? $log['target'] : '—') ?></td>
                        <td class="audit-details">
                            <?php if (!empty($log['details'])): ?>
                                <span class="mono" title="<?= e($log['details']) ?>"><?= e(truncate_text((string) $log['details'], 90)) ?></span>
                            <?php else: ?><span class="muted">—</span><?php endif; ?>
                        </td>
                        <td class="mono muted"><?= e($log['ip'] !== '' ? $log['ip'] : '—') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="card-footer"><?= pagination_html($pager, 'audit_logs', $pageParams) ?></div>
    <?php else: ?>
        <div class="empty-state">
            <span class="empty-icon"><?= icon('audit', 32) ?></span>
            <h2>没有审计记录</h2>
            <p>管理员进行新增、修改、删除或系统操作后，会在此留下记录。</p>
        </div>
    <?php endif; ?>
</section>
