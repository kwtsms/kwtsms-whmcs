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
// client events have a second, Arabic text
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
<div class="kwt-wrap">
<?php include __DIR__ . '/_nav.php'; ?>

<?php /* Phase 1 notice replaced: the tab now lists every event */ ?>
<div class="kwt-alert kwt-alert-info">
    Each event has its own switch. Client events go to the client's phone in the client's language (Arabic or English);
    admin alerts go to the admin phones and are switched on in the Integrations tab as well.
</div>

<div class="kwt-card" data-kwt-need="change">
    <div class="kwt-card-title">SMS Templates</div>
    <p style="font-size:13px;color:var(--kwt-text-2);margin:0 0 20px">
        Customize the SMS text for each event. Use <code style="background:var(--kwt-line-soft);padding:2px 5px;border-radius:3px;font-size:12px">{placeholders}</code> to insert dynamic values.
        Messages are billed per page: 160 chars (English) or 70 chars (Arabic).
    </p>

    <?php foreach ($events as $key => $meta): ?>
    <?php $d = $tplData[$key]; ?>
    <div class="kwt-tpl-event" id="kwt-tpl-<?= $key ?>">
        <div class="kwt-tpl-event-header">
            <div>
                <div class="kwt-tpl-event-title"><?= htmlspecialchars($meta['label']) ?></div>
                <div class="kwt-tpl-event-desc"><?= htmlspecialchars($meta['description']) ?></div>
            </div>
            <label class="kwt-switch" title="Enable or disable this event">
                <input type="checkbox" class="kwt-tpl-toggle" data-event="<?= $key ?>" <?= ($d['enabled'] ?? '1') !== '0' ? 'checked' : '' ?>>
                <span class="kwt-slider"></span>
            </label>
        </div>
        <?php $hasArabic = in_array($key, $arabicKeys, true); ?>
        <?php if ($hasArabic): ?><label class="kwt-tpl-lang" for="kwt-tpl-content-<?= $key ?>">English</label><?php endif; ?>
        <textarea class="kwt-tpl-textarea" id="kwt-tpl-content-<?= $key ?>" rows="3" dir="ltr"
            placeholder="Enter SMS template text..."><?= htmlspecialchars($d['content'] ?? '') ?></textarea>
        <?php if ($hasArabic): ?>
        <div class="kwt-char-count"><span id="kwt-tpl-chars-<?= $key ?>">0</span> chars</div>
        <label class="kwt-tpl-lang" for="kwt-tpl-content-<?= $key ?>_ar">Arabic</label>
        <textarea class="kwt-tpl-textarea" id="kwt-tpl-content-<?= $key ?>_ar" rows="3" dir="rtl" lang="ar"
            placeholder="Enter the Arabic SMS text..."><?= htmlspecialchars(GatewayManager::get('tpl_' . $key . '_ar')) ?></textarea>
        <div class="kwt-char-count"><span id="kwt-tpl-chars-<?= $key ?>_ar">0</span> chars</div>
        <?php endif; ?>
        <div class="kwt-char-count">
            <?php if (!$hasArabic): ?><span id="kwt-tpl-chars-<?= $key ?>">0</span> chars &nbsp;|&nbsp;<?php endif; ?>
            Placeholders:
            <?php foreach ($meta['placeholders'] as $ph): ?>
                <code class="kwt-ph"><?= htmlspecialchars($ph) ?></code>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endforeach; ?>

    <div class="kwt-actions-row" style="margin-top:20px">
        <button class="btn-kwt" onclick="kwtSaveTemplates()">Save All Templates</button>
        <button class="btn-kwt-muted" onclick="kwtResetTemplates()" title="Restore default template text for all events">Reset to Defaults</button>
    </div>
    <div id="kwt-tpl-msg" class="kwt-msg"></div>
</div>

<!-- Placeholder Reference -->
<div class="kwt-card">
    <div class="kwt-card-title">Placeholder Reference</div>
    <table class="kwt-ph-table">
        <thead>
            <tr>
                <th>Placeholder</th>
                <th>Description</th>
                <th>Events</th>
            </tr>
        </thead>
        <tbody>
            <tr><td><code class="kwt-ph">{firstname}</code></td><td>Client first name</td><td>All client events</td></tr>
            <tr><td><code class="kwt-ph">{fullname}</code></td><td>Client full name (first + last)</td><td>All events</td></tr>
            <tr><td><code class="kwt-ph">{invoiceid}</code></td><td>Invoice number</td><td>Invoice Paid</td></tr>
            <tr><td><code class="kwt-ph">{invoiceamount}</code></td><td>Invoice total with currency symbol</td><td>Invoice Paid</td></tr>
            <tr><td><code class="kwt-ph">{invoiceduedate}</code></td><td>Invoice due date</td><td>Invoice Paid</td></tr>
            <tr><td><code class="kwt-ph">{paylink}</code></td><td>Link to pay the invoice (the invoice page when the site has no pay link)</td><td>Invoice Created, Invoice Payment Reminder, Invoice Pay Link</td></tr>
            <tr><td><code class="kwt-ph">{orderid}</code></td><td>Order ID</td><td>New Order (Admin), Order Confirmation</td></tr>
            <?php /* reference rows for the 1.1.0 placeholders */ ?>
            <tr><td><code class="kwt-ph">{ordertotal}</code></td><td>Order total with currency symbol</td><td>Order Confirmation</td></tr>
            <tr><td><code class="kwt-ph">{servicename}</code></td><td>Product name, plus the domain when the service has one</td><td>Service events, Cancellation (Admin)</td></tr>
            <tr><td><code class="kwt-ph">{productname}</code></td><td>Product name</td><td>Service events</td></tr>
            <tr><td><code class="kwt-ph">{servicedomain}</code></td><td>Service domain (may be empty)</td><td>Service events</td></tr>
            <tr><td><code class="kwt-ph">{ticketid}</code></td><td>Ticket number the client sees</td><td>Ticket Reply, New Ticket (Admin)</td></tr>
            <tr><td><code class="kwt-ph">{ticketsubject}</code></td><td>Ticket subject, cut to 40 characters</td><td>Ticket Reply</td></tr>
            <tr><td><code class="kwt-ph">{department}</code></td><td>Support department name</td><td>New Ticket (Admin)</td></tr>
            <tr><td><code class="kwt-ph">{domain}</code></td><td>Domain name</td><td>Domain Registered, Domain Renewed</td></tr>
            <tr><td><code class="kwt-ph">{canceltype}</code></td><td>Immediate or End of Billing Period</td><td>Cancellation Request (Admin)</td></tr>
        </tbody>
    </table>
</div>

</div>

<script>
(function(){
const kwtML    = <?= json_encode($modulelink) ?>;
const kwtToken = <?= json_encode($whmcs_token) ?>;
const kwtAjax  = kwtML + '&ajax=gateway_action';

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
        showMsg(d.success ? 'Templates saved.' : (d.error || 'Save failed.'), d.success ? 'success' : 'danger');
    } catch(e) {
        showMsg('Request failed.', 'danger');
    }
};

window.kwtResetTemplates = async function() {
    if (!confirm('Reset all templates to their default text? Your customizations will be lost.')) return;
    const fd = new FormData();
    fd.append('token', kwtToken);
    fd.append('action', 'reset_templates');
    try {
        const r = await fetch(kwtAjax, {method: 'POST', body: fd});
        const d = await r.json();
        if (!d.success) {
            showMsg(d.error || 'Reset failed.', 'danger');
            return;
        }
        fields.forEach(function(evt) {
            const ta = document.getElementById('kwt-tpl-content-' + evt);
            if (ta && d.templates['tpl_' + evt] !== undefined) {
                ta.value = d.templates['tpl_' + evt];
                ta.dispatchEvent(new Event('input'));
            }
        });
        showMsg('All templates are back to their default text.', 'success');
    } catch(e) {
        showMsg('Request failed.', 'danger');
    }
};
})();
</script>
