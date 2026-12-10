<?php declare(strict_types=1); ?>
<?php include __DIR__ . '/_style.php'; ?>
<?php /* 2026-12-06 08:12 +03: inline colours are var(--kwt-*) tokens from _style.php, light look unchanged, #2225 */ ?>
<div class="kwt-wrap">
<?php include __DIR__ . '/_nav.php'; ?>

<div class="kwt-card">
    <div class="kwt-card-title">Admin Notifications</div>
    <p style="font-size:13px;color:var(--kwt-text-2);margin:0 0 20px">
        Configure which WHMCS events trigger SMS alerts to your admin phone numbers.
        Admin phone numbers are set in the <a href="<?= htmlspecialchars($modulelink) ?>&tab=settings" style="color:var(--kwt-primary)">Settings tab</a>.
    </p>

    <!-- Phase 1: New Order -->
    <div class="kwt-integration-item">
        <div class="kwt-integration-info">
            <h4>New Order Placed</h4>
            <p>Alert when a new order is submitted via the WHMCS shopping cart (AfterShoppingCartCheckout).</p>
        </div>
        <label class="kwt-switch">
            <input type="checkbox" id="kwt-admin-evt-order" <?= ($admin_evt_new_order ?? '') === '1' ? 'checked' : '' ?>>
            <span class="kwt-slider"></span>
        </label>
    </div>

    <?php /* 2026-12-10 13:08 +03: live admin toggles for ticket open, invoice paid, cancellation (1.1.0); gates are admin_evt_<event>. Boss 3166, #1153 */ ?>
    <div class="kwt-integration-item">
        <div class="kwt-integration-info">
            <h4>New Support Ticket</h4>
            <p>Alert when a client opens a new support ticket: number, department and client name (TicketOpen). The message text is never sent.</p>
        </div>
        <label class="kwt-switch">
            <input type="checkbox" class="kwt-admin-gate" data-key="admin_evt_admin_ticket_open" <?= ($admin_evt_gates['admin_evt_admin_ticket_open'] ?? '') === '1' ? 'checked' : '' ?>>
            <span class="kwt-slider"></span>
        </label>
    </div>

    <!-- Phase 2 stubs (display only) -->

    <div class="kwt-integration-item kwt-coming-soon">
        <div class="kwt-integration-info">
            <h4>Ticket Reply from Client <span class="kwt-badge kwt-badge-phase2">Phase 2</span></h4>
            <p>Alert when a client replies to a support ticket.</p>
        </div>
        <label class="kwt-switch"><input type="checkbox" disabled><span class="kwt-slider"></span></label>
    </div>

    <div class="kwt-integration-item">
        <div class="kwt-integration-info">
            <h4>Invoice Paid</h4>
            <p>Alert when any client pays an invoice (InvoicePaid).</p>
        </div>
        <label class="kwt-switch">
            <input type="checkbox" class="kwt-admin-gate" data-key="admin_evt_admin_invoice_paid" <?= ($admin_evt_gates['admin_evt_admin_invoice_paid'] ?? '') === '1' ? 'checked' : '' ?>>
            <span class="kwt-slider"></span>
        </label>
    </div>

    <div class="kwt-integration-item">
        <div class="kwt-integration-info">
            <h4>Cancellation Request</h4>
            <p>Alert when a client submits a cancellation request: client, product and type (CancellationRequest).</p>
        </div>
        <label class="kwt-switch">
            <input type="checkbox" class="kwt-admin-gate" data-key="admin_evt_admin_cancellation" <?= ($admin_evt_gates['admin_evt_admin_cancellation'] ?? '') === '1' ? 'checked' : '' ?>>
            <span class="kwt-slider"></span>
        </label>
    </div>

    <div class="kwt-integration-item kwt-coming-soon">
        <div class="kwt-integration-info">
            <h4>Admin Login <span class="kwt-badge kwt-badge-phase2">Phase 2</span></h4>
            <p>Alert when an admin account logs in to WHMCS.</p>
        </div>
        <label class="kwt-switch"><input type="checkbox" disabled><span class="kwt-slider"></span></label>
    </div>

    <div style="margin-top:20px">
        <button class="btn-kwt" onclick="kwtSaveIntegrations()">Save</button>
        <div id="kwt-int-msg" class="kwt-msg"></div>
    </div>
</div>

<?php /* 2026-12-10 13:08 +03: Phase 2 preview card replaced; client events are live in 1.1.0 and switched in the Templates tab. Boss 3166, #1153 */ ?>
<div class="kwt-card">
    <div class="kwt-card-title">Client Notifications</div>
    <p style="font-size:13px;color:var(--kwt-text-muted);margin:0">
        Client SMS events (invoice created, payment reminder, order confirmation, service, ticket reply, domain)
        are switched on or off per event in the
        <a href="<?= htmlspecialchars($modulelink) ?>&tab=templates" style="color:var(--kwt-primary)">Templates tab</a>.
    </p>
</div>

</div>

<script>
(function(){
const kwtML    = <?= json_encode($modulelink) ?>;
const kwtToken = <?= json_encode($whmcs_token) ?>;
const kwtAjax  = kwtML + '&ajax=gateway_action';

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
    // 2026-12-10 13:08 +03: the 1.1.0 admin gates. Boss 3166, #1153
    document.querySelectorAll('.kwt-admin-gate').forEach(function(el) {
        fd.append(el.dataset.key, el.checked ? '1' : '0');
    });
    try {
        const r = await fetch(kwtAjax, {method: 'POST', body: fd});
        const d = await r.json();
        showMsg(d.success ? 'Settings saved.' : (d.error || 'Save failed.'), d.success ? 'success' : 'danger');
    } catch(e) {
        showMsg('Request failed.', 'danger');
    }
};
})();
</script>
