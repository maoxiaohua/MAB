<?php
$isPreview = $stage === 'preview';
$validRows = $preview_rows ?? [];
$errorRows = $errors ?? [];
?>
<div class="page-head">
    <div class="page-head-copy">
        <a class="back-link" href="<?= e(url('devices')) ?>"><?= icon('arrow-left', 15) ?> 返回 MAC 列表</a>
        <h1>批量导入 MAC</h1>
        <p>从 CSV 或粘贴清单批量登记终端，自动规范化 MAC 并跳过重复记录。</p>
    </div>
</div>

<?php if (!$isPreview): ?>
    <div class="import-layout">
        <div class="form-main">
            <form method="post" action="<?= e(url('devices_import')) ?>" enctype="multipart/form-data" class="card">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="preview">
                <div class="card-header"><div><h2>上传 MAC 清单</h2><p>支持 CSV 文件或直接粘贴，最多 5000 行</p></div></div>
                <div class="card-body">
                    <div class="form-grid">
                        <div class="field field-span-2">
                            <label for="default_group_id">默认策略分组</label>
                            <select id="default_group_id" name="default_group_id">
                                <option value="">不绑定分组</option>
                                <?php foreach ($groups as $group): ?>
                                    <option value="<?= (int) $group['id'] ?>" <?= $default && (int) $default['id'] === (int) $group['id'] ? 'selected' : '' ?>>
                                        <?= e($group['label']) ?><?= $group['vlan_id'] ? ' · VLAN ' . (int) $group['vlan_id'] : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <span class="field-help">CSV 中如有“分组”列，以行内分组为准；行内分组必须已存在。</span>
                        </div>
                    </div>

                    <div class="upload-zone">
                        <span class="upload-icon"><?= icon('upload', 26) ?></span>
                        <label for="csv_file">选择 CSV / TXT 文件</label>
                        <input type="file" id="csv_file" name="csv_file" accept=".csv,.txt,text/csv,text/plain">
                        <span class="field-help">文件优先于下方粘贴内容；支持 UTF-8 与 GB18030 编码。</span>
                    </div>

                    <div class="field">
                        <label for="csv_text">或粘贴 MAC 清单</label>
                        <textarea id="csv_text" name="csv_text" rows="11" class="mono" placeholder="AA:BB:CC:DD:EE:FF,前台打印机,MAB-Devices,2027-12-31,HP&#10;00-1A-2B-3C-4D-5E,会议室电视&#10;aabb.ccdd.eeff"></textarea>
                        <span class="field-help">只填 MAC 也可导入，将使用上方默认分组；日期可留空表示长期有效。</span>
                    </div>
                </div>
                <div class="form-actions">
                    <a class="btn btn-secondary" href="<?= e(url('devices')) ?>">取消</a>
                    <button class="btn btn-primary" type="submit"><?= icon('upload', 17) ?> 预览导入</button>
                </div>
            </form>
        </div>

        <aside class="form-side">
            <section class="card">
                <div class="card-header"><div><h2>CSV 列说明</h2><p>有表头时按列名识别，无表头按顺序</p></div></div>
                <div class="card-body">
                    <div class="table-wrap">
                        <table class="mini-table">
                            <thead><tr><th>顺序</th><th>含义</th><th>必填</th></tr></thead>
                            <tbody>
                            <tr><td>1</td><td>MAC 地址</td><td>是</td></tr>
                            <tr><td>2</td><td>备注名称</td><td>否</td></tr>
                            <tr><td>3</td><td>分组标识或显示名</td><td>否</td></tr>
                            <tr><td>4</td><td>到期日期</td><td>否</td></tr>
                            <tr><td>5</td><td>设备厂商</td><td>否</td></tr>
                            <tr><td>6</td><td>内部备注</td><td>否</td></tr>
                            </tbody>
                        </table>
                    </div>
                    <p class="field-help">也支持表头：<code>mac,label,group,expires,vendor,notes</code>。组播 MAC 会被拒绝。</p>
                </div>
            </section>
            <section class="card card-hint">
                <div class="card-body">
                    <span class="hint-icon"><?= icon('shield', 20) ?></span>
                    <h3>导入后即时可用</h3>
                    <p>MAC 设备写入的是 <code>radcheck</code> 与 <code>radusergroup</code>，不依赖 FreeRADIUS 重启。已存在的 MAC 会跳过，不会覆盖现有策略。</p>
                </div>
            </section>
        </aside>
    </div>
<?php else: ?>
    <?php
    $validCount = count($validRows);
    $existingRows = 0;
    foreach ($validRows as $r) {
        if (!empty($r['existing_id'])) {
            $existingRows++;
        }
    }
    $newRows = $validCount - $existingRows;
    ?>
    <div class="import-summary">
        <div class="summary-tile"><span>可导入</span><strong><?= $newRows ?></strong><small>台设备</small></div>
        <div class="summary-tile"><span>已存在跳过</span><strong><?= $existingRows ?></strong><small>台</small></div>
        <div class="summary-tile"><span>格式错误</span><strong><?= count($errorRows) ?></strong><small>行</small></div>
    </div>

    <?php if ($errorRows): ?>
        <section class="card">
            <div class="card-header"><div><h2>未导入的行</h2><p>请修正后重新上传，或只导入有效行</p></div></div>
            <div class="table-wrap">
                <table class="data-table compact-table">
                    <thead><tr><th>行号</th><th>原因</th></tr></thead>
                    <tbody>
                    <?php foreach ($errorRows as $error): ?>
                        <tr><td class="mono"><?= (int) $error['line'] ?></td><td class="text-danger"><?= e($error['message']) ?></td></tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>

    <section class="card">
        <div class="card-header"><div><h2>MAC 预览</h2><p>确认后再写入 FreeRADIUS 授权表</p></div></div>
        <?php if ($validRows): ?>
            <div class="table-wrap preview-table">
                <table class="data-table">
                    <thead><tr><th>行</th><th>MAC 地址</th><th>备注</th><th>分组</th><th>到期</th><th>厂商</th><th>状态</th></tr></thead>
                    <tbody>
                    <?php
                    $groupLabels = [];
                    foreach ($groups as $group) {
                        $groupLabels[(int) $group['id']] = (string) $group['label'];
                    }
                    ?>
                    <?php foreach ($validRows as $row): ?>
                        <tr>
                            <td class="mono muted"><?= (int) $row['line'] ?></td>
                            <td class="mono"><?= e($row['mac']) ?></td>
                            <td><?= e($row['label'] !== '' ? $row['label'] : '—') ?></td>
                            <td><?= e($row['group_id'] ? ($groupLabels[(int) $row['group_id']] ?? '未知分组') : '未分组') ?></td>
                            <td class="muted"><?= $row['expires_at'] ? e(format_date($row['expires_at'])) : '长期' ?></td>
                            <td class="muted"><?= e($row['vendor'] !== '' ? $row['vendor'] : '—') ?></td>
                            <td>
                                <?php if (!empty($row['existing_id'])): ?>
                                    <span class="badge is-muted">已存在，跳过</span>
                                <?php else: ?>
                                    <span class="badge is-success">将导入</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="card-footer split-footer">
                <span class="muted">共 <?= $validCount ?> 行有效数据<?= ($parsed['truncated'] ?? false) ? '（错误列表已截断）' : '' ?></span>
                <div class="form-actions-inline">
                    <a class="btn btn-secondary" href="<?= e(url('devices_import')) ?>">重新选择</a>
                    <form method="post" action="<?= e(url('devices_import')) ?>" data-confirm="确认导入这些 MAC 设备？">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="commit">
                        <input type="hidden" name="token" value="<?= e($token) ?>">
                        <button class="btn btn-primary" type="submit" <?= $newRows <= 0 ? 'disabled' : '' ?>><?= icon('check', 17) ?> 确认导入 <?= $newRows ?> 台</button>
                    </form>
                </div>
            </div>
        <?php else: ?>
            <div class="empty-state empty-state-compact">
                <span class="empty-icon"><?= icon('alert', 26) ?></span>
                <strong>没有可导入的数据</strong>
                <p>请检查 MAC、分组和日期格式后重试。</p>
                <a class="btn btn-secondary" href="<?= e(url('devices_import')) ?>">返回重新上传</a>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>
