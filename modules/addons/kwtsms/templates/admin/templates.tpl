<?php
declare(strict_types=1);
use KwtSMS\WHMCS\Events;
use KwtSMS\WHMCS\GatewayManager;
use KwtSMS\WHMCS\TemplateEditor;

// event list comes from the Events catalog (3 original + 13 new in 1.1.0).
$events = Events::catalog();

$tplData = [];
foreach ($events as $key => $meta) {
    $tplData[$key] = [
        'enabled' => GatewayManager::get('evt_' . $key),
        'content' => GatewayManager::get('tpl_' . $key),
    ];
}
// client events also have an Arabic text; the fields are named after their setting without tpl_
$arabicKeys = TemplateEditor::arabicKeys();
$fields = [];
foreach (array_keys($events) as $key) {
    $fields[] = $key;
    if (in_array($key, $arabicKeys, true)) {
        $fields[] = $key . '_ar';
    }
}
?>
<?php include __DIR__ . '/_style.php'; ?>
<?php /* inline colours are var(--kwt-*) tokens from _style.php, light look unchanged */ ?>
<div class="kwt-wrap" dir="<?= $h('dir') ?>" lang="<?= $h('lang_code') ?>">
<?php include __DIR__ . '/_nav.php'; ?>

<?php /* Phase 1 notice replaced: the tab now lists every event */ ?>
<div class="kwt-alert kwt-alert-info">
    <?= $h('tpl_intro') ?>
</div>

<div class="kwt-card" data-kwt-need="change">
    <div class="kwt-card-title"><?= $h('tpl_title') ?></div>
    <p style="font-size:13px;color:var(--kwt-text-2);margin:0 0 20px">
        <?= $h('tpl_help', '<code style="background:var(--kwt-line-soft);padding:2px 5px;border-radius:3px;font-size:12px">{placeholders}</code>') ?>
        <?= $h('tpl_billing') ?>
    </p>

    <?php foreach ($events as $key => $meta): ?>
    <?php $d = $tplData[$key]; ?>
    <div class="kwt-tpl-event" id="kwt-tpl-<?= $key ?>">
        <div class="kwt-tpl-event-header">
            <div>
                <div class="kwt-tpl-event-title"><?= $h('evt_' . $key) ?></div>
                <div class="kwt-tpl-event-desc"><?= $h('evtd_' . $key) ?></div>
            </div>
            <label class="kwt-switch" title="<?= $h('tpl_switch_title') ?>">
                <input type="checkbox" class="kwt-tpl-toggle" data-event="<?= $key ?>" <?= ($d['enabled'] ?? '1') !== '0' ? 'checked' : '' ?>>
                <span class="kwt-slider"></span>
            </label>
        </div>
        <?php $hasArabic = in_array($key, $arabicKeys, true); ?>
        <?php if ($hasArabic): ?><label class="kwt-tpl-lang" for="kwt-tpl-content-<?= $key ?>"><?= $h('tpl_lang_en') ?></label><?php endif; ?>
        <textarea class="kwt-tpl-textarea" id="kwt-tpl-content-<?= $key ?>" rows="3" dir="ltr"
            placeholder="<?= $h('tpl_ph_en') ?>"><?= htmlspecialchars(htmlspecialchars_decode($d['content'] ?? '', ENT_QUOTES)) ?></textarea>
        <div class="kwt-char-count"><?= $h('tpl_chars', '<span id="kwt-tpl-chars-' . $key . '">0</span>') ?></div>
        <?php if ($hasArabic): ?>
        <label class="kwt-tpl-lang" for="kwt-tpl-content-<?= $key ?>_ar"><?= $h('tpl_lang_ar') ?></label>
        <textarea class="kwt-tpl-textarea" id="kwt-tpl-content-<?= $key ?>_ar" rows="3" dir="rtl" lang="ar"
            placeholder="<?= $h('tpl_ph_ar') ?>"><?= htmlspecialchars(htmlspecialchars_decode(GatewayManager::get('tpl_' . $key . '_ar'), ENT_QUOTES)) ?></textarea>
        <div class="kwt-char-count"><?= $h('tpl_chars', '<span id="kwt-tpl-chars-' . $key . '_ar">0</span>') ?></div>
        <?php endif; ?>
        <div class="kwt-tpl-ph-list">
            <?= $h('tpl_placeholders') ?>
            <?php foreach ($meta['placeholders'] as $ph): ?>
                <code class="kwt-ph"><?= htmlspecialchars($ph) ?></code>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endforeach; ?>

    <div class="kwt-actions-row" style="margin-top:20px">
        <button class="btn-kwt" onclick="kwtSaveTemplates()"><?= $h('tpl_save') ?></button>
        <button class="btn-kwt-muted" onclick="kwtResetTemplates()" title="<?= $h('tpl_reset_title') ?>"><?= $h('tpl_reset') ?></button>
    </div>
    <div id="kwt-tpl-msg" class="kwt-msg"></div>
</div>

<!-- Placeholder Reference -->
<div class="kwt-card">
    <div class="kwt-card-title"><?= $h('ph_reference') ?></div>
    <div style="overflow-x:auto">
    <table class="kwt-ph-table">
        <thead>
            <tr>
                <th><?= $h('ph_col_name') ?></th>
                <th><?= $h('ph_col_desc') ?></th>
                <th><?= $h('ph_col_events') ?></th>
            </tr>
        </thead>
        <tbody>
            <tr><td><code class="kwt-ph">{firstname}</code></td><td><?= $h('phd_firstname') ?></td><td><?= $h('phe_all_client') ?></td></tr>
            <tr><td><code class="kwt-ph">{fullname}</code></td><td><?= $h('phd_fullname_long') ?></td><td><?= $h('phe_all') ?></td></tr>
            <tr><td><code class="kwt-ph">{invoiceid}</code></td><td><?= $h('phd_invoiceid') ?></td><td><?= $h('phe_invoice_paid') ?></td></tr>
            <tr><td><code class="kwt-ph">{invoiceamount}</code></td><td><?= $h('phd_invoiceamount') ?></td><td><?= $h('phe_invoice_paid') ?></td></tr>
            <tr><td><code class="kwt-ph">{invoiceduedate}</code></td><td><?= $h('phd_invoiceduedate') ?></td><td><?= $h('phe_invoice_paid') ?></td></tr>
            <tr><td><code class="kwt-ph">{paylink}</code></td><td><?= $h('phd_paylink') ?></td><td><?= $h('phe_paylink') ?></td></tr>
            <tr><td><code class="kwt-ph">{orderid}</code></td><td><?= $h('phd_orderid') ?></td><td><?= $h('phe_order') ?></td></tr>
            <tr><td><code class="kwt-ph">{ordertotal}</code></td><td><?= $h('phd_ordertotal') ?></td><td><?= $h('phe_order_confirmation') ?></td></tr>
            <tr><td><code class="kwt-ph">{servicename}</code></td><td><?= $h('phd_servicename') ?></td><td><?= $h('phe_service_cancel') ?></td></tr>
            <tr><td><code class="kwt-ph">{productname}</code></td><td><?= $h('phd_productname') ?></td><td><?= $h('phe_service') ?></td></tr>
            <tr><td><code class="kwt-ph">{servicedomain}</code></td><td><?= $h('phd_servicedomain') ?></td><td><?= $h('phe_service') ?></td></tr>
            <tr><td><code class="kwt-ph">{ticketid}</code></td><td><?= $h('phd_ticketid') ?></td><td><?= $h('phe_ticket') ?></td></tr>
            <tr><td><code class="kwt-ph">{ticketsubject}</code></td><td><?= $h('phd_ticketsubject') ?></td><td><?= $h('phe_ticket_reply') ?></td></tr>
            <tr><td><code class="kwt-ph">{department}</code></td><td><?= $h('phd_department') ?></td><td><?= $h('phe_new_ticket') ?></td></tr>
            <tr><td><code class="kwt-ph">{domain}</code></td><td><?= $h('phd_domain') ?></td><td><?= $h('phe_domain') ?></td></tr>
            <tr><td><code class="kwt-ph">{canceltype}</code></td><td><?= $h('phd_canceltype') ?></td><td><?= $h('phe_cancel') ?></td></tr>
        </tbody>
    </table>
    </div>
</div>

</div>

<script>
(function(){
const kwtML    = <?= json_encode($modulelink) ?>;
const kwtToken = <?= json_encode($whmcs_token) ?>;
const kwtAjax  = kwtML + '&ajax=gateway_action';

const L        = <?= \KwtSMS\WHMCS\Lang::js($lang, ['tpl_saved', 'save_failed', 'request_failed', 'tpl_reset_confirm', 'tpl_reset_done', 'tpl_reset_failed']) ?>;

// Char count live updates
const events = <?= json_encode(array_keys($events)) ?>;
const fields = <?= json_encode($fields) ?>;
fields.forEach(function(evt) {
    const ta = document.getElementById('kwt-tpl-content-' + evt);
    const ct = document.getElementById('kwt-tpl-chars-' + evt);
    if (ta && ct) {
        const update = () => { ct.textContent = ta.value.length; };
        ta.addEventListener('input', update);
        update();
    }
});

function showMsg(msg, type) {
    const el = document.getElementById('kwt-tpl-msg');
    el.style.display = 'block';
    el.className = 'kwt-msg kwt-alert-' + type;
    el.textContent = msg;
}

window.kwtSaveTemplates = async function() {
    const payload = {action: 'save_templates'};
    events.forEach(function(evt) {
        const toggle  = document.querySelector('.kwt-tpl-toggle[data-event="' + evt + '"]');
        const content = document.getElementById('kwt-tpl-content-' + evt);
        if (toggle)  payload['evt_' + evt] = toggle.checked ? '1' : '0';
        if (content) payload['tpl_' + evt] = content.value;
        const arabic = document.getElementById('kwt-tpl-content-' + evt + '_ar');
        if (arabic)  payload['tpl_' + evt + '_ar'] = arabic.value;
    });
    const fd = new FormData();
    fd.append('token', kwtToken);
    for (const [k, v] of Object.entries(payload)) fd.append(k, v);
    try {
        const r = await fetch(kwtAjax, {method: 'POST', body: fd});
        const d = await r.json();
        showMsg(d.success ? L.tpl_saved : (d.error || L.save_failed), d.success ? 'success' : 'danger');
    } catch(e) {
        showMsg(L.request_failed, 'danger');
    }
};

window.kwtResetTemplates = async function() {
    if (!confirm(L.tpl_reset_confirm)) return;
    const fd = new FormData();
    fd.append('token', kwtToken);
    fd.append('action', 'reset_templates');
    try {
        const r = await fetch(kwtAjax, {method: 'POST', body: fd});
        const d = await r.json();
        if (!d.success) {
            showMsg(d.error || L.tpl_reset_failed, 'danger');
            return;
        }
        fields.forEach(function(evt) {
            const ta = document.getElementById('kwt-tpl-content-' + evt);
            if (ta && d.templates['tpl_' + evt] !== undefined) {
                ta.value = d.templates['tpl_' + evt];
                ta.dispatchEvent(new Event('input'));
            }
        });
        showMsg(L.tpl_reset_done, 'success');
    } catch(e) {
        showMsg(L.request_failed, 'danger');
    }
};
})();
</script>
