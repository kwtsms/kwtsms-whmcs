"""
FILE:      tests/e2e/admin.py
CREATED:   2026-11-08 08:40 +03
TASK:      whmcs-e2e (Boss 2026-11-08 08:26: test all client-side events, save the tests for easy redo)
AUTHOR:    M Alhassoun
WHAT:      Drives WHMCS over HTTP the way an admin and a client do (no browser): admin login and EULA, module
           activation and role access, gateway login and settings through the module's own AJAX endpoints, client
           registration, cart checkout; then checks every kwtSMS log row. Server-side steps go through events.php.
WHY:       A rerunnable end-to-end test of every client-side event (Boss 2026-11-08 08:26).
USAGE:     python3 admin.py setup|setup_old|snapshot|upgrade|events <admin_pass_file> <env_file>   (called by run.sh)
           python3 admin.py -h
DEPENDS:   Python 3 standard library; the stack from compose.yml on http://localhost:8080.
CHANGELOG:
  2026-11-08 08:40 +03  M Alhassoun  whmcs-e2e  first version
  2026-12-10 13:27 +03  M Alhassoun  Boss 3166, #1153  events_new(): cases for the 13 events of 1.1.0, run right after events()
"""
import html as H
import http.cookiejar
import json
import os
import re
import subprocess
import sys
import time
import urllib.parse
import urllib.request

B = "http://localhost:8080"
WEB = "kwtsms-whmcs-e2e-web-1"
ML = "/admin/addonmodules.php?module=kwtsms"
RESULTS = []


def env(path):
    return {m.group(1): m.group(2).strip().strip('"\'') for line in open(path)
            for m in [re.match(r'^([A-Z_]+)=(.*)$', line.strip())] if m}


class Browser:
    def __init__(self):
        self.jar = http.cookiejar.CookieJar()
        self.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar))

    def get(self, url):
        with self.op.open(B + url, timeout=120) as r:
            return r.read().decode('utf-8', 'replace')

    def post(self, url, data):
        req = urllib.request.Request(B + url, data=urllib.parse.urlencode(data, doseq=True).encode())
        with self.op.open(req, timeout=120) as r:
            return r.read().decode('utf-8', 'replace')


def attrs(tag):
    return {k.lower(): H.unescape(v) for k, v in re.findall(r'([a-zA-Z_:\[\]-]+)="([^"]*)"', tag)}


def form_fields(form_html):
    out = {}
    for tag in re.findall(r'<input[^>]*>', form_html):
        a = attrs(tag)
        if 'name' in a and a.get('type', 'text') not in ('checkbox', 'radio', 'submit', 'button', 'image'):
            out[a['name']] = a.get('value', '')
    return out


def token(page):
    m = re.search(r'name="token" value="([0-9a-f]+)"', page)
    if not m:
        raise SystemExit('no token on page')
    return m.group(1)


def srv(*args, stdin=None):
    """Run events.php inside the web container as www-data; returns parsed JSON. Secrets go through stdin."""
    r = subprocess.run(['docker', 'exec', '-i', '-u', 'www-data', WEB, 'php', '/e2e/events.php', *args],
                       capture_output=True, text=True, timeout=300, input=stdin or '')
    line = r.stdout.strip().splitlines()[-1] if r.stdout.strip() else ''
    try:
        return json.loads(line)
    except ValueError:
        raise SystemExit('events.php ' + args[0] + ' failed: ' + re.sub(r'<[^>]+>', ' ', r.stdout + r.stderr)[:400])


def admin_login(pw_file):
    b = Browser()
    page = b.get('/admin/login.php')
    r = b.post('/admin/dologin.php', {'token': token(page), 'username': 'e2eadmin', 'password': open(pw_file).read()})
    if 'eula-accept' in r:
        f = re.search(r'<form[^>]*frmActivateLicense.*?</form>', r, re.S).group(0)
        r = b.post('/admin/index.php?rp=/admin/eula-accept', form_fields(f))
    if 'dologin.php' in r and 'logout' not in r:
        raise SystemExit('admin login failed')
    return b


def module_ajax(b, endpoint, data):
    page = b.get(ML + '&tab=settings')
    m = re.search(r'const kwtToken = "([^"]*)"', page)
    if not m or not m.group(1):
        raise SystemExit('module page has no AJAX token')
    data = dict(data, token=m.group(1))
    return json.loads(b.post(ML + '&ajax=' + endpoint, data))


def check(name, ok, detail=''):
    RESULTS.append((name, bool(ok)))
    print(('PASS ' if ok else 'FAIL ') + name + ((': ' + detail) if detail else ''), flush=True)


def setup(pw_file, e, server_side=False):
    b = admin_login(pw_file)
    page = b.get('/admin/configaddonmods.php')
    m = re.search(r"window\.location='(/admin/configaddonmods\.php\?action=activate&(?:amp;)?module=kwtsms&(?:amp;)?token=[0-9a-f]+)'", page)
    if m:
        b.get(H.unescape(m.group(1)))
    page = b.get('/admin/configaddonmods.php')
    forms = [f for f in re.findall(r'<form[^>]*>.*?</form>', page, re.S) if 'access[kwtsms]' in f]
    if not forms:
        raise SystemExit('kwtSMS not activated (no access form)')
    act = attrs(re.match(r'<form[^>]*>', forms[0]).group(0)).get('action', '/admin/configaddonmods.php')
    data = form_fields(forms[0])
    data['access[kwtsms][1]'] = '1'
    b.post(act if act.startswith('/') else '/admin/' + act, data)
    print('module activated, Full Administrator access granted')
    srv('prepare')
    wanted = {'gateway_enabled': '1', 'test_mode': '1', 'admin_phones': e['KWTSMS_TEST_NUMBER'],
              'admin_evt_admin_new_order': '1'}
    if server_side:
        r = srv('configure', stdin=json.dumps({'username': e['KWTSMS_USERNAME'], 'password': e['KWTSMS_PASSWORD'],
                                                'settings': wanted}))
        if not r.get('login'):
            raise SystemExit('gateway login (server side) failed')
    else:
        r = module_ajax(b, 'gateway_action', {'action': 'login', 'username': e['KWTSMS_USERNAME'], 'password': e['KWTSMS_PASSWORD']})
        if not r.get('success'):
            raise SystemExit('gateway login failed: ' + str(r.get('error', ''))[:120])
        module_ajax(b, 'gateway_action', dict(wanted, action='save_settings'))
    s = srv('settings')
    if s.get('test_mode') != '1' or s.get('gateway_enabled') != '1':
        raise SystemExit('settings not saved (test mode must be on)')
    print('gateway connected, enabled, test mode on, admin phone = test number')


def register(email, e, firstname='E2E', language=None):
    """Client-area registration as a visitor; returns the logged-in client Browser."""
    c = Browser()
    # 2026-12-03 18:59 +03: optional client-area language (e.g. 'arabic') picked before registering, #1954.
    if language:
        c.get('/index.php?language=' + language)
    page = c.get('/register.php')
    local = e['KWTSMS_TEST_NUMBER'][3:] if e['KWTSMS_TEST_NUMBER'].startswith('965') else e['KWTSMS_TEST_NUMBER']
    data = {'token': token(page), 'register': 'true', 'firstname': firstname, 'lastname': 'Client', 'email': email,
            'country-calling-code-phonenumber': '965', 'phonenumber': local, 'companyname': '',
            'address1': 'Street 1', 'address2': '', 'city': 'Kuwait', 'state': 'Capital', 'postcode': '13001',
            'country': 'KW', 'password': 'E2e!' + str(int(time.time())) + 'xQ', 'accepttos': 'on'}
    data['password2'] = data['password']
    r = c.post('/register.php', data)
    errs = re.findall(r'<li>([^<]{3,160})</li>', r[r.find('alert-danger'):r.find('alert-danger') + 2000]) if 'alert-danger' in r else []
    if errs:
        print('  registration errors:', errs[:3])
    return c


def checkout(c, pid):  # result checked through the orders table
    c.get('/cart.php?a=add&pid=%d&billingcycle=monthly' % pid)
    page = c.get('/cart.php?a=checkout')
    data = {'token': token(page), 'submit': 'true', 'custtype': 'existing', 'paymentmethod': 'banktransfer',
            'accepttos': 'on', 'notes': ''}
    r = c.post('/cart.php?a=checkout', data)
    return 'complete' in r or 'Order Confirmation' in r or 'Order Number' in r


def rows_since(n):
    return srv('rows', str(n))


def events(pw_file, e):
    num = e['KWTSMS_TEST_NUMBER']
    pid = srv('prepare')['pid']
    stamp = str(int(time.time()))
    b = admin_login(pw_file)

    # 1. Client registration (ClientAdd) through the client area, phone entered with the country dropdown
    base = srv('prepare')['maxlog']
    email1 = 'e2e.reg.%s@example.com' % stamp
    c = register(email1, e)
    cl = srv('client', email1)
    rows = rows_since(base)
    ok = [r for r in rows if r['event'] == 'client_registration' and r['result'] == 'OK' and r['phone'] == num]
    check('client registration SMS (ClientAdd)', cl and len(ok) == 1,
          'client %s, stored phone format %s, rows %d' % (cl.get('id') if cl else None,
                                                            re.sub(r'\d', '9', (cl or {}).get('phonenumber', '')), len(rows)))

    # 2. Order through the cart (AfterShoppingCartCheckout) -> admin alert to the admin phone
    base = srv('prepare')['maxlog']
    checkout(c, int(pid))
    placed = srv('orders', str(cl['id']))['orders'] if cl else 0
    rows = rows_since(base)
    ok = [r for r in rows if r['event'] == 'admin_new_order' and r['result'] == 'OK' and r['phone'] == num
          and 'Guest' not in r['message'] and 'E2E' in r['message']]
    check('new order admin alert names the client (AfterShoppingCartCheckout)', placed == 1 and len(ok) == 1,
          'orders %s, rows %d' % (placed, len(rows)))

    # 3. Invoice paid (InvoicePaid): pay the order's invoice
    base = srv('prepare')['maxlog']
    inv = srv('lastinvoice', str(cl['id']))['invoiceid'] if cl else None
    paid = srv('pay', str(inv)) if inv else {}
    rows = rows_since(base)
    ok = [r for r in rows if r['event'] == 'invoice_paid' and r['result'] == 'OK' and r['phone'] == num
          and '10.00' in r['message']]
    check('invoice paid SMS (InvoicePaid)', paid.get('status') == 'Paid' and len(ok) == 1,
          'invoice %s %s, rows %d' % (inv, paid.get('status'), len(rows)))

    # 4. Arabic template on registration: Unicode path
    ar = 'مرحبا {firstname}، تم إنشاء حسابك في {companyname}.'
    r = module_ajax(b, 'gateway_action', {'action': 'save_templates', 'evt_client_registration': '1', 'tpl_client_registration': ar})
    base = srv('prepare')['maxlog']
    register('e2e.ar.%s@example.com' % stamp, e, firstname='Ali')
    rows = rows_since(base)
    ok = [r for r in rows if r['event'] == 'client_registration' and r['result'] == 'OK' and 'مرحبا' in r['message']]
    check('Arabic registration SMS', r.get('success') and len(ok) == 1, 'rows %d' % len(rows))

    # 4b. 2026-12-03 18:59 +03, #1954: a client who registers in Arabic gets the Arabic template
    # (tpl_client_registration_ar), while the English template is English.
    module_ajax(b, 'gateway_action', {'action': 'save_templates', 'tpl_client_registration': 'Welcome {firstname} to {companyname}.'})
    base = srv('prepare')['maxlog']
    register('e2e.arlang.%s@example.com' % stamp, e, firstname='Ali', language='arabic')
    rows = rows_since(base)
    ok = [r for r in rows if r['event'] == 'client_registration' and r['result'] == 'OK' and r['phone'] == num
          and re.search('[؀-ۿ]', r['message']) and 'Welcome' not in r['message']]
    # 2026-12-03 19:51 +03: stored client language and message start in the line, to explain a failure, #1954.
    lang = srv('client', 'e2e.arlang.%s@example.com' % stamp).get('language')
    check('Arabic client gets the Arabic template', len(ok) == 1,
          'rows %d, client language %r, message %r' % (len(rows), lang, rows[0]['message'][:25] if rows else ''))

    # 5. Event switched off: no SMS
    module_ajax(b, 'gateway_action', {'action': 'save_templates', 'evt_client_registration': '0'})
    base = srv('prepare')['maxlog']
    register('e2e.off.%s@example.com' % stamp, e)
    rows = rows_since(base)
    check('registration with the event off sends nothing', len(rows) == 0, 'rows %d' % len(rows))
    module_ajax(b, 'gateway_action', {'action': 'save_templates', 'evt_client_registration': '1'})

    # 6. Client without a phone (created through the API): skipped, no SMS
    base = srv('prepare')['maxlog']
    a = srv('addclient', 'e2e.nophone.%s@example.com' % stamp)
    rows = rows_since(base)
    check('client without a phone is skipped', a.get('result') == 'success' and len(rows) == 0,
          'addclient %s, rows %d' % (a.get('result'), len(rows)))

    # 7. Gateway disabled: no SMS for any event
    module_ajax(b, 'gateway_action', {'action': 'save_settings', 'gateway_enabled': '0'})
    base = srv('prepare')['maxlog']
    register('e2e.gwoff.%s@example.com' % stamp, e)
    rows = rows_since(base)
    check('gateway off sends nothing', len(rows) == 0, 'rows %d' % len(rows))
    module_ajax(b, 'gateway_action', {'action': 'save_settings', 'gateway_enabled': '1'})

    # 8. Admin test SMS from the settings page
    base = srv('prepare')['maxlog']
    r = module_ajax(b, 'test_sms', {'phone': num})
    rows = rows_since(base)
    check('admin test SMS', r.get('success') and len(rows) == 1 and rows[0]['result'] == 'OK', 'rows %d' % len(rows))

    # 2026-12-10 13:26 +03: client, browser and shop of the flow above, for the 1.1.0 cases. Boss 3166, #1153.
    STATE.update(c=c, cl=cl, pid=int(pid))
    events_new(pw_file, e)
    finish()


def finish():
    """Summary line and exit code (moved out of events() on 2026-12-10 13:26 +03 so events_new runs before it; same text)."""
    sent = sum(1 for r in rows_since(0) if r['result'] == 'OK')
    failed = [n for n, ok in RESULTS if not ok]
    print('%d/%d cases passed; %d test=1 messages sent (each holds credits until deleted from the Sending Queue)'
          % (len(RESULTS) - len(failed), len(RESULTS), sent))
    sys.exit(1 if failed else 0)


STATE = {}
ARABIC = re.compile('[؀-ۿ]')
NEW_SENDS = 17  # expected test=1 sends of events_new, see the table in its docstring


def events_new(pw_file, e):
    """
    2026-12-10 13:26 +03: cases for the 13 SMS events added in 1.1.0 (Boss 3166, #1153). Each case triggers a real WHMCS
    flow through events.php (localAPI where WHMCS fires the hook there, run_hook() where it cannot: no cron, no registrar,
    no server module), then reads the new log rows and checks the event key, recipient type, test number, the key
    placeholder values and that no '{' is left. Every send is test=1 (test_mode is checked, and the test build refuses
    anything else). Expected sends:
      invoice_created 1, invoice_reminder 1, checkout 3 (order_confirmation, admin_new_order, invoice_created),
      service_active/suspended/unsuspended/terminated 4, admin_ticket_open + ticket_reply 2, domain_registered +
      domain_renewed 2, admin_cancellation 1, invoice_paid + admin_invoice_paid 2, Arabic invoice_created 1, OFF case 0
      = 17.
    """
    num = e['KWTSMS_TEST_NUMBER']
    cl, c, pid = STATE.get('cl'), STATE.get('c'), STATE.get('pid')
    if not cl or not c:
        raise SystemExit('events_new needs the client and browser of events()')
    cid = str(cl['id'])
    start = srv('prepare')['maxlog']

    def fresh():
        return srv('prepare')['maxlog']

    def of(rows, event):
        return [r for r in rows if r['event'] == event]

    def good(r, rtype, *needles):
        return (r['result'] == 'OK' and r['recipient_type'] == rtype and r['phone'] == num and '{' not in r['message']
                and all(str(n) in r['message'] for n in needles))

    def one(name, base, event, rtype, needles, detail=''):
        """Exactly one new row of this event, right recipient type, test number, needles present, no '{'."""
        rows = of(rows_since(base), event)
        ok = len(rows) == 1 and good(rows[0], rtype, *needles)
        check(name, ok, '%s rows %d%s' % (detail, len(rows), '' if ok or not rows else ', message %r' % rows[0]['message'][:90]))
        return rows

    # Switch ON every new client event and the three admin gates; admin phone = the test number.
    r = srv('enable_new', num)
    s = srv('settings')
    want = ['evt_' + k for k in r['client_events']] + ['admin_evt_admin_ticket_open', 'admin_evt_admin_cancellation',
                                                       'admin_evt_admin_invoice_paid']
    check('1.1.0 events switched on, admin phone is the test number, test mode on',
          all(s.get(k) == '1' for k in want) and s.get('admin_phones', '').strip() == num and s.get('test_mode') == '1',
          '%d settings checked' % len(want))

    # 1. invoice_created: localAPI CreateInvoice (Unpaid, 10.00)
    base = fresh()
    inv = srv('createinvoice', cid)
    one('invoice_created SMS (CreateInvoice)', base, 'invoice_created', 'customer', ['#%s' % inv['invoiceid'], '10.00'],
        'invoice %s %s,' % (inv.get('invoiceid'), inv.get('result')))

    # 2. invoice_reminder: run_hook('InvoicePaymentReminder'), the hook the cron fires; not the cron itself
    base = fresh()
    srv('reminder', str(inv['invoiceid']))
    one('invoice_reminder SMS (run_hook InvoicePaymentReminder)', base, 'invoice_reminder', 'customer',
        ['#%s' % inv['invoiceid'], '10.00'])

    # 3. order_confirmation: a second checkout of the same client, now that the new events are on (an upgraded site had
    #    them off during events()); the admin alert and the client row must both appear.
    base = fresh()
    checkout(c, pid)
    o = srv('lastorder', cid)
    num_shown = (o.get('ordernum') or str(o.get('id', '')))
    rows = rows_since(base)
    one('order_confirmation SMS (client row of the checkout)', base, 'order_confirmation', 'customer', [num_shown],
        'order %s,' % o.get('id'))
    one('admin_new_order alert still sent next to it', base, 'admin_new_order', 'admin', [], 'rows %d,' % len(rows))

    # 4-7. service events on the newest hosting service. Module commands need a server module; the product has none, so
    #      events.php tries localAPI ModuleX first and falls back to run_hook('AfterModuleX') when WHMCS does not fire
    #      the hook; the "via" is in the detail. service_terminated is off by default and was switched on above.
    svc = srv('service', cid)
    needles = [svc.get('product'), svc.get('domain')]
    for cmd, event in (('create', 'service_active'), ('suspend', 'service_suspended'),
                       ('unsuspend', 'service_unsuspended'), ('terminate', 'service_terminated')):
        if cmd == 'terminate':
            # 12 runs before the terminate: a terminated service may be refused by AddCancelRequest.
            base = fresh()
            cx = srv('cancel', str(svc['id']))
            one('admin_cancellation SMS (localAPI AddCancelRequest)', base, 'admin_cancellation', 'admin',
                [svc.get('product'), 'End of Billing Period', 'E2E'], 'cancel %s %s,' % (cx.get('result'), cx.get('message', '')[:50]))
        base = fresh()
        m = srv('modulecmd', cmd, str(svc['id']))
        one('%s SMS (Module%s)' % (event, cmd.capitalize()), base, event, 'customer', needles, 'via %s,' % m.get('via'))

    # 8 + 11. ticket: OpenTicket (admin alert), then a staff reply (client SMS)
    dept = srv('department')
    base = fresh()
    t = srv('openticket', cid, str(dept['id']))
    one('admin_ticket_open SMS (localAPI OpenTicket)', base, 'admin_ticket_open', 'admin', [t.get('tid'), dept['name'], 'E2E'],
        'ticket %s %s,' % (t.get('tid'), t.get('result')))
    base = fresh()
    rp = srv('ticketreply', str(t.get('id')), 'e2eadmin')
    one('ticket_reply SMS (localAPI AddTicketReply as staff)', base, 'ticket_reply', 'customer', [t.get('tid')],
        'reply %s %s,' % (rp.get('result'), rp.get('message', '')[:50]))

    # 9 + 10. domains: a tbldomains row, then the registrar-success hooks via run_hook (no registrar in the test shop)
    d = srv('adddomain', cid)
    base = fresh()
    srv('domainhook', 'registered', str(d['id']))
    one('domain_registered SMS (run_hook AfterRegistrarRegistration)', base, 'domain_registered', 'customer', [d['domain']])
    base = fresh()
    srv('domainhook', 'renewed', str(d['id']))
    one('domain_renewed SMS (run_hook AfterRegistrarRenewal)', base, 'domain_renewed', 'customer', [d['domain']])

    # 13. pay the case-1 invoice: client invoice_paid unchanged in form (amount) plus the admin row
    base = fresh()
    paid = srv('pay', str(inv['invoiceid']))
    one('invoice_paid client SMS still sent, with the amount', base, 'invoice_paid', 'customer', ['10.00'],
        'invoice %s,' % paid.get('status'))
    one('admin_invoice_paid SMS (InvoicePaid, admin hook)', base, 'admin_invoice_paid', 'admin',
        ['#%s' % inv['invoiceid'], '10.00', 'E2E'])

    # Arabic: the client's language is arabic, so invoice_created uses the Arabic template
    prev = srv('setlang', cid, 'arabic')['previous']
    base = fresh()
    ia = srv('createinvoice', cid)
    rows = of(rows_since(base), 'invoice_created')
    check('invoice_created in Arabic for an Arabic client', len(rows) == 1 and good(rows[0], 'customer', '#%s' % ia['invoiceid'])
          and bool(ARABIC.search(rows[0]['message'])), 'rows %d' % len(rows))
    srv('setlang', cid, prev)

    # OFF: evt_invoice_created = 0, a new invoice sends nothing
    srv('setting', 'evt_invoice_created', '0')
    base = fresh()
    srv('createinvoice', cid)
    rows = rows_since(base)
    check('invoice_created off sends nothing', len(rows) == 0, 'rows %d' % len(rows))
    srv('setting', 'evt_invoice_created', '1')

    allnew = rows_since(start)
    check('every new-event row went to the test number only', all(r['phone'] == num for r in allnew), 'rows %d' % len(allnew))
    print('events_new: expected %d test=1 sends, got %d' % (NEW_SENDS, len([r for r in allnew if r['result'] == 'OK'])))
    check('events_new sent exactly the expected number of test=1 messages',
          len([r for r in allnew if r['result'] == 'OK']) == NEW_SENDS, 'expected %d' % NEW_SENDS)


def setup_old(pw_file, e):
    """Old release: activate through the admin, configure through GatewayManager (its screens may not run here)."""
    setup(pw_file, e, server_side=True)


def snapshot(pw_file, e):
    print(json.dumps(srv('settings'), sort_keys=True, indent=1, ensure_ascii=False))


def upgrade(pw_file, e):
    b = admin_login(pw_file)
    b.get('/admin/configaddonmods.php')
    b.get(ML)
    v = srv('version').get('version')
    want = os.environ.get('E2E_EXPECT_VERSION', '')
    check('upgrade: WHMCS records the new module version', bool(want) and v == want, 'version %s, expected %s' % (v, want))



def roles(pw_file, e):
    """Settings > Access (1.2.2): send and change role lists, checked on the server. Sends no SMS: the allowed
    send calls use an empty phone or a missing invoice, so they pass the role check and stop before any send.
    Runs after setup (run.sh --roles)."""
    r = srv('mkrole')
    rid, aid = str(r['roleid']), str(r['adminid'])
    refused = lambda a: 'not allowed' in str(a.get('error', ''))
    b = admin_login(pw_file)
    page = b.get(ML + '&tab=settings')
    check('roles: role 1 sees the Access card with both lists', 'kwt-role-send' in page and 'kwt-role-change' in page
          and 'E2E Desk' in page and 'Read-only:' not in page)
    cid = str(srv('addclient', 'roles-%d@example.com' % int(time.time()))['clientid'])
    inv = str(srv('createinvoice', cid)['invoiceid'])  # client has no phone: the invoice SMS is skipped
    check('roles: role 1 gets the pay link box', 'kwt-paylink-' + inv in b.get('/admin/invoices.php?action=edit&id=' + inv))
    srv('adminrole', aid, rid)
    page = b.get(ML + '&tab=settings')
    check('roles: desk role sees a read-only page', 'Read-only:' in page and 'data-kwt-need="change"' in page)
    before = srv('settings')
    check('roles: desk role cannot save settings', refused(module_ajax(b, 'gateway_action', {'action': 'save_settings', 'test_mode': '0'})))
    check('roles: desk role cannot log the gateway out', refused(module_ajax(b, 'gateway_action', {'action': 'logout'})))
    check('roles: desk role cannot add itself to the lists',
          refused(module_ajax(b, 'gateway_action', {'action': 'save_access', 'send_roles': rid, 'change_roles': rid})))
    check('roles: desk role cannot clear the SMS log', refused(module_ajax(b, 'clear_log', {'log': 'sms'})))
    check('roles: desk role cannot refresh (in no list)', refused(module_ajax(b, 'gateway_action', {'action': 'reload'})))
    check('roles: desk role cannot send a test SMS', refused(module_ajax(b, 'test_sms', {'phone': 'abc'})))
    check('roles: desk role cannot send a pay link', refused(module_ajax(b, 'paylink_send', {'invoiceid': inv})))
    check('roles: desk role gets no pay link box', 'kwt-paylink-' + inv not in b.get('/admin/invoices.php?action=edit&id=' + inv))
    after = srv('settings')
    check('roles: refused calls changed nothing', before == after and 'access_change_roles' not in after, str(after.get('test_mode')))
    srv('setting', 'access_send_roles', '1,' + rid)
    a = module_ajax(b, 'test_sms', {'phone': ''})
    check('roles: send list lets the desk role use Send Test SMS', a.get('error') == 'Phone number is required.', str(a.get('error', ''))[:60])
    a = module_ajax(b, 'paylink_send', {'invoiceid': '999999'})
    check('roles: send list lets the desk role use the pay link', not refused(a) and not a.get('success'), str(a.get('error', ''))[:60])
    a = module_ajax(b, 'gateway_action', {'action': 'reload'})
    check('roles: send list may refresh balance and sender IDs', not refused(a), str(a.get('error', ''))[:60])
    check('roles: send list still cannot change settings', refused(module_ajax(b, 'gateway_action', {'action': 'save_settings', 'test_mode': '0'})))
    a = json.loads(b.post(ML + '&ajax=clear_log', {'log': 'sms', 'token': 'bad'}))
    check('roles: a call without the page token is refused first', a.get('error') == 'Invalid token.', str(a.get('error')))
    srv('adminrole', aid, '1')
    a = module_ajax(b, 'gateway_action', {'action': 'save_access', 'send_roles': '1', 'change_roles': ''})
    check('roles: role 1 saves the lists and keeps its own change role', a.get('success') and a.get('send_roles') == [1]
          and a.get('change_roles') == [1], json.dumps(a)[:80])
    check('roles: no SMS was sent', not [x for x in rows_since(0) if x['result'] == 'OK'])
    finish()


if __name__ == '__main__':
    if len(sys.argv) < 2 or sys.argv[1] in ('-h', '--help'):
        print(__doc__)
        sys.exit(0)
    if len(sys.argv) != 4 or sys.argv[1] not in ('setup', 'setup_old', 'snapshot', 'upgrade', 'events', 'roles'):
        print('usage: admin.py setup|setup_old|snapshot|upgrade|events|roles <admin_pass_file> <env_file>')
        sys.exit(2)
    globals()[sys.argv[1]](sys.argv[2], env(sys.argv[3]))
