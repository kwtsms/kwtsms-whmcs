<?php declare(strict_types=1); ?>
<?php include __DIR__ . '/_style.php'; ?>
<?php /* inline colours are var(--kwt-*) tokens from _style.php, light look unchanged */ ?>
<div class="kwt-wrap" dir="<?= $h('dir') ?>" lang="<?= $h('lang_code') ?>">
<?php include __DIR__ . '/_nav.php'; ?>

<div class="kwt-row">
<div class="kwt-col" style="max-width:640px">

<!-- Setup Guide -->
<div class="kwt-card">
    <div class="kwt-card-title"><?= $h('guide_title') ?></div>

    <div class="kwt-setup-step">
        <div class="kwt-step-num">1</div>
        <div class="kwt-step-content">
            <h4><?= $h('step1_title') ?></h4>
            <p><?= $h('step1_text', '<a href="https://www.kwtsms.com/account/" target="_blank" style="color:var(--kwt-primary)">kwtsms.com</a>') ?></p>
        </div>
    </div>

    <div class="kwt-setup-step">
        <div class="kwt-step-num">2</div>
        <div class="kwt-step-content">
            <h4><?= $h('step2_title') ?></h4>
            <p><?= $h('step2_text', '<a href="' . htmlspecialchars($modulelink) . '&tab=settings" style="color:var(--kwt-primary)">' . $h('int_settings_tab') . '</a>', '<strong>' . $h('connect_button') . '</strong>') ?></p>
        </div>
    </div>

    <div class="kwt-setup-step">
        <div class="kwt-step-num">3</div>
        <div class="kwt-step-content">
            <h4><?= $h('step3_title') ?></h4>
            <p><?= $h('step3_text', '<strong>' . $h('step3_never') . '</strong>') ?></p>
        </div>
    </div>

    <div class="kwt-setup-step">
        <div class="kwt-step-num">4</div>
        <div class="kwt-step-content">
            <h4><?= $h('step4_title') ?></h4>
            <p><?= $h('step4_text', '<strong>' . $h('on_badge') . '</strong>', '<a href="https://www.kwtsms.com/account/" target="_blank" style="color:var(--kwt-primary)">' . $h('dashboard_queue_link') . '</a>') ?></p>
        </div>
    </div>

    <div class="kwt-setup-step">
        <div class="kwt-step-num">5</div>
        <div class="kwt-step-content">
            <h4><?= $h('step5_title') ?></h4>
            <p><?= $h('step5_text') ?></p>
        </div>
    </div>

    <div class="kwt-setup-step">
        <div class="kwt-step-num">6</div>
        <div class="kwt-step-content">
            <h4><?= $h('step6_title') ?></h4>
            <p><?= $h('step6_text', '<a href="' . htmlspecialchars($modulelink) . '&tab=templates" style="color:var(--kwt-primary)">' . $h('int_templates_tab') . '</a>', '<code style="background:var(--kwt-line-soft);padding:1px 4px;border-radius:3px;font-size:12px" dir="ltr">{placeholders}</code>') ?></p>
        </div>
    </div>
</div>

<!-- Placeholder Reference -->
<div class="kwt-card">
    <div class="kwt-card-title"><?= $h('ph_title_help') ?></div>
    <div style="overflow-x:auto">
    <table class="kwt-ph-table">
        <thead>
            <tr><th><?= $h('ph_col_name') ?></th><th><?= $h('ph_col_value') ?></th><th><?= $h('ph_col_available') ?></th></tr>
        </thead>
        <tbody>
            <tr><td><code class="kwt-ph">{firstname}</code></td><td><?= $h('phd_firstname') ?></td><td><?= $h('phe_all_client') ?></td></tr>
            <tr><td><code class="kwt-ph">{fullname}</code></td><td><?= $h('phd_fullname') ?></td><td><?= $h('phe_all') ?></td></tr>
            <tr><td><code class="kwt-ph">{invoiceid}</code></td><td><?= $h('phd_invoiceid') ?></td><td><?= $h('phe_invoice_paid') ?></td></tr>
            <tr><td><code class="kwt-ph">{invoiceamount}</code></td><td><?= $h('phd_invoiceamount_short') ?></td><td><?= $h('phe_invoice_paid') ?></td></tr>
            <tr><td><code class="kwt-ph">{invoiceduedate}</code></td><td><?= $h('phd_duedate_short') ?></td><td><?= $h('phe_invoice_paid') ?></td></tr>
            <tr><td><code class="kwt-ph">{orderid}</code></td><td><?= $h('phd_orderid') ?></td><td><?= $h('phe_new_order') ?></td></tr>
        </tbody>
    </table>
    </div>
</div>

</div><!-- .kwt-col -->

<!-- Sidebar: links + tips -->
<div class="kwt-col" style="max-width:280px">

<div class="kwt-card">
    <div class="kwt-card-title"><?= $h('resources') ?></div>
    <ul style="list-style:none;padding:0;margin:0;font-size:13px">
        <li style="padding:8px 0;border-bottom:1px solid var(--kwt-line-soft)"><a href="https://www.kwtsms.com/account/" target="_blank" style="color:var(--kwt-primary);text-decoration:none"><?= $h('res_dashboard') ?></a></li>
        <li style="padding:8px 0;border-bottom:1px solid var(--kwt-line-soft)"><a href="https://www.kwtsms.com/developers.html" target="_blank" style="color:var(--kwt-primary);text-decoration:none"><?= $h('res_api') ?></a></li>
        <li style="padding:8px 0;border-bottom:1px solid var(--kwt-line-soft)"><a href="https://www.kwtsms.com/sender-id-help.html" target="_blank" style="color:var(--kwt-primary);text-decoration:none"><?= $h('res_sender') ?></a></li>
        <li style="padding:8px 0;border-bottom:1px solid var(--kwt-line-soft)"><a href="https://www.kwtsms.com/faq/" target="_blank" style="color:var(--kwt-primary);text-decoration:none"><?= $h('res_faq') ?></a></li>
        <li style="padding:8px 0"><a href="https://www.kwtsms.com/support.html" target="_blank" style="color:var(--kwt-primary);text-decoration:none"><?= $h('res_support') ?></a></li>
    </ul>
</div>

<div class="kwt-card">
    <div class="kwt-card-title"><?= $h('notes_title') ?></div>
    <ul style="font-size:12px;color:var(--kwt-text-2);padding-inline-start:16px;margin:0;line-height:1.8">
        <li><?= $h('note1') ?></li>
        <li><?= $h('note2') ?></li>
        <li><?= $h('note3') ?></li>
        <li><?= $h('note4') ?></li>
        <li><?= $h('note5') ?></li>
        <li><?= $h('note6') ?></li>
    </ul>
</div>

<div class="kwt-card">
    <div class="kwt-card-title"><?= $h('module_info') ?></div>
    <table style="font-size:12px;width:100%;border-collapse:collapse">
        <tr>
            <td style="padding:4px 0;color:var(--kwt-text-muted)"><?= $h('module_label') ?></td>
            <td style="font-weight:700;text-align:end">kwtSMS</td>
        </tr>
        <tr>
            <td style="padding:4px 0;color:var(--kwt-text-muted)"><?= $h('version_label') ?></td>
            <?php /* version from GatewayManager::VERSION, not hard-coded */ ?><td style="font-weight:700;text-align:end"><?= htmlspecialchars(\KwtSMS\WHMCS\GatewayManager::VERSION) ?></td>
        </tr>
        <tr>
            <td style="padding:4px 0;color:var(--kwt-text-muted)">WHMCS</td>
            <td style="font-weight:700;text-align:end"><span class="kwt-ltr">8.12+ / 9.x</span></td>
        </tr>
        <tr>
            <td style="padding:4px 0;color:var(--kwt-text-muted)"><?= $h('gateway_label') ?></td>
            <td style="font-weight:700;text-align:end">kwtsms.com</td>
        </tr>
        <tr>
            <td style="padding:4px 0;color:var(--kwt-text-muted)"><?= $h('support_label') ?></td>
            <td style="font-weight:700;text-align:end"><a href="mailto:support@kwtsms.com" style="color:var(--kwt-primary)"><?= $h('email_link') ?></a></td>
        </tr>
    </table>
</div>

</div><!-- .kwt-col -->
</div><!-- .kwt-row -->
</div><!-- .kwt-wrap -->
