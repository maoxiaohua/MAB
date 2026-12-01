<?php
$hasRows = (bool) $nas_rows;
?>
<div class="page-head">
    <div class="page-head-copy">
        <span class="eyebrow">RADIUS Clients</span>
        <h1>交换机 / NAS</h1>
        <p>管理接入 FreeRADIUS 的交换机客户端，并生成厂商专用的 MAB 配置。</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-secondary" href="<?= e(url('nas_import')) ?>"><?= icon('upload', 17) ?> 批量导入</a>
        <a class="btn btn-primary" href="<?= e(url('nas_new')) ?>"><?= icon('plus', 17) ?> 添加交换机</a>
    </div>
</div>

<div class="info-banner">
    <span class="info-banner-icon"><?= icon('info', 19) ?></span>
    <div>
        <strong>NAS 客户端按源 IP 动态加载，保存即生效</strong>
        <p>FreeRADIUS 收到未知来源的请求时，会实时从 SQL <code>nas</code> 表查找客户端并校验共享密钥。新增、修改或删除交换机后，管理台会自动清理缓存，无需重启 FreeRADIUS。</p>
    </div>
    <a class="text-link" href="<?= e(url('settings')) ?>">系统状态</a>
</div>

<section class="card filter-card">
    <form class="filter-bar" method="get" action="<?= e(base_url()) ?>">
        <input type="hidden" name="r" value="nas">
        <div class="search-field">
            <span><?= icon('search', 17) ?></span>
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="搜索 IP、短名、位置或描述" aria-label="搜索交换机">
        </div>
        <button class="btn btn-secondary" type="submit"><?= icon('search', 16) ?> 搜索</button>
        <?php if ($q !== ''): ?><a class="btn btn-ghost" href="<?= e(url('nas')) ?>">重置</a><?php endif; ?>
    </form>
</section>

<?php if ($hasRows): ?>
    <form method="get" action="<?= e(base_url()) ?>" id="nas-bundle-form">
        <input type="hidden" name="r" value="nas_bundle">
        <section class="card">
            <div class="bulk-bar">
                <label class="checkbox-inline">
                    <input type="checkbox" id="select-all-nas" data-check-all="nas-table">
                    <span>全选</span>
                </label>
                <span class="bulk-hint"><?= icon('lock', 14) ?> 导出文件包含共享密钥，请妥善保管</span>
                <div class="bulk-actions">
                    <button class="btn btn-secondary btn-sm" type="submit"><?= icon('download', 16) ?> 下载所选配置</button>
                </div>
            </div>
            <div class="table-wrap">
                <table class="data-table" id="nas-table">
                    <thead>
                    <tr>
                        <th class="check-cell"></th>
                        <th>交换机</th>
                        <th>厂商模板</th>
                        <th>位置</th>
                        <th>共享密钥</th>
                        <th>报文校验</th>
                        <th>端口范围</th>
                        <th class="actions-cell">操作</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($nas_rows as $nas): ?>
                        <tr>
                            <td class="check-cell"><input type="checkbox" name="ids[]" value="<?= (int) $nas['id'] ?>" aria-label="选择 <?= e($nas['shortname']) ?>"></td>
                            <td>
                                <div class="entity-cell">
                                    <span class="entity-avatar is-teal"><?= icon('nas', 16) ?></span>
                                    <span>
                                        <a class="entity-name" href="<?= e(url('nas_config', ['id' => $nas['id']])) ?>"><?= e($nas['shortname'] !== '' ? $nas['shortname'] : '未命名交换机') ?></a>
                                        <small class="mono"><?= e($nas['nasname']) ?></small>
                                    </span>
                                </div>
                                <?php if (!empty($nas['description'])): ?><small class="row-description"><?= e($nas['description']) ?></small><?php endif; ?>
                            </td>
                            <td><span class="badge is-neutral"><?= e($vendor_labels[$nas['vendor']] ?? $nas['vendor']) ?></span></td>
                            <td class="muted"><?= $nas['location'] !== '' ? e($nas['location']) : '—' ?></td>
                            <td class="mono muted"><?= e(mask_secret((string) $nas['secret'])) ?></td>
                            <td>
                                <?php if (($nas['require_ma'] ?? 'auto') === 'no'): ?>
                                    <span class="badge is-warning">兼容模式</span>
                                <?php else: ?>
                                    <span class="badge is-success">MA 校验</span>
                                <?php endif; ?>
                            </td>
                            <td class="mono muted small"><?= $nas['port_range'] !== '' ? e($nas['port_range']) : '默认' ?></td>
                            <td class="actions-cell">
                                <a class="btn btn-ghost btn-sm" href="<?= e(url('nas_config', ['id' => $nas['id']])) ?>"><?= icon('key', 15) ?> 配置</a>
                                <a class="icon-btn" href="<?= e(url('nas_edit', ['id' => $nas['id']])) ?>" title="编辑交换机"><?= icon('edit', 17) ?></a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="card-footer"><?= pagination_html($pager, 'nas', $q !== '' ? ['q' => $q] : []) ?></div>
        </section>
    </form>
<?php else: ?>
    <section class="card">
        <div class="empty-state">
            <span class="empty-icon"><?= icon('nas', 32) ?></span>
            <h2><?= $q !== '' ? '没有找到匹配的交换机' : '还没有接入交换机' ?></h2>
            <p><?= $q !== '' ? '尝试更换关键词，或清空搜索条件。' : '添加交换机后，管理台会自动生成对应厂商的 MAB 配置命令。' ?></p>
            <div class="empty-actions">
                <?php if ($q !== ''): ?><a class="btn btn-secondary" href="<?= e(url('nas')) ?>">清空搜索</a><?php endif; ?>
                <a class="btn btn-primary" href="<?= e(url('nas_new')) ?>"><?= icon('plus', 17) ?> 添加交换机</a>
                <a class="btn btn-secondary" href="<?= e(url('nas_import')) ?>"><?= icon('upload', 17) ?> 批量导入</a>
            </div>
        </div>
    </section>
<?php endif; ?>

<section class="card help-card">
    <div class="card-header"><div><h2>接入流程</h2><p>从添加到交换机上线只需要三步</p></div></div>
    <div class="card-body">
        <ol class="steps-list">
            <li><span class="step-number">1</span><div><strong>登记交换机 IP、密钥和校验模式</strong><p>支持单地址或 IPv4/CIDR；默认要求 Message-Authenticator，旧设备可切换兼容模式。</p></div></li>
            <li><span class="step-number">2</span><div><strong>立即生成并下发配置</strong><p>保存后动态客户端即时生效，无需重启 FreeRADIUS。按厂商模板调整接口后下发到交换机。</p></div></li>
            <li><span class="step-number">3</span><div><strong>添加 MAC 并观察认证</strong><p>把终端加入 MAC 白名单或策略组，接入端口后在认证日志确认 Access-Accept 与 VLAN。</p></div></li>
        </ol>
    </div>
</section>
