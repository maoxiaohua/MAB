<?php
$isPreview = $stage === 'preview';
$validRows = $preview_rows ?? [];
$errorRows = $errors ?? [];
?>
<div class="page-head">
    <div class="page-head-copy">
        <a class="back-link" href="<?= e(url('nas')) ?>"><?= icon('arrow-left', 15) ?> 返回交换机列表</a>
        <h1>批量导入交换机</h1>
        <p>一次登记多台 RADIUS 客户端，并自动生成随机共享密钥。</p>
    </div>
</div>

<?php if (!$isPreview): ?>
    <div class="import-layout">
        <div class="form-main">
            <form method="post" action="<?= e(url('nas_import')) ?>" enctype="multipart/form-data" class="card">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="preview">
                <div class="card-header"><div><h2>上传交换机清单</h2><p>支持 CSV 文件或直接粘贴，最多 5000 行</p></div></div>
                <div class="card-body">
                    <div class="upload-zone">
                        <span class="upload-icon"><?= icon('upload', 26) ?></span>
                        <label for="csv_file">选择 CSV / TXT 文件</label>
                        <input type="file" id="csv_file" name="csv_file" accept=".csv,.txt,text/csv,text/plain">
                        <span class="field-help">文件优先于下方粘贴内容；支持 UTF-8 与 GB18030 编码。</span>
                    </div>
                    <div class="field">
                        <label for="csv_text">或粘贴交换机清单</label>
                        <textarea id="csv_text" name="csv_text" rows="10" class="mono" placeholder="192.168.10.1,core-sw-01,cisco_ios,,核心交换机,GigabitEthernet1/0/1-24,A栋3F&#10;192.168.10.2,edge-sw-01,h3c,,接入交换机,GigabitEthernet1/0/1 to GigabitEthernet1/0/24,B栋2F"></textarea>
                        <span class="field-help">每行一台交换机；密钥列留空会自动生成 32 位随机值。</span>
                    </div>
                </div>
                <div class="form-actions">
                    <a class="btn btn-secondary" href="<?= e(url('nas')) ?>">取消</a>
                    <button class="btn btn-primary" type="submit"><?= icon('upload', 17) ?> 预览导入</button>
                </div>
            </form>
        </div>

        <aside class="form-side">
            <section class="card">
                <div class="card-header"><div><h2>CSV 列说明</h2><p>带表头时按列名识别，无表头按顺序</p></div></div>
                <div class="card-body">
                    <div class="table-wrap">
                        <table class="mini-table">
                            <thead><tr><th>顺序</th><th>含义</th><th>必填</th></tr></thead>
                            <tbody>
                            <tr><td>1</td><td>交换机 IP / CIDR</td><td>是</td></tr>
                            <tr><td>2</td><td>设备短名</td><td>否</td></tr>
                            <tr><td>3</td><td>厂商标识</td><td>否</td></tr>
                            <tr><td>4</td><td>共享密钥</td><td>否</td></tr>
                            <tr><td>5</td><td>描述</td><td>否</td></tr>
                            <tr><td>6</td><td>端口范围</td><td>否</td></tr>
                            <tr><td>7</td><td>安装位置</td><td>否</td></tr>
                            <tr><td>8</td><td>内部备注</td><td>否</td></tr>
                            <tr><td>9</td><td>Message-Authenticator 校验（yes/no）</td><td>否，默认 yes</td></tr>
                            </tbody>
                        </table>
                    </div>
                    <p class="field-help">可用厂商标识：<code>cisco_ios</code>、<code>h3c</code>、<code>huawei</code>、<code>aruba_os_switch</code>、<code>aruba_cx</code>、<code>ruijie</code>、<code>juniper</code>、<code>generic</code>。</p>
                </div>
            </section>
            <section class="card card-hint">
                <div class="card-body">
                    <span class="hint-icon"><?= icon('info', 20) ?></span>
                    <h3>导入后立即生效</h3>
                    <p>导入会写入 <code>nas</code> 表并自动刷新动态客户端缓存，无需重启 FreeRADIUS。默认启用 Message-Authenticator 校验；旧交换机可在第 9 列填 <code>no</code> 或在编辑页切换兼容模式。</p>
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
    ?>
    <div class="import-summary">
        <div class="summary-tile"><span>可导入</span><strong><?= $validCount - $existingRows ?></strong><small>台交换机</small></div>
        <div class="summary-tile"><span>已存在跳过</span><strong><?= $existingRows ?></strong><small>台</small></div>
        <div class="summary-tile"><span>格式错误</span><strong><?= count($errorRows) ?></strong><small>行</small></div>
    </div>

    <?php if ($errorRows): ?>
        <section class="card">
            <div class="card-header"><div><h2>未导入的行</h2><p>请修正后重新上传，或先只导入有效行</p></div></div>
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
        <div class="card-header">
            <div><h2>交换机预览</h2><p>密钥将在提交时写入数据库；已存在的 IP 自动跳过</p></div>
        </div>
        <?php if ($validRows): ?>
            <div class="table-wrap preview-table">
                <table class="data-table">
                    <thead><tr><th>行</th><th>IP / CIDR</th><th>短名</th><th>厂商</th><th>共享密钥</th><th>MA 校验</th><th>端口范围</th><th>状态</th></tr></thead>
                    <tbody>
                    <?php foreach ($validRows as $row): ?>
                        <tr>
                            <td class="mono muted"><?= (int) $row['line'] ?></td>
                            <td class="mono"><?= e($row['nasname']) ?></td>
                            <td class="mono"><?= e($row['shortname']) ?></td>
                            <td><?= e(SwitchConfig::label((string) $row['vendor'])) ?></td>
                            <td class="mono muted"><?= e(mask_secret((string) $row['secret'])) ?></td>
                            <td><?= (($row['require_ma'] ?? 'yes') === 'no') ? '<span class="badge is-warning">兼容</span>' : '<span class="badge is-success">要求</span>' ?></td>
                            <td class="mono muted small"><?= e($row['port_range']) ?></td>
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
                    <a class="btn btn-secondary" href="<?= e(url('nas_import')) ?>">重新选择</a>
                    <form method="post" action="<?= e(url('nas_import')) ?>" data-confirm="确认导入这些交换机？">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="commit">
                        <input type="hidden" name="token" value="<?= e($token) ?>">
                        <button class="btn btn-primary" type="submit" <?= ($validCount - $existingRows) <= 0 ? 'disabled' : '' ?>><?= icon('check', 17) ?> 确认导入 <?= $validCount - $existingRows ?> 台</button>
                    </form>
                </div>
            </div>
        <?php else: ?>
            <div class="empty-state empty-state-compact">
                <span class="empty-icon"><?= icon('alert', 26) ?></span>
                <strong>没有可导入的数据</strong>
                <p>请检查 IP、必填列和厂商标识后重试。</p>
                <a class="btn btn-secondary" href="<?= e(url('nas_import')) ?>">返回重新上传</a>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>
