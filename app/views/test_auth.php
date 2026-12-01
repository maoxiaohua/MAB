<?php
$result = $test['result'] ?? null;
$accepted = $result === 'accept';
$rejected = $result === 'reject';
?>
<div class="page-head">
    <div class="page-head-copy">
        <span class="eyebrow">MAB Diagnostics</span>
        <h1>认证测试</h1>
        <p>从管理服务器本机发起一次 MAB 请求，验证 MAC 白名单和返回属性。</p>
    </div>
    <div class="page-actions">
        <a class="btn btn-secondary" href="<?= e(url('auth_logs')) ?>"><?= icon('activity', 16) ?> 认证日志</a>
    </div>
</div>

<div class="test-layout">
    <div class="test-main">
        <section class="card">
            <div class="card-header"><div><h2>发起测试认证</h2><p>使用本机 localhost RADIUS 客户端，Service-Type=Call-Check</p></div></div>
            <div class="card-body">
                <form method="post" action="<?= e(url('test_auth')) ?>" class="test-form">
                    <?= csrf_field() ?>
                    <div class="field grow">
                        <label for="mac">MAC 地址</label>
                        <div class="input-wrap">
                            <span class="input-icon"><?= icon('wifi', 17) ?></span>
                            <input class="mono" type="text" id="mac" name="mac" value="<?= e($mac_input) ?>" placeholder="AA:BB:CC:DD:EE:FF" list="mac-samples" autocomplete="off" required autofocus>
                            <datalist id="mac-samples">
                                <?php foreach ($samples as $sample): ?>
                                    <option value="<?= e($sample['mac']) ?>"><?= e($sample['label'] !== '' ? $sample['label'] : '已登记设备') ?></option>
                                <?php endforeach; ?>
                            </datalist>
                        </div>
                        <span class="field-help">测试请求会写入认证日志，但不会影响终端真实连接。</span>
                    </div>
                    <button class="btn btn-primary" type="submit"><?= icon('test', 17) ?> 发送认证</button>
                </form>
                <?php if ($error): ?>
                    <div class="alert alert-error alert-compact"><span><?= icon('alert', 17) ?></span><div><?= e($error) ?></div></div>
                <?php endif; ?>
            </div>
        </section>

        <?php if ($test): ?>
            <section class="card result-card <?= $accepted ? 'result-accept' : ($rejected ? 'result-reject' : 'result-unknown') ?>">
                <div class="result-hero">
                    <span class="result-icon"><?= icon($accepted ? 'check' : ($rejected ? 'x-circle' : 'alert'), 34) ?></span>
                    <div class="result-copy">
                        <span class="eyebrow">Test Result</span>
                        <h2><?= $accepted ? 'Access-Accept · 通过' : ($rejected ? 'Access-Reject · 拒绝' : '未收到有效响应') ?></h2>
                        <p class="mono"><?= e($mac_input) ?> · <?= e($test['result']) ?></p>
                    </div>
                    <span class="badge <?= $accepted ? 'is-success' : ($rejected ? 'is-danger' : 'is-warning') ?>"><?= $accepted ? '认证通过' : ($rejected ? '认证拒绝' : '检查服务') ?></span>
                </div>
                <div class="card-body">
                    <div class="test-context">
                        <div>
                            <span>设备状态</span>
                            <?php if ($device): ?>
                                <strong><?= e($device['label'] !== '' ? $device['label'] : $device['mac']) ?></strong>
                                <small>已登记 · <?= e(['active' => '启用', 'disabled' => '停用', 'expired' => '已到期'][$device['status']] ?? $device['status']) ?></small>
                            <?php else: ?>
                                <strong>未登记</strong>
                                <small>RADIUS 中不存在该 MAC</small>
                            <?php endif; ?>
                        </div>
                        <div>
                            <span>预期结果</span>
                            <strong><?= $device && $device['status'] === 'active' ? '通过并下发策略' : '拒绝' ?></strong>
                            <small>依据当前数据库状态</small>
                        </div>
                        <div>
                            <span>来源客户端</span>
                            <strong class="mono">127.0.0.1</strong>
                            <small>localhost 测试客户端</small>
                        </div>
                    </div>

                    <?php if ($test['attributes']): ?>
                        <h3 class="section-subtitle">RADIUS 属性</h3>
                        <div class="table-wrap">
                            <table class="data-table compact-table attr-table">
                                <thead><tr><th>属性</th><th>值</th></tr></thead>
                                <tbody>
                                <?php foreach ($test['attributes'] as $attribute): ?>
                                    <tr><td class="mono"><?= e($attribute['name']) ?></td><td class="mono"><?= e($attribute['value']) ?></td></tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>

                    <details class="raw-details">
                        <summary>查看 radclient 原始输出</summary>
                        <pre class="code-block"><code><?= e($test['output']) ?></code></pre>
                    </details>
                </div>
            </section>
        <?php endif; ?>
    </div>

    <aside class="test-side">
        <section class="card card-hint">
            <div class="card-body">
                <span class="hint-icon"><?= icon('info', 20) ?></span>
                <h3>测试原理</h3>
                <p>管理台通过本机 <code>radclient</code> 向 <code>127.0.0.1:1812</code> 发送真实 RADIUS 报文，因此会实际触发 SQL 查询和策略处理。请求会写入认证日志，来源显示为 localhost。</p>
            </div>
        </section>
        <section class="card">
            <div class="card-header"><div><h2>结果判断</h2><p>如何理解测试输出</p></div></div>
            <div class="card-body">
                <ul class="legend-list">
                    <li><span class="badge is-success">通过</span><p>MAC 已启用且被 SQL 授权。若配置了分组，返回中应包含 Tunnel 属性。</p></li>
                    <li><span class="badge is-danger">拒绝</span><p>MAC 不存在、已停用、已到期，或交换机不在允许的客户端列表。</p></li>
                    <li><span class="badge is-warning">无响应</span><p>FreeRADIUS 未运行、配置错误或共享密钥不一致。请检查服务状态。</p></li>
                </ul>
            </div>
        </section>
        <section class="card">
            <div class="card-body">
                <p class="side-copy">本测试只验证服务器侧策略。真实交换机接入还需要检查客户端 IP、共享密钥、MAB 配置和端口状态。</p>
                <a class="btn btn-secondary btn-block" href="<?= e(url('nas')) ?>"><?= icon('nas', 16) ?> 查看交换机配置</a>
            </div>
        </section>
    </aside>
</div>
