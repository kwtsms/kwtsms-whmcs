# End-to-end tests

Runs the kwtSMS module on a throwaway WHMCS in Docker and checks every client-side event through real WHMCS flows.

## Run

```bash
tests/e2e/run.sh /path/to/whmcs_v910_full.zip /path/to/e2e.env
tests/e2e/run.sh --upgrade-from 1.0.0 /path/to/whmcs_v910_full.zip /path/to/e2e.env
tests/e2e/run.sh -h
```

`e2e.env` (keep it private, mode 600):

```
WHMCS_LICENSE=...          # a development licence bound to http://localhost:8080 works
KWTSMS_USERNAME=...        # kwtSMS API username
KWTSMS_PASSWORD=...        # kwtSMS API password
KWTSMS_TEST_NUMBER=965XXXXXXXX
```

### Licence "Invalid"

A WHMCS development licence is bound to the IP address and directory it first saw. Inside Docker that is the web
container's IP, not your machine's. `compose.yml` pins the web container to `172.26.0.3` on a fixed subnet and serves
WHMCS from `/var/www/html`, so the bound values stay the same on every run.

If the admin area redirects to `licenseerror.php?status=Invalid`:
1. Open the licence in the WHMCS client area and read **Valid IPs** and **Valid Directory**.
2. Make `ipv4_address` in `compose.yml` and the web root match them (or reissue the licence there; it binds again
   on the next check).
3. Run again. Reissue is only needed when the licence must move to a new IP or directory.

## What it checks

| Case | Flow |
|---|---|
| Client registration SMS | visitor registers in the client area (phone with the country dropdown) |
| New order admin alert | the client orders through the cart; the alert names the client |
| Invoice paid SMS | the order's invoice is paid; the SMS carries the amount |
| Arabic SMS | Arabic registration template |
| Event off | no SMS when the event is switched off |
| No phone | a client without a phone is skipped |
| Gateway off | no SMS at all |
| Admin test SMS | the Send Test SMS button |
| 1.1.0 events (`events_new`, 2026-12-10, Boss 3166, #1153) | all new events switched on, then one case each: invoice created (localAPI `CreateInvoice`), payment reminder (`run_hook`, not the cron), order confirmation (cart), service active/suspended/unsuspended/terminated (localAPI `Module*`, `run_hook` fallback when the product has no server module), ticket open + staff reply (localAPI), domain registered/renewed (`run_hook`, no registrar), cancellation (localAPI `AddCancelRequest`), invoice paid client + admin rows, Arabic client, event off. Checks event key, recipient type, test number, placeholder values, no `{` left; 17 sends |
| Upgrade (`--upgrade-from`) | the published release is configured, replaced by this checkout, settings unchanged |

The module is built the way the release workflow builds it. Every send is in test mode, and the test build refuses any
recipient other than `KWTSMS_TEST_NUMBER`. Each run sends about 22 test messages (5 in the first cases, 17 in the 1.1.0 events); they hold credits until deleted from
the kwtSMS Sending Queue. Requires Docker, Python 3, Composer and port 8080 free. Exit code 0 means every case passed. It tests the committed code (`git archive HEAD`), not uncommitted changes.
