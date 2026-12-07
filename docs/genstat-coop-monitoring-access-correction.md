# GENSTAT COOP monitoring access correction

7 December 2026 · Local implementation and verification · `main` at `566780b` with the preceding monitoring implementation already in the working tree.

## Symptom and access model

The initial monitoring implementation required Apache to populate `REMOTE_USER`. Normal GENSTAT reports do not require that identity. The added check hid the toolbar button, prevented capture of account details, and rejected monitoring requests without a server-authenticated username.

COOP Consumption now follows the regular report access model. Anyone who can access the report interface can view its registered account monitoring details, including codes and names, through their own valid report session. No login, Apache configuration change, or Settings PIN grant is required to view the modal. Existing administrative access rules still govern account management and configuration.

## Implementation

- [`base-report.php`](../base-report.php) renders the existing lightning-bolt button immediately after Recovered Sales and includes the modal and script whenever it renders the report.
- [`lib/coop-summary.php`](../lib/coop-summary.php) always captures monitoring rows during the same `coop_summary_values()` and `base_report_sql()` path that produces Row 26. It reuses validated selected-month billing and the existing registry mapping. No extra cloud call is made.
- [`coop-monitoring-api.php`](../coop-monitoring-api.php) accepts the existing report session. It retains POST and request-field restrictions, active-month and CSRF validation, current workbook hash and working-ID checks, and matching saved snapshot revision. It closes the session without writing report state, and returns only the monitoring projection. Cross-session IDs and arbitrary account queries are rejected.
- [`lib/coop-monitoring.php`](../lib/coop-monitoring.php) removes the monitoring-only identity helper. [`lib/monthly-snapshot.php`](../lib/monthly-snapshot.php) stops attaching that identity to working reports. The saved payload and checksum format are unchanged.
- [`tests/coop-monitoring-browser.cjs`](../tests/coop-monitoring-browser.cjs), [`tests/coop-summary.php`](../tests/coop-summary.php), and [`tools/run-tests.cjs`](../tools/run-tests.cjs) exercise the normal login-free report context with isolated billing fixtures. The fixture no longer supplies an authenticated report username.

Existing actor attribution for administrative operations, eligibility and NULL-to-zero rules, the protected Settings actions, source labels, stale-response checks, and snapshot replay remain in use.

## Actual localhost verification

Opened the regular Apache application at `/genstat/base-report.php?month=202607` in a fresh browser without a supplied identity or Settings PIN. The report and monitoring endpoint both returned HTTP 200. COOP Consumption was visible beside Recovered Sales, opened immediately, and displayed July 2026. The operational July snapshot predated account-level capture, so the modal correctly reported unavailable detail. Closing with Escape restored toolbar focus. The July snapshot SHA-256 was identical before and after this visit.

- [Desktop toolbar on localhost](screenshots/coop-access-toolbar-localhost.png)
- [Opened modal on localhost](screenshots/coop-access-modal-localhost.png)

The populated view was verified separately using November fixture data without login: Araceli 146.00 Available, Dumaran 0.00 No Billing, and J26 146.00. Live November billing was not refreshed for this verification.

## Regression results

| Check | Observed result | Status |
|---|---|---|
| T01 | Toolbar button visible without `REMOTE_USER` on localhost and in fixture | Pass |
| T02 | Fresh browser session required no login | Pass |
| T03 | Settings endpoints remained locked while monitoring opened | Pass |
| T04 | Button opened the dialog | Pass |
| T05 | Login-free November report captured the two account rows | Pass |
| T06 | Valid existing report session returned HTTP 200 | Pass |
| T07 | Both registered fixture rows displayed | Pass |
| T08 | November 146.00 and October 311.00 fixture totals stayed separate | Pass |
| T09 | Code, name and area searches returned the expected rows | Pass |
| T10 | Araceli and Dumaran filtered individually | Pass |
| T11 | Two registered, one with billing, one missing, 146.00 total | Pass |
| T12 | Araceli subtotal 146.00 and Dumaran subtotal 0.00 | Pass |
| T13 | Missing billing showed 0.00 and No Billing | Pass |
| T14 | Retrieval errors showed a dash and unavailable or partial totals | Pass |
| T15 | Invalid CSRF token returned 403 | Pass |
| T16 | Invalid working ID returned 403 and invalid workbook hash returned 409 | Pass |
| T17 | Wrong active report month returned 403 | Pass |
| T18 | Cross-session credentials and a foreign working ID with the caller’s own CSRF token both returned 403 | Pass |
| T19 | Arbitrary account lookup field returned 400 | Pass |
| T20 | The existing COOP browser suite exercised PIN setup and verification | Pass |
| T21 | Locked-session list, enrollment, transfer and deletion requests returned 403 | Pass |
| T22 | Modal opening and filtering left the billing-call count unchanged | Pass |
| T23 | J26 manual override stayed 200.00 while the modal total stayed 146.00 | Pass |
| T24 | Saved snapshot bytes were unchanged after both captured and legacy replay in fixtures, and on the localhost July visit | Pass |
| T25 | Desktop light mode displayed correctly | Pass |
| T26 | Desktop dark mode displayed correctly | Pass |
| T27 | Mobile modal fit the viewport with internal table scrolling | Pass |
| T28 | Recovered Sales opened and loaded its Add Row control | Pass |
| T29 | Existing COOP aggregation and HTTPS suites passed | Pass |
| T30 | Monitoring browser regression passed without injected authentication | Pass |

## Scope and Git status

No cloud API update, database migration, Apache change, or operational snapshot rewrite was required. The earlier monitoring working-tree changes remain local. This correction updates the access, dataset and session code and its fixtures, adds this report and two localhost screenshots, and adds a superseding note to the original monitoring report. Nothing was committed, pushed or deployed.
