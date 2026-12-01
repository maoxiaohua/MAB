<?php
$axisMax = max(4, (int) (ceil(max(1, (int) $max_bin) / 5) * 5));
$halfAxis = (int) round($axisMax / 2);
$successText = $success_rate === null ? '—' : number_format((float) $success_rate, 1) . '%';
$services = $service_status['services'] ?? [];
$serviceLabels = ['freeradius' => 'FreeRADIUS', 'mariadb' => 'MariaDB', 'apache2' => 'Apache', 'database' => '数据库查询'];
?>
<div class="page-head">
    <div class="page-head-copy">
        <span class="eyebrow">MAB Overview</span>
        <h1>运行概览</h1>
        <p>掌握 MAC 准入规模、认证结果与 RADIUS 服务状态。</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-secondary" href="<?= e(url('devices_import')) ?>"><?= icon('upload', 17) ?> 批量导入</a>
        <a class="btn btn-primary" href="<?= e(url('device_new')) ?>"><?= icon('plus', 17) ?> 添加 MAC</a>
    </div>
</div>

<div class="kpi-grid">
    <article class="kpi-card kpi-accent">
        <div class="kpi-top"><span class="kpi-label">活跃 MAC</span><span class="kpi-icon"><?= icon('devices', 18) ?></span></div>
        <div class="kpi-value"><?= number_format((int) $stats['active']) ?></div>
        <div class="kpi-meta">共 <?= number_format((int) $stats['total']) ?> 台 · 停用 <?= (int) $stats['disabled'] ?> · 到期 <?= (int) $stats['expired'] ?></div>
    </article>
    <article class="kpi-card">
        <div class="kpi-top"><span class="kpi-label">24h 认证成功率</span><span class="kpi-icon is-green"><?= icon('shield', 18) ?></span></div>
        <div class="kpi-value"><?= e($successText) ?></div>
        <div class="kpi-meta"><?= number_format((int) $auth_24['accepts']) ?> 次通过 / <?= number_format((int) $auth_24['total']) ?> 次请求</div>
    </article>
    <article class="kpi-card">
        <div class="kpi-top"><span class="kpi-label">24h 拒绝次数</span><span class="kpi-icon is-red"><?= icon('x-circle', 18) ?></span></div>
        <div class="kpi-value"><?= number_format((int) $auth_24['rejects']) ?></div>
        <div class="kpi-meta"><?= $top_rejected ? '最高：' . e((string) $top_rejected[0]['username']) : '当前没有重复拒绝源' ?></div>
    </article>
    <article class="kpi-card">
        <div class="kpi-top"><span class="kpi-label">交换机 / NAS</span><span class="kpi-icon is-blue"><?= icon('nas', 18) ?></span></div>
        <div class="kpi-value"><?= number_format((int) $stats['nas']) ?></div>
        <div class="kpi-meta"><?= (int) $stats['groups'] ?> 个策略分组 · 未来 7 天到期 <?= (int) $stats['expiring'] ?></div>
    </article>
</div>

<div class="dash-grid">
    <div class="dash-main">
        <section class="card chart-card">
            <div class="card-header">
                <div>
                    <h2>近 24 小时认证趋势</h2>
                    <p>按小时汇总 Access-Accept 与 Access-Reject</p>
                </div>
                <div class="chart-legend" aria-label="图例">
                    <span><i class="legend-swatch legend-accept"></i>通过 <b><?= number_format((int) $auth_24['accepts']) ?></b></span>
                    <span><i class="legend-swatch legend-reject"></i>拒绝 <b><?= number_format((int) $auth_24['rejects']) ?></b></span>
                </div>
            </div>
            <div class="card-body">
                <?php if ((int) $auth_24['total'] === 0): ?>
                    <div class="empty-state empty-state-compact">
                        <span class="empty-icon"><?= icon('activity', 26) ?></span>
                        <strong>最近 24 小时还没有认证请求</strong>
                        <p>交换机配置完成后，认证结果会实时出现在这里。</p>
                    </div>
                <?php else: ?>
                    <div class="chart-scroll">
                        <div class="chart-layout">
                            <div class="chart-yaxis" aria-hidden="true">
                                <span><?= $axisMax ?></span>
                                <span><?= $halfAxis ?></span>
                                <span>0</span>
                            </div>
                            <div class="chart-area">
                                <div class="chart-grid" aria-hidden="true">
                                    <span></span><span></span><span></span><span></span><span></span>
                                </div>
                                <div class="chart-bars" role="img" aria-label="近 24 小时 MAB 认证通过和拒绝的堆叠柱状图">
                                    <?php foreach ($bins as $index => $bin): ?>
                                        <?php
                                        $total = (int) $bin['total'];
                                        $stackHeight = $axisMax > 0 ? min(100, $total / $axisMax * 100) : 0;
                                        $acceptPct = $total > 0 ? ((int) $bin['accepts'] / $total) * 100 : 0;
                                        $rejectPct = $total > 0 ? ((int) $bin['rejects'] / $total) * 100 : 0;
                                        $showLabel = $index % 3 === 0 || $index === count($bins) - 1;
                                        ?>
                                        <div class="chart-col"
                                             tabindex="0"
                                             data-time="<?= e($bin['full_label']) ?>"
                                             data-accept="<?= (int) $bin['accepts'] ?>"
                                             data-reject="<?= (int) $bin['rejects'] ?>"
                                             aria-label="<?= e($bin['full_label']) ?>：通过 <?= (int) $bin['accepts'] ?>，拒绝 <?= (int) $bin['rejects'] ?>">
                                            <?php if ($total > 0): ?>
                                                <div class="bar-stack" style="height:<?= e(number_format($stackHeight, 2, '.', '')) ?>%">
                                                    <?php if ((int) $bin['accepts'] > 0): ?>
                                                        <span class="bar-seg bar-accept <?= (int) $bin['rejects'] === 0 ? 'is-top' : '' ?>" style="height:<?= e(number_format($acceptPct, 2, '.', '')) ?>%"></span>
                                                    <?php endif; ?>
                                                    <?php if ((int) $bin['rejects'] > 0): ?>
                                                        <span class="bar-seg bar-reject is-top" style="height:<?= e(number_format($rejectPct, 2, '.', '')) ?>%"></span>
                                                    <?php endif; ?>
                                                </div>
                                            <?php else: ?>
                                                <span class="bar-zero"></span>
                                            <?php endif; ?>
                                            <span class="chart-xlabel <?= $showLabel ? '' : 'is-hidden' ?>"><?= $showLabel ? e($bin['label']) : '' ?></span>
                                        </div>
                                    <?php endforeach; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    <details class="chart-table">
                        <summary>查看数据表</summary>
                        <div class="table-wrap">
                            <table>
                                <thead><tr><th>时段</th><th class="num">通过</th><th class="num">拒绝</th><th class="num">合计</th></tr></thead>
                                <tbody>
                                <?php foreach (array_reverse($bins) as $bin): ?>
                                    <tr>
                                        <td><?= e($bin['full_label']) ?></td>
                                        <td class="num"><?= (int) $bin['accepts'] ?></td>
                                        <td class="num"><?= (int) $bin['rejects'] ?></td>
                                        <td class="num"><?= (int) $bin['total'] ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </details>
                <?php endif; ?>
            </div>
        </section>

        <section class="card">
            <div class="card-header">
                <div>
                    <h2>最近认证</h2>
                    <p>最新的 MAB 请求与结果</p>
                </div>
                <a class="text-link" href="<?= e(url('auth_logs')) ?>">全部日志 <?= icon('arrow-right', 15) ?></a>
            </div>
            <?php if ($recent_logs): ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                        <tr><th>时间</th><th>终端</th><th>结果</th><th>来源 NAS</th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($recent_logs as $log): ?>
                            <?php $accepted = $log['reply'] === 'Access-Accept'; ?>
                            <tr>
                                <td class="nowrap muted"><?= e(format_dt($log['authdate'])) ?></td>
                                <td>
                                    <div class="entity-cell">
                                        <span class="entity-avatar <?= $accepted ? 'is-green' : 'is-red' ?>"><?= icon('devices', 16) ?></span>
                                        <span>
                                            <?php if (!empty($log['device_id'])): ?>
                                                <a class="entity-name" href="<?= e(url('device_edit', ['id' => $log['device_id']])) ?>"><?= e(($log['device_label'] ?? '') !== '' ? $log['device_label'] : $log['username']) ?></a>
                                            <?php else: ?>
                                                <strong class="entity-name"><?= e(($log['device_label'] ?? '') !== '' ? $log['device_label'] : '未登记设备') ?></strong>
                                            <?php endif; ?>
                                            <small class="mono"><?= e($log['username']) ?></small>
                                        </span>
                                    </div>
                                </td>
                                <td><span class="badge <?= $accepted ? 'is-success' : 'is-danger' ?>"><?= icon($accepted ? 'check' : 'x-circle', 13) ?><?= $accepted ? '通过' : '拒绝' ?></span></td>
                                <td class="muted">
                                    <?= $log['nasipaddress'] !== '' ? e($nas_names[$log['nasipaddress']] ?? $log['nasipaddress']) : '—' ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state empty-state-compact">
                    <span class="empty-icon"><?= icon('activity', 26) ?></span>
                    <strong>还没有认证记录</strong>
                    <p>完成交换机接入并发起一次认证后，日志会自动显示。</p>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <aside class="dash-side">
        <section class="card">
            <div class="card-header">
                <div><h2>服务状态</h2><p>关键组件运行情况</p></div>
                <a class="icon-btn" href="<?= e(url('settings')) ?>" title="系统设置"><?= icon('settings', 18) ?></a>
            </div>
            <div class="card-body service-list">
                <?php if ($service_error): ?>
                    <div class="alert alert-error alert-compact"><span><?= icon('alert', 16) ?></span><div><?= e($service_error) ?></div></div>
                <?php elseif (!$service_status): ?>
                    <p class="muted">状态未知</p>
                <?php else: ?>
                    <?php foreach ($serviceLabels as $key => $label): ?>
                        <?php $state = $services[$key] ?? 'unknown'; ?>
                        <div class="service-row">
                            <span class="service-name"><?= e($label) ?></span>
                            <span class="service-state state-<?= e($state === 'active' ? 'ok' : 'bad') ?>">
                                <i class="status-dot <?= $state === 'active' ? 'is-online' : 'is-offline' ?>"></i>
                                <?= $state === 'active' ? '运行中' : e($state === 'unknown' ? '未知' : $state) ?>
                            </span>
                        </div>
                    <?php endforeach; ?>
                    <div class="service-row service-row-meta">
                        <span class="service-name">RADIUS 认证端口</span>
                        <span class="mono"><?= (int) $service_status['radius_udp'] > 0 ? 'UDP 1812 监听中' : '未监听' ?></span>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <section class="card">
            <div class="card-header">
                <div><h2>需要关注</h2><p>到期设备与重复拒绝</p></div>
            </div>
            <div class="card-body">
                <?php if ($expiring): ?>
                    <div class="mini-section">
                        <span class="mini-label"><?= icon('calendar', 14) ?> 30 天内到期</span>
                        <?php foreach ($expiring as $device): ?>
                            <?php $days = (int) floor((strtotime((string) $device['expires_at']) - strtotime(date('Y-m-d'))) / 86400); ?>
                            <a class="attention-row" href="<?= e(url('device_edit', ['id' => $device['id']])) ?>">
                                <span>
                                    <strong><?= e($device['label'] !== '' ? $device['label'] : $device['mac']) ?></strong>
                                    <small class="mono"><?= e($device['mac']) ?></small>
                                </span>
                                <span class="badge <?= $days <= 7 ? 'is-danger' : 'is-warning' ?>"><?= $days <= 0 ? '今天' : $days . ' 天' ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php if ($top_rejected): ?>
                    <div class="mini-section">
                        <span class="mini-label"><?= icon('alert', 14) ?> 24h 拒绝最多</span>
                        <?php foreach ($top_rejected as $item): ?>
                            <div class="attention-row">
                                <span><strong class="mono"><?= e($item['username']) ?></strong><small><?= e(relative_time($item['last_attempt'])) ?></small></span>
                                <span class="count-chip"><?= (int) $item['attempts'] ?> 次</span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <?php if (!$expiring && !$top_rejected): ?>
                    <div class="empty-state empty-state-compact">
                        <span class="empty-icon"><?= icon('check', 24) ?></span>
                        <strong>暂时没有需要处理的事项</strong>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <section class="card">
            <div class="card-header">
                <div><h2>最近操作</h2><p>管理员与系统审计</p></div>
                <a class="text-link" href="<?= e(url('audit_logs')) ?>">审计 <?= icon('arrow-right', 15) ?></a>
            </div>
            <div class="card-body audit-mini">
                <?php if ($recent_audit): ?>
                    <?php foreach ($recent_audit as $entry): ?>
                        <div class="audit-row">
                            <span class="audit-dot"></span>
                            <span><strong><?= e($entry['action']) ?></strong><small><?= e($entry['target']) ?> · <?= e(relative_time($entry['created_at'])) ?></small></span>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p class="muted">暂无审计记录。</p>
                <?php endif; ?>
            </div>
        </section>
    </aside>
</div>

<div class="chart-tooltip" id="chart-tooltip" role="tooltip" hidden></div>
