<?php
declare(strict_types=1);
use WHMCS\Database\Capsule;

// Sub-tab: sms | security | debug
$allowed  = ['sms', 'security', 'debug'];
$logtab   = isset($_GET['logtab']) && in_array($_GET['logtab'], $allowed, true) ? $_GET['logtab'] : 'sms';
$page     = max(1, (int) ($_GET['page'] ?? 1));
$perPage  = 25;
$offset   = ($page - 1) * $perPage;

$tableMap = [
    'sms'      => 'mod_kwtsms_log',
    'security' => 'mod_kwtsms_attempts',
    'debug'    => 'mod_kwtsms_debug_log',
];
$currentTable = $tableMap[$logtab];

$rows  = [];
$total = 0;
try {
    $total = Capsule::table($currentTable)->count();
    $rows  = Capsule::table($currentTable)
        ->orderBy('created_at', 'desc')
        ->offset($offset)
        ->limit($perPage)
        ->get()
        ->toArray();
} catch (\Exception $e) {
    // Table might not exist
}

$totalPages = $total > 0 ? (int) ceil($total / $perPage) : 1;

// Build a URL helper
$baseUrl = htmlspecialchars($modulelink) . '&tab=logs&logtab=' . $logtab;
$pageUrl = function(int $p) use ($modulelink, $logtab): string {
    return htmlspecialchars($modulelink) . '&tab=logs&logtab=' . $logtab . '&page=' . $p;
};
?>
<?php include __DIR__ . '/_style.php'; ?>
<?php /* inline colours are var(--kwt-*) tokens from _style.php, light look unchanged */ ?>
<div class="kwt-wrap" dir="<?= $h('dir') ?>" lang="<?= $h('lang_code') ?>">
<?php include __DIR__ . '/_nav.php'; ?>

<div class="kwt-card">
    <!-- Sub-tab nav -->
    <div class="kwt-subtabs">
        <a href="<?= htmlspecialchars($modulelink) ?>&tab=logs&logtab=sms"
           class="<?= $logtab === 'sms' ? 'active' : '' ?>"><?= $h('logtab_sms') ?></a>
        <a href="<?= htmlspecialchars($modulelink) ?>&tab=logs&logtab=security"
           class="<?= $logtab === 'security' ? 'active' : '' ?>"><?= $h('logtab_security') ?></a>
        <a href="<?= htmlspecialchars($modulelink) ?>&tab=logs&logtab=debug"
           class="<?= $logtab === 'debug' ? 'active' : '' ?>"><?= $h('logtab_debug') ?></a>
    </div>

    <!-- Header row -->
    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;margin-bottom:16px">
        <div style="font-size:13px;color:var(--kwt-text-muted)">
            <?= $h($total === 1 ? 'records_one' : 'records_many', number_format($total)) ?>
            <?php if ($total > $perPage): ?>
            &nbsp;|&nbsp; <?= $h('page_of', (string) $page, (string) $totalPages) ?>
            <?php endif; ?>
        </div>
        <button class="btn-kwt-danger" data-kwt-need="change" onclick="kwtClearLog('<?= $currentTable ?>')">
            <?= $h('clear_all') ?>
        </button>
    </div>

    <?php if (empty($rows)): ?>
    <p style="color:var(--kwt-text-muted);font-size:13px;margin:20px 0"><?= $h('no_records') ?></p>

    <?php elseif ($logtab === 'sms'): ?>
    <div style="overflow-x:auto">
    <table class="kwt-table">
        <thead>
            <tr>
                <th>#</th>
                <th><?= $h('log_col_time') ?></th>
                <th><?= $h('log_col_event') ?></th>
                <th><?= $h('log_col_phone') ?></th>
                <th><?= $h('log_col_type') ?></th>
                <th><?= $h('log_col_result') ?></th>
                <th><?= $h('log_col_error') ?></th>
                <th><?= $h('log_col_msgid') ?></th>
                <th><?= $h('log_col_balance') ?></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $row): ?>
            <tr>
                <td style="color:var(--kwt-text-faint);font-size:11px"><?= $row->id ?></td>
                <td style="white-space:nowrap;font-size:12px;color:var(--kwt-text-muted)"><span class="kwt-ltr"><?= htmlspecialchars(date($lang['date_time_comma'], strtotime($row->created_at))) ?></span></td>
                <td><code style="font-size:11px;color:var(--kwt-text-2);white-space:nowrap" dir="ltr"><?= htmlspecialchars($row->event) ?></code></td>
                <td style="font-family:monospace;font-size:12px;white-space:nowrap"><span class="kwt-ltr"><?= htmlspecialchars($row->phone) ?></span></td>
                <td>
                    <span style="font-size:11px;color:var(--kwt-text-muted)"><?= $h('row_' . $row->recipient_type) ?></span>
                </td>
                <td>
                    <?php if ($row->result === 'OK'): ?>
                        <span class="kwt-result-ok"><?= $h('result_ok') ?></span>
                    <?php else: ?>
                        <span class="kwt-result-err"><?= $h('result_fail') ?></span>
                    <?php endif; ?>
                </td>
                <td style="font-size:11px;color:var(--kwt-text-faint)" dir="ltr"><?= htmlspecialchars($row->error_code ?? '-') ?></td>
                <td dir="ltr" style="font-family:monospace;font-size:10px;color:var(--kwt-text-faint);max-width:140px;overflow:hidden;text-overflow:ellipsis" title="<?= htmlspecialchars($row->msgid ?? '') ?>"><?= $row->msgid ? htmlspecialchars(substr($row->msgid, 0, 16)) . '...' : '-' ?></td>
                <td style="font-size:12px;color:var(--kwt-text-muted)"><?= $row->balance_after !== null ? number_format((float)$row->balance_after, 2) : '-' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>

    <?php elseif ($logtab === 'security'): ?>
    <div style="overflow-x:auto">
    <table class="kwt-table">
        <thead>
            <tr>
                <th>#</th>
                <th><?= $h('log_col_time') ?></th>
                <th><?= $h('log_col_action') ?></th>
                <th><?= $h('log_col_event') ?></th>
                <th><?= $h('log_col_phone') ?></th>
                <th><?= $h('log_col_ip') ?></th>
                <th><?= $h('log_col_client') ?></th>
                <th><?= $h('log_col_detail') ?></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($rows as $row): ?>
            <tr>
                <td style="color:var(--kwt-text-faint);font-size:11px"><?= $row->id ?></td>
                <td style="white-space:nowrap;font-size:12px;color:var(--kwt-text-muted)"><span class="kwt-ltr"><?= htmlspecialchars(date($lang['date_time_comma'], strtotime($row->created_at))) ?></span></td>
                <td><code style="font-size:11px;color:var(--kwt-danger);white-space:nowrap" dir="ltr"><?= htmlspecialchars($row->action) ?></code></td>
                <td style="font-size:11px;color:var(--kwt-text-2)" dir="ltr"><?= htmlspecialchars($row->event) ?></td>
                <td style="font-family:monospace;font-size:12px"><span class="kwt-ltr"><?= htmlspecialchars($row->phone) ?></span></td>
                <td style="font-family:monospace;font-size:11px;color:var(--kwt-text-muted)"><span class="kwt-ltr"><?= htmlspecialchars($row->ip) ?></span></td>
                <td style="font-size:12px;color:var(--kwt-text-muted)"><?= $row->clientid ? '#' . $row->clientid : '-' ?></td>
                <td dir="auto" style="font-size:12px;color:var(--kwt-text-2);max-width:200px" title="<?= htmlspecialchars($row->detail ?? '') ?>"><?= htmlspecialchars(mb_substr($row->detail ?? '', 0, 60)) ?><?= mb_strlen($row->detail ?? '') > 60 ? '...' : '' ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>

    <?php elseif ($logtab === 'debug'): ?>
    <div style="overflow-x:auto">
    <table class="kwt-table">
        <thead>
            <tr>
                <th>#</th>
                <th><?= $h('log_col_time') ?></th>
                <th><?= $h('log_col_level') ?></th>
                <th><?= $h('log_col_function') ?></th>
                <th><?= $h('log_col_message') ?></th>
                <th><?= $h('log_col_context') ?></th>
            </tr>
        </thead>
        <tbody>
        <?php
        $levelColors = ['info' => 'var(--kwt-accent)', 'warning' => 'var(--kwt-warn)', 'error' => 'var(--kwt-danger)'];
        foreach ($rows as $row):
            $lvlColor = $levelColors[$row->level] ?? 'var(--kwt-text-muted)';
        ?>
            <tr>
                <td style="color:var(--kwt-text-faint);font-size:11px"><?= $row->id ?></td>
                <td style="white-space:nowrap;font-size:12px;color:var(--kwt-text-muted)"><span class="kwt-ltr"><?= htmlspecialchars(date($lang['date_time_sec'], strtotime($row->created_at))) ?></span></td>
                <td><span class="kwt-badge" style="background:<?= $lvlColor ?>;color:var(--kwt-on-fill);font-size:10px"><?= $h('level_' . $row->level) ?></span></td>
                <td dir="ltr" style="font-family:monospace;font-size:11px;color:var(--kwt-text-2);max-width:180px;word-break:break-all"><?= htmlspecialchars($row->function) ?></td>
                <td dir="auto" style="font-size:12px"><?= htmlspecialchars($row->message) ?></td>
                <td dir="ltr" style="font-size:11px;font-family:monospace;color:var(--kwt-text-faint);max-width:200px">
                    <?php if ($row->context): ?>
                    <span title="<?= htmlspecialchars($row->context) ?>"><?= htmlspecialchars(mb_substr($row->context, 0, 60)) ?><?= mb_strlen($row->context) > 60 ? '...' : '' ?></span>
                    <?php else: ?>-<?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>

    <!-- Pagination -->
    <?php if ($totalPages > 1): ?>
    <div class="kwt-pagination">
        <?php if ($page > 1): ?>
        <a href="<?= $pageUrl($page - 1) ?>">&laquo; <?= $h('prev') ?></a>
        <?php endif; ?>

        <?php
        $start = max(1, $page - 2);
        $end   = min($totalPages, $page + 2);
        for ($p = $start; $p <= $end; $p++):
        ?>
            <?php if ($p === $page): ?>
            <span class="current"><?= $p ?></span>
            <?php else: ?>
            <a href="<?= $pageUrl($p) ?>"><?= $p ?></a>
            <?php endif; ?>
        <?php endfor; ?>

        <?php if ($page < $totalPages): ?>
        <a href="<?= $pageUrl($page + 1) ?>"><?= $h('next') ?> &raquo;</a>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <div id="kwt-log-msg" class="kwt-msg"></div>
</div>

</div>

<script>
(function(){
const kwtML    = <?= json_encode($modulelink) ?>;
const kwtToken = <?= json_encode($whmcs_token) ?>;
const kwtClear = kwtML + '&ajax=clear_log';
const L        = <?= \KwtSMS\WHMCS\Lang::js($lang, ['clear_confirm', 'clear_failed', 'request_failed']) ?>;

window.kwtClearLog = async function(table) {
    if (!confirm(L.clear_confirm)) return;
    const fd = new FormData();
    fd.append('token', kwtToken);
    fd.append('log', table);
    try {
        const r = await fetch(kwtClear, {method: 'POST', body: fd});
        const d = await r.json();
        if (d.success) {
            location.reload();
        } else {
            const el = document.getElementById('kwt-log-msg');
            el.style.display = 'block';
            el.className = 'kwt-msg kwt-alert-danger';
            el.textContent = d.error || L.clear_failed;
        }
    } catch(e) {
        const el = document.getElementById('kwt-log-msg');
        el.style.display = 'block';
        el.className = 'kwt-msg kwt-alert-danger';
        el.textContent = L.request_failed;
    }
};
})();
</script>
