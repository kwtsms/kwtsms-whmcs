<?php declare(strict_types=1); ?>
<?php include __DIR__ . '/_style.php'; ?>
<?php /* inline colours are var(--kwt-*) tokens from _style.php, light look unchanged */ ?>
<div class="kwt-wrap" dir="<?= $h('dir') ?>" lang="<?= $h('lang_code') ?>">
<?php include __DIR__ . '/_nav.php'; ?>

<div class="kwt-card" data-kwt-need="change">
    <div class="kwt-card-title"><?= $h('int_title') ?></div>
    <p style="font-size:13px;color:var(--kwt-text-2);margin:0 0 20px">
        <?= $h('int_intro') ?>
        <?= $h('int_phones_in', '<a href="' . htmlspecialchars($modulelink) . '&tab=settings" style="color:var(--kwt-primary)">' . $h('int_settings_tab') . '</a>') ?>
    </p>

    <!-- Phase 1: New Order -->
    <div class="kwt-integration-item">
        <div class="kwt-integration-info">
            <h4><?= $h('int_new_order') ?></h4>
            <p><?= $h('int_new_order_text') ?></p>
        </div>
        <label class="kwt-switch">
            <input type="checkbox" id="kwt-admin-evt-order" <?= ($admin_evt_new_order ?? '') === '1' ? 'checked' : '' ?>>
            <span class="kwt-slider"></span>
        </label>
    </div>

    <?php /* live admin toggles for ticket open, invoice paid, cancellation (1.1.0); gates are admin_evt_<event> */ ?>
    <div class="kwt-integration-item">
        <div class="kwt-integration-info">
            <h4><?= $h('int_ticket') ?></h4>
            <p><?= $h('int_ticket_text') ?></p>
        </div>
        <label class="kwt-switch">
            <input type="checkbox" class="kwt-admin-gate" data-key="admin_evt_admin_ticket_open" <?= ($admin_evt_gates['admin_evt_admin_ticket_open'] ?? '') === '1' ? 'checked' : '' ?>>
            <span class="kwt-slider"></span>
        </label>
    </div>

    <!-- Phase 2 stubs (display only) -->

    <div class="kwt-integration-item kwt-coming-soon">
        <div class="kwt-integration-info">
            <h4><?= $h('int_reply') ?> <span class="kwt-badge kwt-badge-phase2"><?= $h('phase2') ?></span></h4>
            <p><?= $h('int_reply_text') ?></p>
        </div>
        <label class="kwt-switch"><input type="checkbox" disabled><span class="kwt-slider"></span></label>
    </div>

    <div class="kwt-integration-item">
        <div class="kwt-integration-info">
            <h4><?= $h('int_paid') ?></h4>
            <p><?= $h('int_paid_text') ?></p>
        </div>
        <label class="kwt-switch">
            <input type="checkbox" class="kwt-admin-gate" data-key="admin_evt_admin_invoice_paid" <?= ($admin_evt_gates['admin_evt_admin_invoice_paid'] ?? '') === '1' ? 'checked' : '' ?>>
            <span class="kwt-slider"></span>
        </label>
    </div>

    <div class="kwt-integration-item">
        <div class="kwt-integration-info">
            <h4><?= $h('int_cancel') ?></h4>
            <p><?= $h('int_cancel_text') ?></p>
        </div>
        <label class="kwt-switch">
            <input type="checkbox" class="kwt-admin-gate" data-key="admin_evt_admin_cancellation" <?= ($admin_evt_gates['admin_evt_admin_cancellation'] ?? '') === '1' ? 'checked' : '' ?>>
            <span class="kwt-slider"></span>
        </label>
    </div>

    <div class="kwt-integration-item kwt-coming-soon">
        <div class="kwt-integration-info">
            <h4><?= $h('int_login') ?> <span class="kwt-badge kwt-badge-phase2"><?= $h('phase2') ?></span></h4>
            <p><?= $h('int_login_text') ?></p>
        </div>
        <label class="kwt-switch"><input type="checkbox" disabled><span class="kwt-slider"></span></label>
    </div>

    <div style="margin-top:20px">
        <button class="btn-kwt" onclick="kwtSaveIntegrations()"><?= $h('save') ?></button>
        <div id="kwt-int-msg" class="kwt-msg"></div>
    </div>
</div>

<?php /* Phase 2 preview card replaced; client events are live in 1.1.0 and switched in the Templates tab */ ?>
<div class="kwt-card" data-kwt-need="change">
    <div class="kwt-card-title"><?= $h('int_client_title') ?></div>
    <p style="font-size:13px;color:var(--kwt-text-muted);margin:0">
        <?= $h('int_client_text', '<a href="' . htmlspecialchars($modulelink) . '&tab=templates" style="color:var(--kwt-primary)">' . $h('int_templates_tab') . '</a>') ?>
    </p>
</div>

</div>

<script>
(function(){
const kwtML    = <?= json_encode($modulelink) ?>;
const kwtToken = <?= json_encode($whmcs_token) ?>;
const kwtAjax  = kwtML + '&ajax=gateway_action';
const L        = <?= \KwtSMS\WHMCS\Lang::js($lang, ['settings_saved', 'save_failed', 'request_failed']) ?>;

function showMsg(msg, type) {
    const el = document.getElementById('kwt-int-msg');
    el.style.display = 'block';
    el.className = 'kwt-msg kwt-alert-' + type;
    el.textContent = msg;
}

window.kwtSaveIntegrations = async function() {
    const fd = new FormData();
    fd.append('token', kwtToken);
    fd.append('action', 'save_settings');
    fd.append('admin_evt_admin_new_order', document.getElementById('kwt-admin-evt-order').checked ? '1' : '0');
    // the 1.1.0 admin gates
    document.querySelectorAll('.kwt-admin-gate').forEach(function(el) {
        fd.append(el.dataset.key, el.checked ? '1' : '0');
    });
    try {
        const r = await fetch(kwtAjax, {method: 'POST', body: fd});
        const d = await r.json();
        showMsg(d.success ? L.settings_saved : (d.error || L.save_failed), d.success ? 'success' : 'danger');
    } catch(e) {
        showMsg(L.request_failed, 'danger');
    }
};
})();
</script>
