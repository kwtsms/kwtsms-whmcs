<?php
declare(strict_types=1);
use WHMCS\Database\Capsule;

// Fetch recent SMS activity (last 8 rows)
$recentLogs = [];
try {
    $recentLogs = Capsule::table('mod_kwtsms_log')
        ->orderBy('created_at', 'desc')
        ->limit(8)
        ->get(['id', 'event', 'phone', 'recipient_type', 'result', 'error_code', 'balance_after', 'created_at'])
        ->toArray();
} catch (\Exception $e) {
    // Table may not exist yet
}

// Count sent/failed today
$sentToday   = 0;
$failedToday = 0;
try {
    $today = date('Y-m-d');
    $sentToday   = Capsule::table('mod_kwtsms_log')->where('result', 'OK')->whereDate('created_at', $today)->count();
    $failedToday = Capsule::table('mod_kwtsms_log')->where('result', '!=', 'OK')->whereDate('created_at', $today)->count();
} catch (\Exception $e) {
    // Ignore
}
?>
<?php include __DIR__ . '/_style.php'; ?>
<?php /* inline colours are var(--kwt-*) tokens from _style.php, light look unchanged */ ?>
<div class="kwt-wrap" dir="<?= $h('dir') ?>" lang="<?= $h('lang_code') ?>">
<?php include __DIR__ . '/_nav.php'; ?>

<?php if (!$isConfigured): ?>
<div class="kwt-alert kwt-alert-info">
    <?= $h('not_configured_alert', '<a href="' . htmlspecialchars($modulelink) . '&tab=settings" style="color:var(--kwt-primary);font-weight:700">' . $h('go_to_settings') . '</a>') ?>
</div>
<?php endif; ?>

<?php if ($loginRefused): ?>
<div class="kwt-alert kwt-alert-danger" id="kwt-login-refused">
    <?= $h('code_err003') ?> <a href="<?= htmlspecialchars($modulelink) ?>&tab=settings" style="color:inherit;font-weight:700"><?= $h('settings_tab_link') ?></a>
</div>
<?php endif; ?>

<?php if ($gateway_enabled !== '1' && $isConfigured): ?>
<div class="kwt-alert kwt-alert-info">
    <?= $h('disabled_alert', '<a href="' . htmlspecialchars($modulelink) . '&tab=settings" style="color:var(--kwt-primary);font-weight:700">' . $h('settings_tab_link') . '</a>') ?>
</div>
<?php endif; ?>

<!-- Stat grid -->
<div class="kwt-stat-grid">
    <div class="kwt-stat">
        <div class="kwt-stat-label"><?= $h('gateway_label') ?></div>
        <div class="kwt-stat-value" style="font-size:14px;margin-top:4px">
            <?php if ($gateway_enabled === '1'): ?>
                <span class="kwt-badge kwt-badge-on"><?= $h('active') ?></span>
            <?php else: ?>
                <span class="kwt-badge kwt-badge-off"><?= $h('disabled') ?></span>
            <?php endif; ?>
        </div>
    </div>
    <div class="kwt-stat">
        <div class="kwt-stat-label"><?= $h('test_mode_label') ?></div>
        <div class="kwt-stat-value" style="font-size:14px;margin-top:4px">
            <?php if ($test_mode === '1'): ?>
                <span class="kwt-badge kwt-badge-test"><?= $h('on_badge') ?></span>
            <?php else: ?>
                <span class="kwt-badge kwt-badge-warn"><?= $h('off_badge') ?></span>
            <?php endif; ?>
        </div>
    </div>
    <div class="kwt-stat">
        <div class="kwt-stat-label"><?= $h('balance_label') ?></div>
        <div class="kwt-stat-value"><?= $last_balance !== '' ? number_format((float) $last_balance, 2) : '-' ?></div>
        <div style="font-size:11px;color:var(--kwt-text-faint);margin-top:4px"><?= $h('credits_label') ?></div>
    </div>
    <div class="kwt-stat">
        <div class="kwt-stat-label"><?= $h('sent_today') ?></div>
        <div class="kwt-stat-value"><?= $sentToday ?></div>
    </div>
    <div class="kwt-stat">
        <div class="kwt-stat-label"><?= $h('failed_today') ?></div>
        <div class="kwt-stat-value" style="<?= $failedToday > 0 ? 'color:var(--kwt-danger)' : '' ?>"><?= $failedToday ?></div>
    </div>
    <div class="kwt-stat">
        <div class="kwt-stat-label"><?= $h('last_sync_label') ?></div>
        <div class="kwt-stat-value" style="font-size:13px"><span class="kwt-ltr"><?= $last_sync !== '' ? date($lang['date_time_comma'], strtotime($last_sync)) : '-' ?></span></div>
    </div>
</div>

<!-- Quick Actions -->
<div class="kwt-card">
    <div class="kwt-card-title"><?= $h('quick_actions') ?></div>
    <div class="kwt-actions-row">
        <button class="btn-kwt-outline" id="kwt-btn-sync" data-kwt-need="sync" onclick="kwtQuickSync()" <?= !$isConfigured ? 'disabled title="' . $h('configure_first') . '"' : '' ?>>
            <?= $h('sync_now') ?>
        </button>
        <?php if ($gateway_enabled === '1'): ?>
        <button class="btn-kwt-muted" onclick="kwtToggleGateway('0')"><?= $h('disable_gateway') ?></button>
        <?php else: ?>
        <button class="btn-kwt" onclick="kwtToggleGateway('1')" <?= !$isConfigured ? 'disabled title="' . $h('configure_first') . '"' : '' ?>><?= $h('enable_gateway') ?></button>
        <?php endif; ?>
        <a href="<?= htmlspecialchars($modulelink) ?>&tab=settings" class="btn-kwt-muted"><?= $h('settings_tab_link') ?></a>
        <a href="<?= htmlspecialchars($modulelink) ?>&tab=logs" class="btn-kwt-muted"><?= $h('view_all_logs') ?></a>
    </div>
    <div id="kwt-dash-msg" class="kwt-msg"></div>
</div>

<!-- Recent Activity -->
<div class="kwt-card">
    <div class="kwt-card-title"><?= $h('recent_activity') ?></div>
    <?php if (empty($recentLogs)): ?>
    <p style="color:var(--kwt-text-muted);font-size:13px;margin:0"><?= $h('no_activity') ?></p>
    <?php else: ?>
    <div style="overflow-x:auto">
    <table class="kwt-table">
        <thead>
            <tr>
                <th><?= $h('log_col_time') ?></th>
                <th><?= $h('log_col_event') ?></th>
                <th><?= $h('log_col_phone') ?></th>
                <th><?= $h('log_col_type') ?></th>
                <th><?= $h('log_col_result') ?></th>
                <th><?= $h('log_col_balance') ?></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($recentLogs as $row): ?>
            <tr>
                <td style="color:var(--kwt-text-muted);white-space:nowrap"><span class="kwt-ltr"><?= htmlspecialchars(date($lang['date_time'], strtotime($row->created_at))) ?></span></td>
                <td><code style="font-size:11px;color:var(--kwt-text-2)" dir="ltr"><?= htmlspecialchars($row->event) ?></code></td>
                <td style="font-family:monospace;font-size:12px"><span class="kwt-ltr"><?= htmlspecialchars($row->phone) ?></span></td>
                <td>
                    <?php if ($row->recipient_type === 'admin'): ?>
                        <span class="kwt-badge kwt-badge-test" style="font-size:10px"><?= $h('type_admin') ?></span>
                    <?php else: ?>
                        <span style="font-size:11px;color:var(--kwt-text-muted)"><?= $h('type_customer') ?></span>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if ($row->result === 'OK'): ?>
                        <span class="kwt-result-ok"><?= $h('result_ok') ?></span>
                    <?php else: ?>
                        <span class="kwt-result-err" title="<?= htmlspecialchars($row->error_code ?? '') ?>"><?= $h('result_fail') ?></span>
                        <?php if ($row->error_code): ?>
                            <span style="font-size:11px;color:var(--kwt-text-faint);margin-inline-start:4px" dir="ltr"><?= htmlspecialchars($row->error_code) ?></span>
                        <?php endif; ?>
                    <?php endif; ?>
                </td>
                <td style="font-size:12px;color:var(--kwt-text-muted)"><?= $row->balance_after !== null ? number_format((float) $row->balance_after, 2) : '-' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</div>

<!-- Gateway info footer -->
<?php if ($isConfigured && !$loginRefused): ?>
<div style="font-size:12px;color:var(--kwt-text-faint);padding:0 4px">
    <?= $h('connected_as') ?> <strong class="kwt-ltr" style="color:var(--kwt-text)"><?= htmlspecialchars($api_username) ?></strong>
    &nbsp;|&nbsp; <?= $h('sender_short') ?>: <strong class="kwt-ltr" style="color:var(--kwt-text)"><?= $selected_senderid !== '' ? htmlspecialchars($selected_senderid) : $h('none_selected') ?></strong>
    &nbsp;|&nbsp; <?= $h('country_code_short') ?>: <strong class="kwt-ltr" style="color:var(--kwt-text)">+<?= htmlspecialchars($default_country_code ?: '965') ?></strong>
</div>
<?php endif; ?>

</div>

<script>
(function(){
const kwtML    = <?= json_encode($modulelink) ?>;
const kwtToken = <?= json_encode($whmcs_token) ?>;
const kwtAjax  = kwtML + '&ajax=gateway_action';
const L        = <?= \KwtSMS\WHMCS\Lang::js($lang, ['syncing', 'sync_done', 'sync_failed_because', 'unknown_error', 'request_failed', 'sync_now', 'failed_because']) ?>;

function showMsg(el, msg, type) {
    el.style.display = 'block';
    el.className = 'kwt-msg kwt-alert-' + type;
    el.textContent = msg;
}

window.kwtQuickSync = async function() {
    const btn = document.getElementById('kwt-btn-sync');
    const msg = document.getElementById('kwt-dash-msg');
    btn.disabled = true;
    btn.textContent = L.syncing;
    try {
        const fd = new FormData();
        fd.append('action', 'reload');
        fd.append('token', kwtToken);
        const r = await fetch(kwtAjax, {method:'POST', body:fd});
        const d = await r.json();
        if (d.success) {
            showMsg(msg, L.sync_done.replace('%s', d.balance !== undefined ? d.balance : '?'), 'success');
            setTimeout(() => location.reload(), 1200);
        } else {
            showMsg(msg, L.sync_failed_because.replace('%s', d.error || L.unknown_error), 'danger');
        }
    } catch(e) {
        showMsg(msg, L.request_failed, 'danger');
    }
    btn.disabled = false;
    btn.textContent = L.sync_now;
};

window.kwtToggleGateway = async function(val) {
    const msg = document.getElementById('kwt-dash-msg');
    try {
        const fd = new FormData();
        fd.append('action', 'save_settings');
        fd.append('token', kwtToken);
        fd.append('gateway_enabled', val);
        const r = await fetch(kwtAjax, {method:'POST', body:fd});
        const d = await r.json();
        if (d.success) {
            location.reload();
        } else {
            showMsg(msg, L.failed_because.replace('%s', d.error || L.unknown_error), 'danger');
        }
    } catch(e) {
        showMsg(msg, L.request_failed, 'danger');
    }
};
})();
</script>
