<?php
declare(strict_types=1);
use KwtSMS\WHMCS\GatewayManager;

// Build sender ID list for dropdown
$senderIdList = [];
if ($senderids_cache !== '') {
    $senderIdList = array_filter(array_map('trim', explode(',', $senderids_cache)));
}
?>
<?php include __DIR__ . '/_style.php'; ?>
<?php /* inline colours are var(--kwt-*) tokens from _style.php, light look unchanged */ ?>
<div class="kwt-wrap" dir="<?= $h('dir') ?>" lang="<?= $h('lang_code') ?>">
<?php include __DIR__ . '/_nav.php'; ?>

<div class="kwt-row">
<div class="kwt-col" style="max-width:620px">

<!-- Gateway Credentials -->
<div class="kwt-card" id="kwt-cred-card" data-kwt-need="change">
    <div class="kwt-card-title"><?= $h('credentials_title') ?></div>
    <?php if ($loginRefused): ?>
    <div class="kwt-alert kwt-alert-danger" id="kwt-login-refused"><?= $h('code_err003') ?></div>
    <?php endif; ?>
    <?php if (!$isConfigured || $loginRefused): ?>
    <!-- Login form -->
    <div id="kwt-login-form"<?= $loginRefused ? ' style="margin-bottom:20px"' : '' ?>>
        <div class="kwt-form-group">
            <label for="kwt-username"><?= $h('api_username_label') ?></label>
            <input type="text" id="kwt-username" name="username" placeholder="<?= $h('api_username_ph') ?>" autocomplete="off" dir="ltr">
        </div>
        <div class="kwt-form-group">
            <label for="kwt-password"><?= $h('api_password_label') ?></label>
            <input type="password" id="kwt-password" name="password" placeholder="<?= $h('api_password_ph') ?>" autocomplete="off" dir="ltr">
            <div class="kwt-notice"><?= $h('api_login_note') ?></div>
        </div>
        <button class="btn-kwt" id="kwt-login-btn" onclick="kwtLogin()"><?= $h('connect_button') ?></button>
        <div id="kwt-login-msg" class="kwt-msg"></div>
    </div>
    <?php endif; ?>
    <?php if ($isConfigured): ?>
    <!-- Connected state -->
    <div id="kwt-connected-state">
        <table style="font-size:13px;border-collapse:collapse">
            <tr>
                <td style="padding:4px 0;color:var(--kwt-text-muted);width:140px;font-family:'Montserrat',sans-serif;font-size:11px;text-transform:uppercase;letter-spacing:.3px"><?= $h('status_label') ?></td>
                <td><?php if ($loginRefused): ?><span class="kwt-badge kwt-badge-off"><?= $h('login_refused_badge') ?></span><?php else: ?><span class="kwt-badge kwt-badge-on"><?= $h('connected') ?></span><?php endif; ?></td>
            </tr>
            <tr>
                <td style="padding:4px 0;color:var(--kwt-text-muted);font-family:'Montserrat',sans-serif;font-size:11px;text-transform:uppercase;letter-spacing:.3px"><?= $h('username_label') ?></td>
                <td style="font-weight:700"><span class="kwt-ltr"><?= htmlspecialchars($api_username) ?></span></td>
            </tr>
            <tr>
                <td style="padding:4px 0;color:var(--kwt-text-muted);font-family:'Montserrat',sans-serif;font-size:11px;text-transform:uppercase;letter-spacing:.3px"><?= $h('balance_label') ?></td>
                <td style="font-weight:700"><?= $last_balance !== '' ? $h('n_credits', number_format((float) $last_balance, 2)) : '-' ?></td>
            </tr>
            <tr>
                <td style="padding:4px 0;color:var(--kwt-text-muted);font-family:'Montserrat',sans-serif;font-size:11px;text-transform:uppercase;letter-spacing:.3px"><?= $h('last_sync_label') ?></td>
                <td><?= $last_sync !== '' ? '<span class="kwt-ltr">' . htmlspecialchars($last_sync) . '</span>' : $h('never') ?></td>
            </tr>
        </table>
        <div class="kwt-actions-row" style="margin-top:16px">
            <button class="btn-kwt-outline" id="kwt-sync-btn" onclick="kwtReload()"><?= $h('sync_button') ?></button>
            <button class="btn-kwt-danger" onclick="kwtLogout()"><?= $h('disconnect') ?></button>
        </div>
        <div id="kwt-cred-msg" class="kwt-msg"></div>
    </div>
    <?php endif; ?>
</div>

<!-- SMS Settings -->
<div class="kwt-card" data-kwt-need="change">
    <div class="kwt-card-title"><?= $h('sms_settings') ?></div>

    <div class="kwt-form-group">
        <label for="kwt-country-code"><?= $h('country_code_label') ?></label>
        <input type="text" id="kwt-country-code" value="<?= htmlspecialchars($default_country_code ?: '965') ?>" placeholder="965" maxlength="10" style="max-width:120px" dir="ltr">
        <div class="kwt-notice"><?= $h('country_code_note') ?></div>
    </div>

    <?php if (!empty($senderIdList)): ?>
    <div class="kwt-form-group">
        <label for="kwt-senderid"><?= $h('sender_id_label') ?></label>
        <select id="kwt-senderid" dir="ltr">
            <?php foreach ($senderIdList as $sid): ?>
            <option value="<?= htmlspecialchars($sid) ?>" <?= $selected_senderid === $sid ? 'selected' : '' ?>><?= htmlspecialchars($sid) ?></option>
            <?php endforeach; ?>
        </select>
        <div class="kwt-notice"><?= $h('sender_note') ?></div>
    </div>
    <?php elseif ($isConfigured): ?>
    <div class="kwt-form-group">
        <label><?= $h('sender_id_label') ?></label>
        <input type="text" id="kwt-senderid" value="<?= htmlspecialchars($selected_senderid) ?>" placeholder="<?= $h('sender_ph') ?>" maxlength="11" dir="ltr">
        <div class="kwt-notice"><?= $h('sender_sync_note') ?></div>
    </div>
    <?php endif; ?>

    <hr class="kwt-separator">

    <div class="kwt-toggle-row">
        <label class="kwt-switch">
            <input type="checkbox" id="kwt-gateway-enabled" <?= $gateway_enabled === '1' ? 'checked' : '' ?>>
            <span class="kwt-slider"></span>
        </label>
        <div class="kwt-toggle-info">
            <h4><?= $h('enable_gateway') ?></h4>
            <p><?= $h('gateway_toggle_text') ?></p>
        </div>
    </div>

    <div class="kwt-toggle-row">
        <label class="kwt-switch">
            <input type="checkbox" id="kwt-test-mode" <?= $test_mode === '1' ? 'checked' : '' ?>>
            <span class="kwt-slider"></span>
        </label>
        <div class="kwt-toggle-info">
            <h4><?= $h('test_mode_label') ?></h4>
            <?php /* test mode holds credits until the queued test is deleted; old text said no credits were consumed. */ ?>
            <p><?= $h('test_mode_text') ?></p>
        </div>
    </div>

    <div style="margin-top:16px">
        <button class="btn-kwt" onclick="kwtSaveSmsSettings()"><?= $h('save_sms_settings') ?></button>
        <div id="kwt-sms-msg" class="kwt-msg"></div>
    </div>
</div>

<!-- Admin Alerts -->
<div class="kwt-card" data-kwt-need="change">
    <div class="kwt-card-title"><?= $h('admin_alerts_title') ?></div>

    <div class="kwt-form-group">
        <label for="kwt-admin-phones"><?= $h('admin_phones_label') ?></label>
        <?php /* phone placeholders and examples in this file now use 965XXXXXXXX instead of a sample mobile number (sample numbers belong to real people) */ ?>
        <textarea id="kwt-admin-phones" rows="4" dir="ltr" placeholder="<?= $h('admin_phones_ph') ?>&#10;<?= $h('eg') ?> 965XXXXXXXX"><?= htmlspecialchars($admin_phones ?? '') ?></textarea>
        <div class="kwt-notice"><?= $h('admin_phones_note', '<span class="kwt-ltr">965XXXXXXXX</span>') ?></div>
    </div>

    <div class="kwt-toggle-row">
        <label class="kwt-switch">
            <input type="checkbox" id="kwt-admin-evt-order" <?= ($admin_evt_new_order ?? '') === '1' ? 'checked' : '' ?>>
            <span class="kwt-slider"></span>
        </label>
        <div class="kwt-toggle-info">
            <h4><?= $h('new_order_alert') ?></h4>
            <p><?= $h('new_order_alert_text') ?></p>
        </div>
    </div>

    <div style="margin-top:16px">
        <button class="btn-kwt" onclick="kwtSaveAdminSettings()"><?= $h('save_admin_settings') ?></button>
        <div id="kwt-admin-msg" class="kwt-msg"></div>
    </div>
</div>

<!-- Debug Settings -->
<div class="kwt-card" data-kwt-need="change">
    <div class="kwt-card-title"><?= $h('debug_title') ?></div>
    <div class="kwt-toggle-row">
        <label class="kwt-switch">
            <input type="checkbox" id="kwt-debug-log" <?= $debug_log_enabled === '1' ? 'checked' : '' ?>>
            <span class="kwt-slider"></span>
        </label>
        <div class="kwt-toggle-info">
            <h4><?= $h('debug_log') ?></h4>
            <p><?= $h('debug_text') ?></p>
        </div>
    </div>
    <div style="margin-top:16px">
        <button class="btn-kwt" onclick="kwtSaveDebugSettings()"><?= $h('save_debug_settings') ?></button>
        <div id="kwt-debug-msg" class="kwt-msg"></div>
    </div>
</div>

<!-- Access: which admin roles may send and which may change (Access class, gateway_action save_access) -->
<div class="kwt-card" data-kwt-need="change">
    <div class="kwt-card-title"><?= $h('access_title') ?></div>
    <p style="font-size:13px;margin:0 0 12px"><?= $h('access_intro') ?></p>
    <?php if ($admin_roles === []): ?>
    <p style="font-size:13px"><?= $h('access_no_roles') ?></p>
    <?php else: ?>
    <div class="kwt-form-group">
        <label><?= $h('access_send_label') ?></label>
        <?php foreach ($admin_roles as $rid => $rname): ?>
        <label style="display:block;font-weight:normal"><input type="checkbox" class="kwt-role-send" value="<?= (int) $rid ?>" <?= in_array((int) $rid, $access_send_roles, true) ? 'checked' : '' ?>> <?= htmlspecialchars($rname) ?></label>
        <?php endforeach; ?>
    </div>
    <div class="kwt-form-group">
        <label><?= $h('access_change_label') ?></label>
        <?php foreach ($admin_roles as $rid => $rname): ?>
        <label style="display:block;font-weight:normal"><input type="checkbox" class="kwt-role-change" value="<?= (int) $rid ?>" <?= in_array((int) $rid, $access_change_roles, true) ? 'checked' : '' ?>> <?= htmlspecialchars($rname) ?></label>
        <?php endforeach; ?>
        <p style="font-size:12px;margin:6px 0 0"><?= $h('access_own_role') ?></p>
    </div>
    <button class="btn-kwt" onclick="kwtSaveAccess()"><?= $h('save_access') ?></button>
    <?php endif; ?>
    <div id="kwt-access-msg" class="kwt-msg"></div>
</div>

</div><!-- .kwt-col -->

<!-- Test SMS sidebar -->
<div class="kwt-col" style="max-width:320px">
<div class="kwt-card" data-kwt-need="send">
    <div class="kwt-card-title"><?= $h('test_title') ?></div>
    <?php if (!$isConfigured): ?>
    <p style="font-size:13px;color:var(--kwt-text-muted);margin:0"><?= $h('test_need_config') ?></p>
    <?php else: ?>
    <div class="kwt-form-group">
        <label for="kwt-test-phone"><?= $h('phone_number') ?></label>
        <input type="text" id="kwt-test-phone" placeholder="<?= $h('eg') ?> 965XXXXXXXX" style="max-width:100%" dir="ltr">
        <div class="kwt-notice"><?= $h('test_phone_note') ?></div>
    </div>
    <button class="btn-kwt" style="width:100%" onclick="kwtSendTestSms()"><?= $h('test_title') ?></button>
    <div id="kwt-test-msg" class="kwt-msg" style="margin-top:10px"></div>
    <div style="margin-top:14px;padding:10px;background:var(--kwt-surface-head);border-radius:4px;font-size:12px;color:var(--kwt-text-muted);line-height:1.5">
        <?= $h('test_mode_is', '<strong style="color:' . ($test_mode === '1' ? 'var(--kwt-ok)' : 'var(--kwt-danger)') . '">' . $h($test_mode === '1' ? 'on_badge' : 'off_badge') . '</strong>') ?>
        <?php if ($test_mode === '1'): ?>
        <?= $h('test_on_text', '<a href="https://www.kwtsms.com/account/" target="_blank" style="color:var(--kwt-primary)">' . $h('dashboard_queue_link') . '</a>') ?>
        <?php else: ?>
        <?= $h('test_off_text') ?>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>
</div><!-- .kwt-col -->

</div><!-- .kwt-row -->
</div><!-- .kwt-wrap -->

<script>
(function(){
const kwtML    = <?= json_encode($modulelink) ?>;
const kwtToken = <?= json_encode($whmcs_token) ?>;
const kwtAjax  = kwtML + '&ajax=gateway_action';
const kwtTest  = kwtML + '&ajax=test_sms';
const L        = <?= \KwtSMS\WHMCS\Lang::js($lang, [
    'connecting', 'connected_balance', 'login_failed', 'request_failed', 'connect_button', 'disconnect_confirm', 'syncing', 'sync_done',
    'sync_failed', 'sync_button', 'settings_saved', 'save_failed', 'access_saved', 'enter_phone', 'test_account_mode', 'test_module_mode',
    'test_sent', 'failed_because', 'unknown_error',
]) ?>;

function showMsg(id, msg, type) {
    const el = document.getElementById(id);
    if (!el) return;
    el.style.display = 'block';
    el.className = 'kwt-msg kwt-alert-' + type;
    el.textContent = msg;
}

async function post(url, data) {
    const fd = new FormData();
    fd.append('token', kwtToken);
    for (const [k, v] of Object.entries(data)) fd.append(k, v);
    const r = await fetch(url, {method: 'POST', body: fd});
    return r.json();
}

window.kwtLogin = async function() {
    const btn = document.getElementById('kwt-login-btn');
    btn.disabled = true;
    btn.textContent = L.connecting;
    try {
        const d = await post(kwtAjax, {
            action:   'login',
            username: document.getElementById('kwt-username').value.trim(),
            password: document.getElementById('kwt-password').value,
        });
        if (d.success) {
            showMsg('kwt-login-msg', L.connected_balance.replace('%s', d.balance !== undefined ? d.balance : '?'), 'success');
            setTimeout(() => location.reload(), 1000);
        } else {
            showMsg('kwt-login-msg', d.error || L.login_failed, 'danger');
        }
    } catch(e) {
        showMsg('kwt-login-msg', L.request_failed, 'danger');
    }
    btn.disabled = false;
    btn.textContent = L.connect_button;
};

window.kwtLogout = async function() {
    if (!confirm(L.disconnect_confirm)) return;
    try {
        await post(kwtAjax, {action: 'logout'});
        location.reload();
    } catch(e) {
        showMsg('kwt-cred-msg', L.request_failed, 'danger');
    }
};

window.kwtReload = async function() {
    const btn = document.getElementById('kwt-sync-btn');
    btn.disabled = true;
    btn.textContent = L.syncing;
    try {
        const d = await post(kwtAjax, {action: 'reload'});
        if (d.success) {
            showMsg('kwt-cred-msg', L.sync_done.replace('%s', d.balance !== undefined ? d.balance : '?'), 'success');
            setTimeout(() => location.reload(), 1200);
        } else {
            showMsg('kwt-cred-msg', d.error || L.sync_failed, 'danger');
        }
    } catch(e) {
        showMsg('kwt-cred-msg', L.request_failed, 'danger');
    }
    btn.disabled = false;
    btn.textContent = L.sync_button;
};

window.kwtSaveSmsSettings = async function() {
    const senderEl = document.getElementById('kwt-senderid');
    const payload  = {
        action:           'save_settings',
        gateway_enabled:  document.getElementById('kwt-gateway-enabled').checked ? '1' : '0',
        test_mode:        document.getElementById('kwt-test-mode').checked        ? '1' : '0',
        default_country_code: document.getElementById('kwt-country-code').value.trim(),
    };
    if (senderEl) {
        const senderVal = senderEl.value.trim();
        // Save sender ID as a separate action so it goes through validation
        await post(kwtAjax, {action: 'save_senderid', senderid: senderVal});
    }
    try {
        const d = await post(kwtAjax, payload);
        showMsg('kwt-sms-msg', d.success ? L.settings_saved : (d.error || L.save_failed), d.success ? 'success' : 'danger');
    } catch(e) {
        showMsg('kwt-sms-msg', L.request_failed, 'danger');
    }
};

window.kwtSaveAdminSettings = async function() {
    try {
        const d = await post(kwtAjax, {
            action:                   'save_settings',
            admin_phones:             document.getElementById('kwt-admin-phones').value,
            admin_evt_admin_new_order: document.getElementById('kwt-admin-evt-order').checked ? '1' : '0',
        });
        showMsg('kwt-admin-msg', d.success ? L.settings_saved : (d.error || L.save_failed), d.success ? 'success' : 'danger');
    } catch(e) {
        showMsg('kwt-admin-msg', L.request_failed, 'danger');
    }
};

window.kwtSaveDebugSettings = async function() {
    try {
        const d = await post(kwtAjax, {
            action:            'save_settings',
            debug_log_enabled: document.getElementById('kwt-debug-log').checked ? '1' : '0',
        });
        showMsg('kwt-debug-msg', d.success ? L.settings_saved : (d.error || L.save_failed), d.success ? 'success' : 'danger');
    } catch(e) {
        showMsg('kwt-debug-msg', L.request_failed, 'danger');
    }
};

// Settings > Access: role ids as "1,5"; the answer holds the lists as saved (own role kept in change).
window.kwtSaveAccess = async function() {
    const ids = function (cls) {
        return Array.from(document.querySelectorAll('.' + cls + ':checked')).map(function (el) { return el.value; }).join(',');
    };
    try {
        const d = await post(kwtAjax, {action: 'save_access', send_roles: ids('kwt-role-send'), change_roles: ids('kwt-role-change')});
        if (d.success) {
            document.querySelectorAll('.kwt-role-send').forEach(function (el) { el.checked = d.send_roles.indexOf(parseInt(el.value, 10)) !== -1; });
            document.querySelectorAll('.kwt-role-change').forEach(function (el) { el.checked = d.change_roles.indexOf(parseInt(el.value, 10)) !== -1; });
        }
        showMsg('kwt-access-msg', d.success ? L.access_saved : (d.error || L.save_failed), d.success ? 'success' : 'danger');
    } catch(e) {
        showMsg('kwt-access-msg', L.request_failed, 'danger');
    }
};

window.kwtSendTestSms = async function() {
    const phone = document.getElementById('kwt-test-phone').value.trim();
    if (!phone) { showMsg('kwt-test-msg', L.enter_phone, 'danger'); return; }
    const fd = new FormData();
    fd.append('token', kwtToken);
    fd.append('phone', phone);
    try {
        const r = await fetch(kwtTest, {method: 'POST', body: fd});
        const d = await r.json();
        if (d.success && d.account_test) {
            // The kwtSMS account's own Test mode turned this send into a test: say so, it was not delivered.
            showMsg('kwt-test-msg', L.test_account_mode, 'info');
        } else if (d.success && d.test_mode) {
            showMsg('kwt-test-msg', L.test_module_mode, 'info');
        } else if (d.success) {
            showMsg('kwt-test-msg', L.test_sent.replace('%s', d.sent || 1), 'success');
        } else {
            showMsg('kwt-test-msg', L.failed_because.replace('%s', d.error || L.unknown_error), 'danger');
        }
    } catch(e) {
        showMsg('kwt-test-msg', L.request_failed, 'danger');
    }
};
})();
</script>
