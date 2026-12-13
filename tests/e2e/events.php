<?php

/*
 * FILE:      tests/e2e/events.php
 * CREATED:   2026-11-08 08:40 +03
 * TASK:      whmcs-e2e (Boss 2026-11-08 08:26: test all client-side events, save the tests for easy redo)
 * AUTHOR:    M Alhassoun
 * WHAT:      Runs inside the WHMCS container (php /e2e/events.php <command>) and uses WHMCS's own local API and
 *            database layer for what the browser-level script (admin.py) cannot do: prepare the test shop, pay an
 *            invoice, add a client without a phone, and read the kwtSMS log rows. Prints JSON.
 * WHY:       localAPI runs the same WHMCS core code (and fires the same hooks) as the admin screens.
 * USAGE:     php /e2e/events.php prepare | pay <invoiceid> | addclient <email> [phone] | rows <after_id> |
 *            attempts <after_id> | lastinvoice <clientid> | orders <clientid> | version | configure (JSON on stdin) | client <email> | settings
 *            1.1.0 events (2026-12-10 13:25 +03, Boss 3166, #1153): enable_new <phone> | setting <key> <value> | setlang <clientid> <lang> |
 *            createinvoice <clientid> | reminder <invoiceid> | lastorder <clientid> | service <clientid> |
 *            modulecmd create|suspend|unsuspend|terminate <serviceid> | department | openticket <clientid> <deptid> |
 *            ticketreply <ticketid> <adminusername> | adddomain <clientid> | domainhook registered|renewed <domainid> | cancel <serviceid>
 * DEPENDS:   WHMCS at /var/www/html (init.php), the kwtSMS module activated.
 */

declare(strict_types=1);

use WHMCS\Database\Capsule;

require '/var/www/html/init.php';

$cmd = $argv[1] ?? '';
$out = [];

/**
 * 2026-12-10 13:25 +03: values for a raw insert into a WHMCS table whose schema we do not hardcode: $given wins, every
 * other NOT NULL column without a default gets '' or 0 (by type), so the insert works on any WHMCS 8.x/9.x schema.
 * Why: the test shop has no registrar and no ticket department, and WHMCS has no localAPI to add either. Boss 3166, #1153.
 *
 * @param array<string, mixed> $given
 * @return array<string, mixed>
 */
function e2eFill(string $table, array $given): array
{
    $row = [];
    foreach (Capsule::select('SHOW COLUMNS FROM `' . $table . '`') as $c) {
        $f = $c->Field;
        if (array_key_exists($f, $given)) {
            $row[$f] = $given[$f];
        } elseif ($c->Null === 'NO' && $c->Default === null && stripos((string) $c->Extra, 'auto_increment') === false) {
            $t = strtolower((string) $c->Type);
            if (preg_match('/^(date|datetime|timestamp)/', $t)) {
                $row[$f] = $t === 'date' ? date('Y-m-d') : date('Y-m-d H:i:s');
            } elseif (preg_match('/int|decimal|float|double|tinyint/', $t)) {
                $row[$f] = 0;
            } else {
                $row[$f] = '';
            }
        }
    }
    return $row;
}

switch ($cmd) {
    case 'prepare':
        // Test shop: no captcha, Kuwait default, bank transfer gateway, one product with a monthly price.
        foreach (['CaptchaSetting' => '', 'DefaultCountry' => 'KW', 'SystemURL' => 'http://localhost:8080/'] as $k => $v) {
            Capsule::table('tblconfiguration')->updateOrInsert(['setting' => $k], ['value' => $v]);
        }
        if (!Capsule::table('tblpaymentgateways')->where('gateway', 'banktransfer')->exists()) {
            foreach (['name' => 'Bank Transfer', 'type' => 'Invoices', 'visible' => 'on', 'instructions' => 'E2E'] as $k => $v) {
                Capsule::table('tblpaymentgateways')->insert(['gateway' => 'banktransfer', 'setting' => $k, 'value' => $v, 'order' => 1]);
            }
        }
        $gid = Capsule::table('tblproductgroups')->where('name', 'E2E')->value('id');
        if (!$gid) {
            $gid = Capsule::table('tblproductgroups')->insertGetId(['name' => 'E2E', 'slug' => 'e2e', 'headline' => '', 'tagline' => '', 'orderfrmtpl' => '', 'disabledgateways' => '', 'hidden' => 0, 'order' => 1]);
        }
        $pid = Capsule::table('tblproducts')->where('name', 'E2E Plan')->value('id');
        if (!$pid) {
            $r = localAPI('AddProduct', ['name' => 'E2E Plan', 'gid' => $gid, 'type' => 'other', 'paytype' => 'recurring',
                'pricing' => [1 => ['monthly' => '10.00']]]);
            $pid = $r['pid'] ?? null;
            $out['addproduct'] = $r['result'] ?? 'error';
        }
        $out['pid'] = $pid;
        $out['maxlog'] = (int) Capsule::table('mod_kwtsms_log')->max('id');
        break;

    case 'pay':
        $r = localAPI('AddInvoicePayment', ['invoiceid' => (int) $argv[2], 'transid' => 'E2E-' . time(), 'gateway' => 'banktransfer']);
        $out = ['result' => $r['result'] ?? '', 'message' => $r['message'] ?? '',
                'status' => Capsule::table('tblinvoices')->where('id', (int) $argv[2])->value('status')];
        break;

    case 'addclient':
        $data = ['firstname' => 'E2E', 'lastname' => 'NoPhone', 'email' => $argv[2], 'address1' => 'Street 1',
                 'city' => 'Kuwait', 'state' => 'Capital', 'postcode' => '13001', 'country' => 'KW',
                 'password2' => bin2hex(random_bytes(8)) . 'Aa1!', 'skipvalidation' => true];
        if (isset($argv[3])) {
            $data['phonenumber'] = $argv[3];
        }
        $r = localAPI('AddClient', $data);
        $out = ['result' => $r['result'] ?? '', 'clientid' => $r['clientid'] ?? null, 'message' => $r['message'] ?? ''];
        break;

    case 'client':
        // 2026-12-03 19:51 +03: language added, to see what WHMCS stored for a client who registered in Arabic, #1954.
        $c = Capsule::table('tblclients')->where('email', $argv[2])->first(['id', 'phonenumber', 'country', 'language']);
        $out = $c ? (array) $c : [];
        break;

    case 'configure':
        // Server-side configuration through the module's own GatewayManager, for versions whose admin screens
        // cannot run on this WHMCS (1.0.0 on 9.1). Reads {"username","password","settings":{...}} from stdin.
        require_once '/var/www/html/modules/addons/kwtsms/vendor/autoload.php';
        $in = json_decode((string) stream_get_contents(STDIN), true) ?: [];
        $r = \KwtSMS\WHMCS\GatewayManager::login((string) ($in['username'] ?? ''), (string) ($in['password'] ?? ''));
        foreach (($in['settings'] ?? []) as $k => $v) {
            \KwtSMS\WHMCS\GatewayManager::set((string) $k, (string) $v);
        }
        $out = ['login' => !empty($r['success'])];
        break;

    case 'version':
        $out = ['version' => Capsule::table('tbladdonmodules')->where('module', 'kwtsms')->where('setting', 'version')->value('value')];
        break;

    case 'orders':
        $out = ['orders' => Capsule::table('tblorders')->where('userid', (int) $argv[2])->count()];
        break;

    case 'lastinvoice':
        $out = ['invoiceid' => Capsule::table('tblinvoices')->where('userid', (int) $argv[2])->max('id')];
        break;

    case 'settings':
        // Module settings without secrets; volatile values (balance, sync time) and version are not compared.
        foreach (Capsule::table('tbladdonmodules')->where('module', 'kwtsms')->get(['setting', 'value']) as $s) {
            if (preg_match('/password|balance|sync|^access$|^version$/i', $s->setting)) {
                continue;
            }
            $out[$s->setting] = $s->value;
        }
        break;

    case 'rows':
        $out = Capsule::table('mod_kwtsms_log')->where('id', '>', (int) $argv[2])->orderBy('id')
            // 2026-12-10 13:25 +03: recipient_type added (customer or admin) for the 1.1.0 event cases. Boss 3166, #1153.
            ->get(['id', 'clientid', 'recipient_type', 'event', 'phone', 'message', 'result', 'error_code', 'api_reply'])->toArray();
        break;

    /*
     * 2026-12-10 13:25 +03: commands for the 13 new 1.1.0 events (admin.py events_new). Boss 3166, #1153.
     * Triggers go through localAPI wherever WHMCS fires the hook there; where it does not (no registrar, no server
     * module, the reminder cron) the hook is called with run_hook(), the dispatcher WHMCS itself uses, and the output
     * says so in "via".
     */
    case 'enable_new':
        // evt_<key> = 1 for every new client event, the three admin gates = 1, admin_phones = the test number ($argv[2]).
        require_once '/var/www/html/modules/addons/kwtsms/vendor/autoload.php';
        $keys = array_keys(\KwtSMS\WHMCS\Events::clientEvents());
        foreach ($keys as $k) {
            \KwtSMS\WHMCS\GatewayManager::set('evt_' . $k, '1');
        }
        foreach (['admin_ticket_open', 'admin_cancellation', 'admin_invoice_paid'] as $k) {
            \KwtSMS\WHMCS\GatewayManager::set('admin_evt_' . $k, '1');
        }
        \KwtSMS\WHMCS\GatewayManager::set('admin_phones', (string) ($argv[2] ?? ''));
        $out = ['client_events' => $keys];
        break;

    case 'setting':
        // setting <key> <value>: direct module settings write (used for the evt_invoice_created off/on case).
        require_once '/var/www/html/modules/addons/kwtsms/vendor/autoload.php';
        \KwtSMS\WHMCS\GatewayManager::set((string) $argv[2], (string) ($argv[3] ?? ''));
        $out = ['key' => $argv[2], 'value' => \KwtSMS\WHMCS\GatewayManager::get((string) $argv[2])];
        break;

    case 'setlang':
        // setlang <clientid> <language>: returns the previous value so the caller can restore it.
        $prev = Capsule::table('tblclients')->where('id', (int) $argv[2])->value('language');
        Capsule::table('tblclients')->where('id', (int) $argv[2])->update(['language' => (string) $argv[3]]);
        $out = ['previous' => (string) $prev];
        break;

    case 'createinvoice':
        // createinvoice <clientid>: Unpaid, one line item of 10.00 (localAPI CreateInvoice; fires InvoiceCreated).
        $r = localAPI('CreateInvoice', ['userid' => (int) $argv[2], 'status' => 'Unpaid', 'date' => date('Y-m-d'),
            'duedate' => date('Y-m-d', time() + 7 * 86400), 'paymentmethod' => 'banktransfer', 'sendinvoice' => false,
            'itemdescription1' => 'E2E line item', 'itemamount1' => '10.00', 'itemtaxed1' => '0']);
        $out = ['result' => $r['result'] ?? '', 'message' => $r['message'] ?? '', 'invoiceid' => $r['invoiceid'] ?? null];
        break;

    case 'reminder':
        // reminder <invoiceid>: NOT the cron. run_hook() with the same name and vars WHMCS passes from its
        // InvoiceAndTicketAutomation cron when it sends a payment reminder (type = reminder).
        run_hook('InvoicePaymentReminder', ['invoiceid' => (int) $argv[2], 'type' => 'reminder']);
        $out = ['via' => 'run_hook'];
        break;

    case 'lastorder':
        $o = Capsule::table('tblorders')->where('userid', (int) $argv[2])->orderByDesc('id')->first(['id', 'ordernum', 'invoiceid']);
        $out = $o ? (array) $o : [];
        break;

    case 'service':
        // service <clientid>: newest hosting service of the client; gives it a domain so {servicedomain} has a value.
        $h = Capsule::table('tblhosting')->where('userid', (int) $argv[2])->orderByDesc('id')->first(['id', 'domain', 'packageid']);
        if ($h) {
            // The service looks like a live one (Active) so the cancellation and module cases behave as on a real shop.
            Capsule::table('tblhosting')->where('id', $h->id)->update(['domainstatus' => 'Active']);
            if (trim((string) $h->domain) === '') {
                $h->domain = 'e2e-svc-' . $h->id . '.example.com';
                Capsule::table('tblhosting')->where('id', $h->id)->update(['domain' => $h->domain]);
            }
            $out = ['id' => $h->id, 'domain' => $h->domain, 'product' => Capsule::table('tblproducts')->where('id', $h->packageid)->value('name'),
                    'servertype' => Capsule::table('tblproducts')->where('id', $h->packageid)->value('servertype')];
        }
        break;

    case 'modulecmd':
        // modulecmd create|suspend|unsuspend|terminate <serviceid>: localAPI Module* first. If WHMCS did not fire the
        // hook there (no server module on the product: it stops before the hook) and no new SMS row appeared, fall back
        // to run_hook('AfterModule*', ['params' => [...]]) with the params WHMCS builds (serviceid, userid, pid, domain).
        $map = ['create' => ['ModuleCreate', 'AfterModuleCreate'], 'suspend' => ['ModuleSuspend', 'AfterModuleSuspend'],
                'unsuspend' => ['ModuleUnsuspend', 'AfterModuleUnsuspend'], 'terminate' => ['ModuleTerminate', 'AfterModuleTerminate']];
        [$api, $hook] = $map[$argv[2]];
        $sid = (int) $argv[3];
        $before = (int) Capsule::table('mod_kwtsms_log')->max('id');
        $before_dbg = (int) Capsule::table('mod_kwtsms_debug_log')->max('id');
        $r = localAPI($api, ['serviceid' => $sid]);
        $via = 'localAPI';
        $fired = (int) Capsule::table('mod_kwtsms_log')->max('id') > $before
            || (int) Capsule::table('mod_kwtsms_debug_log')->max('id') > $before_dbg;
        if (!$fired) {
            $h = Capsule::table('tblhosting')->where('id', $sid)->first(['userid', 'packageid', 'domain']);
            run_hook($hook, ['params' => ['serviceid' => $sid, 'userid' => (int) $h->userid, 'pid' => (int) $h->packageid,
                'domain' => (string) $h->domain, 'action' => $argv[2]]]);
            $via = 'run_hook (localAPI did not fire the hook: ' . substr((string) ($r['message'] ?? $r['result'] ?? ''), 0, 80) . ')';
        }
        $out = ['via' => $via, 'result' => $r['result'] ?? '', 'message' => $r['message'] ?? ''];
        break;

    case 'department':
        // One E2E support department (WHMCS has no localAPI to add one). Columns without a default are filled generically.
        $d = Capsule::table('tblticketdepartments')->where('name', 'E2E Support')->value('id');
        if (!$d) {
            $row = ['name' => 'E2E Support', 'description' => '', 'email' => 'e2e-support@example.com', 'hidden' => '', 'order' => 1];
            $d = Capsule::table('tblticketdepartments')->insertGetId(e2eFill('tblticketdepartments', $row));
        }
        $out = ['id' => (int) $d, 'name' => 'E2E Support'];
        break;

    case 'openticket':
        // openticket <clientid> <deptid>: localAPI OpenTicket (fires TicketOpen).
        $r = localAPI('OpenTicket', ['clientid' => (int) $argv[2], 'deptid' => (int) $argv[3], 'subject' => 'E2E ticket subject',
            'message' => 'E2E ticket body, never sent by SMS.', 'priority' => 'Medium']);
        $out = ['result' => $r['result'] ?? '', 'message' => $r['message'] ?? '', 'id' => $r['id'] ?? null, 'tid' => $r['tid'] ?? null];
        break;

    case 'ticketreply':
        // ticketreply <ticketid> <adminusername>: staff reply (localAPI AddTicketReply with adminusername fires TicketAdminReply).
        $r = localAPI('AddTicketReply', ['ticketid' => (int) $argv[2], 'message' => 'E2E staff reply, never sent by SMS.',
            'adminusername' => (string) $argv[3]]);
        $out = ['result' => $r['result'] ?? '', 'message' => $r['message'] ?? ''];
        break;

    case 'adddomain':
        // adddomain <clientid>: a tbldomains row for the client (no registrar in the test shop, so no order flow).
        $name = 'e2e-' . time() . '.example.com';
        $id = Capsule::table('tbldomains')->insertGetId(e2eFill('tbldomains', ['userid' => (int) $argv[2], 'type' => 'Register',
            'registrationdate' => date('Y-m-d'), 'domain' => $name, 'status' => 'Active', 'nextduedate' => date('Y-m-d', time() + 365 * 86400),
            'nextinvoicedate' => date('Y-m-d', time() + 365 * 86400), 'paymentmethod' => 'banktransfer']));
        $out = ['id' => (int) $id, 'domain' => $name];
        break;

    case 'domainhook':
        // domainhook registered|renewed <domainid>: run_hook() with the vars of a registrar module success.
        $d = Capsule::table('tbldomains')->where('id', (int) $argv[3])->first(['userid', 'domain']);
        $hook = $argv[2] === 'registered' ? 'AfterRegistrarRegistration' : 'AfterRegistrarRenewal';
        run_hook($hook, ['params' => ['domainid' => (int) $argv[3], 'userid' => (int) $d->userid, 'domain' => (string) $d->domain]]);
        $out = ['via' => 'run_hook'];
        break;

    case 'cancel':
        // cancel <serviceid>: localAPI AddCancelRequest (fires CancellationRequest).
        $r = localAPI('AddCancelRequest', ['serviceid' => (int) $argv[2], 'type' => 'End of Billing Period', 'reason' => 'E2E reason, never sent']);
        $out = ['result' => $r['result'] ?? '', 'message' => $r['message'] ?? ''];
        break;

    // Settings > Access (1.2.1): a desk role with the same WHMCS permissions as role 1 and add-on access,
    // so only the add-on's own role lists decide what it may do.
    case 'mkrole':
        $rid = (int) Capsule::table('tbladminroles')->insertGetId(e2eFill('tbladminroles', ['name' => 'E2E Desk']));
        foreach (Capsule::table('tbladminperms')->where('roleid', 1)->pluck('permid') as $perm) {
            Capsule::table('tbladminperms')->insert(['roleid' => $rid, 'permid' => (int) $perm]);
        }
        Capsule::table('tbladdonmodules')->updateOrInsert(['module' => 'kwtsms', 'setting' => 'access'], ['value' => '1,' . $rid]);
        // WHMCS grants add-on pages from AddonModulesPerms (roleid => [module => name]), not from 'access' alone.
        $perms = @unserialize((string) Capsule::table('tblconfiguration')->where('setting', 'AddonModulesPerms')->value('value'), ['allowed_classes' => false]);
        $perms = is_array($perms) ? $perms : [];
        $perms[$rid]['kwtsms'] = $perms[1]['kwtsms'] ?? 'kwtSMS';
        Capsule::table('tblconfiguration')->updateOrInsert(['setting' => 'AddonModulesPerms'], ['value' => serialize($perms)]);
        $out = ['roleid' => $rid, 'adminid' => (int) Capsule::table('tbladmins')->where('username', 'e2eadmin')->value('id')];
        break;

    case 'adminrole':
        // adminrole <adminid> <roleid>
        Capsule::table('tbladmins')->where('id', (int) $argv[2])->update(['roleid' => (int) $argv[3]]);
        $out = ['roleid' => (int) Capsule::table('tbladmins')->where('id', (int) $argv[2])->value('roleid')];
        break;

    case 'rawinvoice':
        // rawinvoice <userid>: an Unpaid invoice written directly, so no invoice hook fires and nothing is sent.
        $id = (int) Capsule::table('tblinvoices')->insertGetId(e2eFill('tblinvoices', [
            'userid' => (int) $argv[2], 'status' => 'Unpaid', 'total' => 5, 'subtotal' => 5,
            'date' => date('Y-m-d'), 'duedate' => date('Y-m-d', strtotime('+7 days')),
        ]));
        $out = ['invoiceid' => $id];
        break;

    case 'attempts':
        $out = Capsule::table('mod_kwtsms_attempts')->where('id', '>', (int) $argv[2])->orderBy('id')->get()->toArray();
        break;

    default:
        fwrite(STDERR, "usage: php events.php prepare|pay|addclient|client|lastinvoice|rows|attempts\n");
        exit(2);
}

echo json_encode($out, JSON_UNESCAPED_UNICODE), "\n";
