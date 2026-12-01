<?php
$isEdit = $mode === 'edit';
$status = (string) ($old['status'] ?? 'active');
$selectedGroup = (string) ($old['group_id'] ?? '');
$history = $history ?? [];
?>
<div class="page-head">
    <div class="page-head-copy">
        <a class="back-link" href="<?= e(url('devices')) ?>"><?= icon('arrow-left', 15) ?> 返回 MAC 列表</a>
        <h1><?= $isEdit ? '编辑 MAC 设备' : '添加 MAC 设备' ?></h1>
        <p><?= $isEdit ? '调整策略分组、状态和有效期；MAC 地址创建后不可修改。' : '登记终端 MAC 并绑定准入策略，保存后即可参与 MAB 认证。' ?></p>
    </div>
    <?php if ($isEdit): ?>
        <div class="page-actions">
            <a class="btn btn-secondary" href="<?= e(url('auth_logs', ['q' => $old['mac'] ?? ''])) ?>"><?= icon('activity', 16) ?> 查看认证日志</a>
        </div>
    <?php endif; ?>
</div>

<?php if ($errors): ?>
    <div class="alert alert-error">
        <span><?= icon('alert', 18) ?></span>
        <div>
            <strong>请修正以下问题</strong>
            <ul><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul>
        </div>
    </div>
<?php endif; ?>

<div class="form-layout">
    <div class="form-main">
        <form method="post" action="<?= e(url($isEdit ? 'device_edit' : 'device_new', $isEdit ? ['id' => $device['id']] : [])) ?>" class="card" id="device-form">
            <?= csrf_field() ?>
            <div class="card-header">
                <div><h2>设备信息</h2><p>带 <span class="required-mark">*</span> 的字段为必填</p></div>
            </div>
            <div class="card-body">
                <div class="form-grid">
                    <div class="field field-span-2">
                        <label for="mac">MAC 地址 <span class="required-mark">*</span></label>
                        <?php if ($isEdit): ?>
                            <div class="input-wrap">
                                <span class="input-icon"><?= icon('devices', 17) ?></span>
                                <input class="mono" type="text" id="mac" value="<?= e($old['mac'] ?? '') ?>" readonly>
                            </div>
                            <span class="field-help">MAC 地址作为 RADIUS 用户标识，创建后不可修改。</span>
                        <?php else: ?>
                            <div class="input-wrap">
                                <span class="input-icon"><?= icon('devices', 17) ?></span>
                                <input class="mono" type="text" id="mac" name="mac" value="<?= e($old['mac'] ?? '') ?>" placeholder="例如 AA:BB:CC:DD:EE:FF" autocomplete="off" required>
                            </div>
                            <span class="field-help">支持冒号、横线、点分 Cisco 格式或 12 位裸 MAC，保存时自动规范化。</span>
                        <?php endif; ?>
                    </div>

                    <div class="field">
                        <label for="label">备注名称</label>
                        <input type="text" id="label" name="label" value="<?= e($old['label'] ?? '') ?>" maxlength="120" placeholder="例如 前台打印机">
                    </div>
                    <div class="field">
                        <label for="vendor">设备厂商</label>
                        <input type="text" id="vendor" name="vendor" value="<?= e($old['vendor'] ?? '') ?>" maxlength="64" placeholder="例如 HP / 海康威视">
                    </div>

                    <div class="field">
                        <label for="group_id">策略分组</label>
                        <select id="group_id" name="group_id">
                            <option value="">不绑定分组</option>
                            <?php foreach ($groups as $group): ?>
                                <option value="<?= (int) $group['id'] ?>" <?= $selectedGroup === (string) $group['id'] ? 'selected' : '' ?>>
                                    <?= e($group['label']) ?><?= $group['vlan_id'] ? ' · VLAN ' . (int) $group['vlan_id'] : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <span class="field-help">分组决定回传给交换机的 VLAN 和超时属性。<a href="<?= e(url('groups')) ?>">管理分组</a></span>
                    </div>
                    <div class="field">
                        <label for="status">准入状态</label>
                        <select id="status" name="status">
                            <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>启用</option>
                            <option value="disabled" <?= $status === 'disabled' ? 'selected' : '' ?>>停用</option>
                            <option value="expired" <?= $status === 'expired' ? 'selected' : '' ?>>已到期</option>
                        </select>
                        <span class="field-help">只有“启用”的设备会写入 RADIUS 授权记录。</span>
                    </div>

                    <div class="field">
                        <label for="expires_at">到期日期</label>
                        <input type="date" id="expires_at" name="expires_at" value="<?= e($old['expires_at'] ?? '') ?>">
                        <span class="field-help">留空表示长期有效；到期后系统将自动移除授权。</span>
                    </div>
                    <div class="field field-span-2">
                        <label for="notes">内部备注</label>
                        <textarea id="notes" name="notes" rows="4" maxlength="500" placeholder="安装位置、责任人或其他说明"><?= e($old['notes'] ?? '') ?></textarea>
                    </div>
                </div>
            </div>
            <div class="form-actions">
                <a class="btn btn-secondary" href="<?= e(url('devices')) ?>">取消</a>
                <button class="btn btn-primary" type="submit"><?= icon($isEdit ? 'check' : 'plus', 17) ?> <?= $isEdit ? '保存修改' : '添加设备' ?></button>
            </div>
        </form>

        <?php if ($isEdit): ?>
            <section class="card">
                <div class="card-header">
                    <div><h2>最近认证记录</h2><p>该 MAC 最近 20 次 MAB 请求</p></div>
                    <a class="text-link" href="<?= e(url('auth_logs', ['q' => $device['mac']])) ?>">查看全部</a>
                </div>
                <?php if ($history): ?>
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead><tr><th>时间</th><th>结果</th><th>来源 NAS</th><th>接入 MAC</th></tr></thead>
                            <tbody>
                            <?php
                            $nasNames = [];
                            foreach (Db::all('SELECT nasname, shortname FROM nas') as $nasRow) {
                                $nasNames[(string) $nasRow['nasname']] = (string) $nasRow['shortname'];
                            }
                            ?>
                            <?php foreach ($history as $log): ?>
                                <?php $accepted = $log['reply'] === 'Access-Accept'; ?>
                                <tr>
                                    <td class="nowrap muted"><?= e(format_dt($log['authdate'])) ?></td>
                                    <td><span class="badge <?= $accepted ? 'is-success' : 'is-danger' ?>"><?= $accepted ? '通过' : '拒绝' ?></span></td>
                                    <td class="muted"><?= !empty($log['nasipaddress']) ? e($nasNames[$log['nasipaddress']] ?? $log['nasipaddress']) : '—' ?></td>
                                    <td class="mono muted"><?= e($log['callingstationid'] ?: '—') ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <div class="empty-state empty-state-compact">
                        <span class="empty-icon"><?= icon('activity', 24) ?></span>
                        <strong>还没有该设备的认证记录</strong>
                    </div>
                <?php endif; ?>
            </section>
        <?php endif; ?>
    </div>

    <aside class="form-side">
        <section class="card">
            <div class="card-header"><div><h2>RADIUS 授权</h2><p>MAB 数据同步状态</p></div></div>
            <div class="card-body">
                <div class="sync-state <?= $isEdit && ($device['status'] ?? '') === 'active' ? 'is-ok' : 'is-neutral' ?>">
                    <span class="sync-icon"><?= icon($isEdit && ($device['status'] ?? '') === 'active' ? 'check' : 'lock', 22) ?></span>
                    <div>
                        <strong><?= $isEdit && ($device['status'] ?? '') === 'active' ? '已写入 FreeRADIUS' : ($isEdit ? '当前未授权' : '保存后自动写入') ?></strong>
                        <span><?= $isEdit && ($device['status'] ?? '') === 'active' ? 'radcheck 中存在 Auth-Type := Accept' : '停用、到期或不绑定分组的设备不会获得授权' ?></span>
                    </div>
                </div>
                <ul class="info-list">
                    <li><span>认证方式</span><strong>MAB / Auth-Type Accept</strong></li>
                    <li><span>授权依据</span><strong>MAC 白名单</strong></li>
                    <li><span>VLAN 下发</span><strong>由策略分组控制</strong></li>
                    <li><span>属性生效</span><strong>新认证即时生效</strong></li>
                </ul>
                <?php if ($isEdit): ?>
                    <div class="meta-list">
                        <span>创建于 <?= e(format_dt($device['created_at'])) ?></span>
                        <span>更新于 <?= e(format_dt($device['updated_at'])) ?></span>
                    </div>
                <?php endif; ?>
            </div>
        </section>

        <section class="card card-hint">
            <div class="card-body">
                <span class="hint-icon"><?= icon('info', 20) ?></span>
                <h3>MAB 工作方式</h3>
                <p>交换机在端口上代替终端提交 MAC。FreeRADIUS 将 MAC 规范化为 <code>AA:BB:CC:DD:EE:FF</code> 后查询 SQL，成功时返回 Access-Accept 与分组 VLAN 属性。终端本身无需安装任何客户端。</p>
            </div>
        </section>

        <?php if ($isEdit): ?>
            <section class="card danger-zone">
                <div class="card-body">
                    <h3>删除设备</h3>
                    <p>将同时删除 MAC 白名单记录及其 FreeRADIUS 授权行，操作不可撤销。</p>
                    <form method="post" action="<?= e(url('device_edit', ['id' => $device['id']])) ?>" data-confirm="确认删除该设备和它的 RADIUS 授权记录？">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete">
                        <button class="btn btn-danger btn-sm" type="submit"><?= icon('trash', 16) ?> 删除设备</button>
                    </form>
                </div>
            </section>
        <?php endif; ?>
    </aside>
</div>
