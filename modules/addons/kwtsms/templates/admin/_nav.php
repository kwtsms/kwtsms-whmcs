<div class="kwt-tabbar">
    <a href="<?= htmlspecialchars($modulelink) ?>&tab=dashboard" class="<?= $tab === 'dashboard' ? 'active' : '' ?>"><?= $h('tab_dashboard') ?></a>
    <a href="<?= htmlspecialchars($modulelink) ?>&tab=settings"  class="<?= $tab === 'settings'  ? 'active' : '' ?>"><?= $h('tab_settings') ?></a>
    <a href="<?= htmlspecialchars($modulelink) ?>&tab=templates" class="<?= $tab === 'templates' ? 'active' : '' ?>"><?= $h('tab_templates') ?></a>
    <a href="<?= htmlspecialchars($modulelink) ?>&tab=integrations" class="<?= $tab === 'integrations' ? 'active' : '' ?>"><?= $h('tab_integrations') ?></a>
    <a href="<?= htmlspecialchars($modulelink) ?>&tab=logs"      class="<?= $tab === 'logs'      ? 'active' : '' ?>"><?= $h('tab_logs') ?></a>
    <a href="<?= htmlspecialchars($modulelink) ?>&tab=help"      class="<?= $tab === 'help'      ? 'active' : '' ?>"><?= $h('tab_help') ?></a>
</div>
<?php /* Settings > Access: a read-only note, and every control inside a data-kwt-need box this role may not use is disabled. The server checks again. */ ?>
<?php if (empty($can_change)): ?>
<div class="kwt-msg kwt-alert-info" style="display:block;margin:0 0 12px"><?= $h('readonly') ?><?= !empty($can_send) ? $h('readonly_send') : '' ?><?= $h('readonly_who') ?></div>
<?php endif; ?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var ok = {change: <?= !empty($can_change) ? 'true' : 'false' ?>, send: <?= !empty($can_send) ? 'true' : 'false' ?>};
    ok.sync = ok.change || ok.send;
    document.querySelectorAll('[data-kwt-need]').forEach(function (box) {
        if (ok[box.getAttribute('data-kwt-need')]) { return; }
        if (box.matches('input, select, textarea, button')) { box.disabled = true; }
        box.querySelectorAll('input, select, textarea, button').forEach(function (el) { el.disabled = true; });
    });
});
</script>
