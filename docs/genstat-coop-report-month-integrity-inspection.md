# GENSTAT COOP Consumption report month integrity inspection

Inspection date **7 December 2026 (Asia/Manila)**. Source baseline **`82e9672`**.

## 1. Executive summary

**The reported incident does not establish that last month’s COOP values were used.** Normal month selection, the billing predicates and the cache namespaces all carry the selected month. A November fixture did not pull an October cache entry, and a delayed September refresh did not populate October or November.

Two distinct problems were reproduced. First, a mock HTTPS response labeled November at the envelope level carried an account result explicitly labeled October. GENSTAT accepted its KWH. The checked-in endpoint binds the requested month and emits no per-account billing month, so this demonstrates a client trust-boundary gap, not a mismatch observed at the deployed endpoint. Second, a rejected or absent COOP total can be replaced by an independently cached same-period cell value that lacks account/configuration validation. With no such value, the cell may stay blank while dependent sales formulas treat it as zero. July can also display the reference workbook’s seeded numbers.

J26 combines Araceli and Dumaran. B26 is Main, the worksheet label for Puerto Princesa City. The exact incident month, individual account/billing statuses and displayed fallback values could not be attributed from the warning and files. Strict restore was reproduced aborting before any report write when one account lacked usable KWH.

## 2. Existing COOP Consumption architecture

| Component | Entry point and behavior |
|---|---|
| Reference workbook and mapping | [`lib/base-report.php:26–55`](../lib/base-report.php#L26) reads `excel-files/reference/GENSTAT_BASE.xlsx`, validates the `Jul26` sheet and derives report metadata. [`lib/report-areas.php:8`](../lib/report-areas.php#L8) builds the area headings. [`lib/coop-summary.php:7–28`](../lib/coop-summary.php#L7) validates the row, area headings and writable input classification and assigns AreaIDs. |
| Enrollment | [`partials/coop-phase1.php`](../partials/coop-phase1.php), [`assets/coop-registered-accounts.js:108–121`](../assets/coop-registered-accounts.js#L108) and [`coop-phase1-api.php:23–36`](../coop-phase1-api.php#L23) handle account list/add/transfer/remove. [`lib/coop-registered-accounts.php:53–83,97–149,217–278`](../lib/coop-registered-accounts.php#L53) resolves and manages codes against `coop_registered_accounts`; assignments reference `area_master`. [Migrations 005](../migrations/005-coop-account-management.sql) and [006](../migrations/006-coop-unresolved-accounts.sql) define the registry and unresolved accounts. There is no effective-month enrollment history in this code path. |
| Connection and optional SQL preview | [`assets/coop-phase1.js:120–128`](../assets/coop-phase1.js#L120), [`coop-phase1-api.php:37–106`](../coop-phase1-api.php#L37) and [`lib/coop-phase1.php:65–121,354–404`](../lib/coop-phase1.php#L65) handle connection profiles and a separate query preview. Encrypted private settings use explicit server environment configuration or Windows/XAMPP private storage. The report row uses registered accounts and the connection, not the COOP preview’s saved SQL. |
| Monthly billing | [`coop_registered_month(), coop_registered_billing(), coop_registered_amount()`](../lib/coop-registered-accounts.php#L151) use HTTPS or direct SQL. [`coop_https_month()`](../lib/coop-https-client.php#L153) sends batches of up to 100 account codes. The deployed-source counterpart is [`deploy/coop-https-api/public/coop.php`](../deploy/coop-https-api/public/coop.php#L148). Active canonical identities are resolved against `master`; monthly records are read from `billhistory`. |
| SQL Query Settings | [`query-settings-api.php:11–26`](../query-settings-api.php#L11) validates month, template and working context. [`lib/query-settings.php:64–81,101–116,175–185,202–258`](../lib/query-settings.php#L202) binds the month and validates results where a period marker is present. It excludes the COOP row key `genstat-base/Jul26/A26` from configurable rows and preview execution. Strict restore gathers applicable SQL values and formula replacements before COOP reconciliation. |
| Overlay, calculation, export | [`base_report_sql(), coop_summary_values()`](../lib/coop-summary.php#L31) produce the COOP overlay. [`base_report_calculate()`](../lib/base-report.php#L66) merges SQL replacement and live/effective inputs into `FormulaEngine`. [`assets/base-report.js:296–313`](../assets/base-report.js#L296) renders the API calculation. [`base_report_export()`](../lib/base-report-export.php#L5) uses the same effective totals and the reference workbook. |
| Refresh and restore | [`base-report.php:20–49,89–96,155–160`](../base-report.php#L20) owns load, refresh and restore actions. [`assets/base-report.js:654–668,722–769,791–841`](../assets/base-report.js#L654) handles event-driven refresh, restore and selectors. [`base_report_restore()`](../lib/base-report-restore.php#L4) owns restore validation and publication. |

## 3. Affected cell and area identification

Verified by loading the actual reference workbook with `base_report_layout()`, resolving `coop_summary_targets()` and separately reading `area_master` and the registry under explicit read-only transactions.

| Cell | Workbook heading | Database area | Current enrollment (masked) | Seeded workbook value |
|---|---|---|---|---:|
| J26 | Araceli / Dumaran | 4, Araceli; 20, Dumaran | One stored canonical account in each area (two total) | 204 |
| B26 | Main | 1, Puerto Princesa City | 22 stored canonical accounts | 27,890 |

Stored canonical numbers were populated for all 24 applicable enrollments at inspection. Counts identify each masked population. The canonical account sets in the effective cache for July through October matched the current sets for these two cells. A persisted number establishes a prior registry resolution. Current active status and billing availability require source evidence for the relevant request.

| Stored report period | B26 effective history / latest KWH | J26 effective history / latest KWH | Evidence |
|---|---:|---:|---|
| 202607 | 27,890.00 | 371.00 | Effective `sqlManualRestore` generation and saved July snapshot; the raw sidecar also carried both history values. A B26 override present in the raw sidecar was absent from the effective generation and did not control this read. |
| 202608 | 24,670.00 | 368.00 | Monthly SQL-manual sidecar. The August base draft separately has B26 value `24670`; that number alone cannot establish account-level provenance. |
| 202609 | 22,639.00 | 331.00 | Monthly SQL-manual sidecar. |
| 202610 | 39,547.00 | 311.00 | Monthly SQL-manual sidecar. |
| 202611 | No scoped COOP history observed | No scoped COOP history observed | Illustrative test month. The local catalog under inspection contained 202605–202610. |

The inspected template hash starts with `752c1ad06bd7`. The period column identifies each storage namespace; it does not attest to the month of its underlying bills. The July snapshot was readable with the matching hash, and both captured totals matched the stored calculation.

**Incident attribution for both cells.** Selected month, actual API month parameter, returned billing month, live account status, individual billing availability, retrieved KWH and prior KWH actually displayed remain unverified. The exact warning supplied in the request corresponds to the `elseif ($incomplete)` branch at [`lib/coop-summary.php:92`](../lib/coop-summary.php#L92), which means a non-skipped enrollment in each named cell returned null KWH while the report-wide billing-failure flag was false. Possibilities include an unmatched/ambiguous account, duplicate canonical enrollment, a missing record or invalid/incomplete billing data. A plain inactive-account status is skipped. The warning does not identify the account or reason, and a general transport/source failure normally takes a different warning branch. The order of cell names does not identify failing accounts.

## 4. ReportMonth data flow

1. The Year and Month selectors carry `YYYYMM` option values. [`loadPeriod()`](../assets/base-report.js#L803) sends the current request context plus `targetMonth` and validates the returned month before replacing the displayed state. When choosing a year it keeps the month number if available, otherwise uses the last available month in that year.
2. [`base-report.php:12–34`](../base-report.php#L12) validates the CSRF token, resolves the requested month against the catalog, writes `layout.reportMonth` and creates the template-and-month scope. An initial open without a requested month uses the available session month or newest available reporting month ([`qs_select_month()`](../lib/query-settings.php#L52)). `base_report_month()` has a legacy July default for callers without layout context. The normal selector path sets the explicit month; neither the current calendar month nor a previous-month offset drives the COOP request.
3. [`base_report_sql()`](../lib/coop-summary.php#L57) passes this exact value to `coop_registered_month()`. HTTPS sends `ReportMonth` and requires an exact echo ([`lib/coop-https-client.php:153–178`](../lib/coop-https-client.php#L153)). The endpoint validates the request format and binds it directly. Both billing paths use **`WHERE b.BillMonth = ?`** with the requested month as the first parameter ([HTTPS](../deploy/coop-https-api/public/coop.php#L148), [direct SQL](../lib/coop-registered-accounts.php#L151)). The SQL does not fetch the latest prior record.
4. The endpoint returns one status/KWH result per account and an echoed report month. It does not include a per-account billing period. The client checks the account-set envelope and decimal/status shape, but ignores any per-account `BillMonth` extension. Direct SQL returns aggregated account rows from the bound predicate, without returning a bill-month column. The rows are therefore dependent on source contract and predicate correctness for month provenance.
5. [`coop_summary_values()`](../lib/coop-summary.php#L31) sums exact decimals by mapped area cell. Null KWH marks a cell incomplete unless its account status is explicitly treated as inactive. The result passes through effective SQL/manual precedence, reporting formulas and Excel export. It neither carries nor revalidates a per-cell billing month at those stages.

## 5. Actual fallback mechanism

The exact warning comes from [`lib/coop-summary.php:87–102`](../lib/coop-summary.php#L87). It can be displayed with or without a reused value.

```php
$entry=$strict?[]:($beforeFetch['coopHistory']??$_SESSION['coopSummary'][$scope]??[]);
...
$canReuse=isset($previousNumbers[$ref])&&!array_diff($previousNumbers[$ref],$eligible);
```

| Source | Scope and checks | Effect |
|---|---|---|
| COOP history in the effective SQL sidecar/restore generation, then session fallback | `storage/base-report-<template-hash>-<YYYYMM>.json.sql-manual.json` or embedded `sqlManualRestore`; session uses `sha256-YYYYMM`. Maps use cell references resolving to AreaIDs. Cached canonical numbers must be a **subset** of current active or retrieval-unknown numbers on normal partial failure. For HTTPS, `source` hashes connection identity, enrolled codes and areas. Direct SQL uses a null source marker with no equivalent configuration fingerprint. | Same-period historical total can replace the entire incomplete area. An added account has no reverse membership check at the aggregate layer. HTTPS fingerprinting can reject the changed enrollment, but alternate cache paths still apply. |
| Pre-validation exception | `$values` starts as the history values before source or eligibility validation. The broad `catch(Throwable)` leaves those values in place if an exception happens early, such as registry access failure. | In-scope history can be returned without a successful configuration or account check. |
| Generic SQL `latest` | [`base_sql_manual_cache()`](../lib/base-report-sql-manual.php#L33) merges by cell and retains old entries on omissions. [`base_sql_manual_latest()` and `base_sql_manual_effective()`](../lib/base-report-sql-manual.php#L47) match a source label and apply `$latest + $total` after overrides. The live `sqlTargets` map omits unresolved COOP cells; an omitted target does not filter out an old `latest` entry. | A number can reappear after COOP history or account checks rejected it. When present in the working context it takes precedence even over a supplied total. A normal fresh fetch usually updates `latest` first. |
| Persisted state and template | A month-scoped snapshot replays its captured calculation and context. A legacy draft may contribute a saved input. July can expose numeric literals from `Jul26`. Non-July calculation strips unoverlaid numeric template inputs. | These values can be rendered when no COOP overlay covers the cell. July seeds are 27,890 and 204, separate from verified current source data. |
| Manual values | SQL overrides carry cell, period, source value and audit metadata ([`lib/base-report-sql-manual.php:104–115`](../lib/base-report-sql-manual.php#L104)). Ordinary input values may also exist in drafts. | Explicit manual overrides win in calculation and can survive a failed refresh. Legacy values without source metadata cannot be classified from the number alone. |
| Current browser state | [`refreshCoop()`](../assets/base-report.js#L654) keeps the display on request failure and shows a separate “Last displayed values were kept” warning. A failed period load resets selectors to the actual current month. | Retains the same open report. Browser `localStorage` in this script holds display preferences, and no COOP number persistence via browser storage was found. |

## 6. Cross-month contamination assessment

**Normal period-scoped reuse was isolated in the tested paths.** A synthetic November lookup with only October history had no COOP overlay, while same-month history returned its fixture value. September would be in a separate namespace for the same reason. The real disk paths for multiple months and the browser-side request queue corroborate that result. There is no scan across period files or automatic reuse of the last open report after a successful month switch.

**Wrong-month payload acceptance was reproduced.** A mock threw a retrieval failure for a wrong envelope period, as intended. With a correct November envelope and an October `BillMonth` on the account result, the real client instead accepted KWH `1.25`. The accepted number can subsequently be attributed to the November scope. This is a conditional cross-month route if the upstream payload is wrong; neither deployed-source divergence nor actual previous-month display was established. A misattributed value already saved under the right namespace also cannot be identified by that namespace alone.

For the November examples, a matching current value is used, and matching same-month cache can be reused with the general warning. Separately scoped October or September values are excluded. A no-cache missing case can be blank, but there is no per-cell unavailable status, and blank can silently contribute zero to formulas. Confirmed billing zero remains numeric zero.

## 7. Monthly draft isolation assessment

[`base_report_draft_path()` and `base_report_read_draft()`](../lib/base-report.php#L12) use `storage/base-report-<template-hash>-<YYYYMM>.json` and reject an explicit mismatched `reportMonth`. The old unsuffixed draft is a July-only fallback; the embedded month field is optional on older files. The base draft can hold raw values/formulas, signed SQL source and replacement metadata, plus an effective restore sidecar snapshot. A normal COOP refresh stores history in the companion SQL-manual file or session. The authoritative current **Save** action writes [`storage/monthly-snapshot-<YYYYMM>.json`](../lib/monthly-snapshot.php#L38), including month, template hash, checksum, live totals, overrides, effective totals and calculated cells ([`base-report.php:174–184`](../base-report.php#L174)).

An unsnapshotted month reads its base draft and attempts fresh sync. A saved snapshot checks its envelope and reopens frozen values with zero retrieval calls; refresh is bypassed while saved. A failed live sync can retain stale values inside the current namespace, including a draft input already there. Normal switching replaces working state and period token. `monthly_snapshot_get_working()` and the preview token bind context to the selected scope ([`lib/monthly-snapshot.php:115–131`](../lib/monthly-snapshot.php#L115), [`lib/query-settings.php:257`](../lib/query-settings.php#L257)).

Successful restore on a saved report changes working state until Save. On an unsnapshotted report the legacy restore path atomically writes a revised base draft and its `sqlManualRestore` generation. Strict COOP failure does neither. Neither type of saved report independently validates that its stored COOP numbers originated in its billing month.

## 8. Restore Report Formulas failure analysis

1. [`base-report.php:155–160`](../base-report.php#L155) passes the current values, formulas, SQL replacements, verified source markers and overlays. [`base_report_restore():4–15`](../lib/base-report-restore.php#L4) reads the prior manual state and runs `base_report_sql($layout,false,true)` **before acquiring the draft lock or staging formula changes**. The SQL settings preview runs first. Strict mode ignores COOP history and rolls back registry resolution changes. A COOP warning becomes `QuerySettingsError`; an absent connection in the explicit skip path can leave existing COOP overlays in place.
2. After the dependency checks, restore clears manual formula edits and SQL replacements in the candidate, allowing the original template formulas to apply. It reissues configured SQL formula replacements, writes configured input values in the candidate, applies fresh COOP values and stages removal of affected manual SQL overrides. See [`lib/base-report-restore.php:21–73`](../lib/base-report-restore.php#L21).
3. The candidate is recalculated and rejected if it introduces a calculation error. The response is serialized before publication. A valid result is written to the draft atomically or applied to the saved month’s working state, then session context and Undo Restore grants are updated. Undo Restore recovers prior unaffected formula edits and retains restored SQL values, including removed overrides remaining removed. See [`lib/base-report-restore.php:74–132`](../lib/base-report-restore.php#L74).
4. [`rebuildReport()`](../assets/base-report.js#L722) applies a successful response and changes working/dirty flags. A failed request keeps current state and flags, shows “Report restore failed” and appends the server error to “Restoration failed. Your previous report has been preserved.” One unavailable account can block the entire restore, including unrelated formulas and publication of valid fresh COOP results for unaffected areas.

The strict-failure fixture confirmed the early exception with the session and draft-lock existence unchanged. There is no partial restoration on that path. The dirty/working indicator remains appropriate for the preexisting state. A separate boundary remains after successful server publication: loss of the response or a browser application error can show the generic “preserved” message even if a write already succeeded. That transport/UI case was not reproduced. Independently restoring unrelated formulas is recommended, with an explicit result for unresolved COOP cells and overrides.

## 9. Data provenance assessment

| Field | What survives today |
|---|---|
| ReportMonth and workbook | Scope, draft/snapshot metadata and HTTPS envelope. `coopHistory` and `latest` records do not independently identify the billing month. |
| Area and enrolled accounts | Workbook cell plus mapping and an optional list of canonical numbers in `coopHistory`. J26 stores a combined set. A per-area contributor-to-amount record is absent. |
| KWH | Aggregate in `values` / `latest` and captured report context. Account-level amounts exist transiently in billing/grouping results. |
| Source and completeness | Generic `coop-registered-accounts` source, HTTPS connection/enrollment hash when available, transient status strings and aggregate warning. An account can be inactive, missing, ambiguous or unavailable without an incident record that ties the reason to the cell and period. |
| Time, status and fallback | Snapshot save and manual audit timestamps exist. There is no stored retrieval timestamp, per-cell fallback marker, last successful source period or complete account-status breakdown. A saved-at timestamp does not prove when KWH was retrieved. |

## 10. Test results

Actual PHP functions were exercised with synthetic in-memory inputs. Integration probes evaluated the local implementation with stubbed I/O, and the JavaScript probe executed the actual `refreshCoop()` and `loadPeriod()` bodies with controlled promises. The existing `tests/coop-https-client.php` passed. Where a row is limited to a layer or mode, the evidence is identified explicitly.

| ID | Expected | Actual and evidence | Result | Reporting impact |
|---|---|---|---|---|
| T01 | Fetch and use selected-month KWH. | Mock transport asserted `ReportMonth=202611`; matching response accepted. Real aggregation added 10.25 and 3.10 to 13.35. Checked-in billing predicates bind the same month. | Pass (fixture) | Successful valid data reaches the overlay. |
| T02 | Reuse verified same-month history with warning. | Stubbed November history with matching account returned 123.00 and the incomplete warning; separate summary input returned 12.50 with a matching canonical account. | Pass (fixture) | The label alone does not show which cells reused history. |
| T03 | Reject the preceding month and flag unavailability. | October-only history supplied 890.00 in a different scope. November overlay remained empty; only the generic warning named the cell. A blank B26 still yielded Q26=0. | Fail (unavailability handling; cross-month rejection passed) | Display can be blank while formulas treat it as zero. |
| T04 | Replace prior-month state on switching. | The JavaScript fixture switched a populated month to a clean target; B26 was absent in the target total map. | Pass (mocked UI functions) | Prior display did not leak across completed switch. |
| T05 | Do not apply a pending old response to the new month. | Pending September calculation resolved before the October load could request its data; renders were associated with their own months. | Pass (mocked UI functions) | No stale application in this queued path. |
| T06 | Distinguish missing bill from zero through dependent calculations. | `coop_registered_amount(null)` returned null and “No billing record”. A November blank B26 gave B21=100 and Q26=0, identical to a confirmed zero for those formulas. | Fail | Consumer-sales breakdown and consolidated COOP total can appear complete. |
| T07 | Display a confirmed billing zero. | One valid zero bill returned `0.00`; summary retained `0.00`, calculation returned numeric zero. | Pass (fixture) | Real zero survives the overlay. |
| T08 | Distinguish no active enrollment from confirmed zero. | An inactive-only cell returned `0.00`, no incomplete flag and an empty contributor set. | Fail | An inactive or empty population can look like verified zero usage. |
| T09 | Do not publish a partial area subtotal as complete. | One valid 10.25 and one missing account returned null and an incomplete cell in the aggregation fixture. Downstream blank/cache handling still applies. | Pass (aggregation) | No direct partial subtotal in this branch. |
| T10 | Warn on outage and use only verified compatible same-month data. | Mock transport threw and set retrieval failure. With matching fixture history the orchestration retained 123.00 and warned. Separate cache priority test proved an old `latest` value can bypass eligibility. | Fail (fallback eligibility) | An outage can preserve an amount whose enrollment validity is unknown. |
| T11 | Preserve existing state and identify blocked restoration. | A strict restore fixture had one null KWH and a separate valid area with 25 KWH. It threw “COOP Consumption: COOP sync incomplete for B26…” before locking or publishing. Session and lock presence were unchanged. | Pass (preservation); Fail (unrelated restore blocked) | No formulas or unaffected COOP totals were refreshed. |
| T12 | Reopen the correct saved month during API failure. | Saved July loaded as 27,890 and 371 with its stored context. A mock saved open performed zero billing fetches; unsnapshotted live behavior is covered by T02/T03/T10. | Pass (snapshot isolation) | An immutable snapshot can replay the warning and provenance state saved with it. |
| T13 | Keep refresh associated with its originating month during month switching. | Event-driven refresh queued before target load, as in T05. Base Report has no periodic COOP refresh; the annual template poll in `assets/app.js:348–354` does not call it. | Pass (event-driven fixture) | No cross-month render in the tested queue. |
| T14 | Reject fallback after incompatible enrollment changes. | Adding a missing second account allowed the first account’s old 12.50 under the subset check. A replacement identity yielded null in the summary; generic `latest` subsequently can supply 99.00 without history. | Fail | A total for an old population can look usable for a changed area. |
| T15 | Reject a different billing month. | Wrong envelope month was rejected. Correct November envelope with item `BillMonth=202610` was accepted by the real HTTPS client. | Fail | Wrong-period source values can be attributed to the selected month. |
| T16 | Rapid changes leave a coherent final month and value set. | During October load, the November attempt was ignored while controls were busy. Retrying November after completion succeeded. Render order was September, October, November, with an empty November COOP overlay. | Pass (serialization in fixture) | A second attempt during loading is not queued; it did not corrupt state. |

Calculation evidence from the actual reference layout with a fixture B18 of 100 and B15 of 200. A blank B26 and a confirmed zero both gave B21=100 and Q26=0. B26=42.50 gave B21=57.50 and Q26=42.50. An explicit null overlay instead propagated `#N/A` in B26, B21 and Q26. B30, B43 and B44 stayed 100, 100 and 0.5 in all four runs. The checked-in template formulas for these loss rows use Total KWH Sold and purchase/loss inputs rather than B26/J26. An approved custom formula or downstream calculation using the affected values can inherit the error. No actual incorrect system-loss percentage was demonstrated.

## 11. Identified risks and severity

| Severity | Finding |
|---|---|
| Critical | Wrong-period KWH can enter the selected report if upstream supplies a mismatched record inside a correctly labeled envelope. Confirmed in a fixture; no actual incident contamination proved. |
| Critical | Missing or unavailable KWH can silently contribute zero to COOP-dependent report formulas when a cell is omitted from the overlay. An inactive-only group emits numeric zero without a billing record. Generic cache or a July template literal can instead supply unverified nonzero KWH to the same formulas and export. |
| High | History lacks independently verifiable bill period and retrieval provenance. Generic `latest` and the broad exception bypass account/configuration checks. The subset check allows an old total where the enrollment population has expanded, particularly without an HTTPS source fingerprint. |
| High | One unresolved account can block unrelated Excel/SQL formula restoration and discard fresh results for unaffected areas from that restore attempt. |
| Medium | Warnings are nonspecific, do not show per-cell fallback use, and lack account-level reason and retrieval age. The generic restore preservation message overstates what the client can know after a response is lost. |

No cross-month asynchronous application or report corruption was observed in the tested paths.

## 12. Root cause analysis

The named warning signals null account KWH for each affected mapped cell. The root cause behind each null cannot be determined from the aggregate message. For the restore failure triggered by that warning, strict restore converts it into an exception before restoring anything.

The underlying integrity defect is that the report receives an amount or omission without a typed COOP result. Billing knows the difference between zero, missing and invalid, but the overlay discards much of that information. The generic cache can then replace absent values without COOP eligibility, while the calculation engine treats unfilled references as zero ([`lib/formula-engine.php:133–134,156–159`](../lib/formula-engine.php#L133)). Month isolation protects storage lookup but does not prove the source’s billing period or the completeness of the current population.

## 13. Recommended corrective implementation

1. Carry a COOP result with selected and verified billing period, template identity, cell/AreaID mapping, complete contributor set, connection/enrollment fingerprint, status, source and retrieval time. Preserve account-level availability reason, with masked identifiers in the UI. Require an exact population match for fallback; validate all paths including registry/connection exceptions. Use an equivalent fingerprint for direct SQL. Have the HTTPS contract identify per-account billing period or provide equivalent verifiable response provenance and reject conflicts.
2. Use one COOP-specific fallback path for display, calculations, snapshots and export. Bypass generic SQL `latest` for COOP cells and explicitly handle older snapshot/draft values as historical or unverified. Keep manual inputs visibly identified and preserve their audit history. Prevent the July template seed from posing as verified live data.
3. Keep confirmed zero numeric and represent unavailable COOP distinctly, with blank display plus an actionable per-cell status and explicit behavior for dependent totals and formulas. Do not treat an inactive-only or empty cohort as confirmed zero without a documented policy. Preserve same-month snapshot isolation and record the captured completeness state at save.
4. Restore unrelated Excel and SQL formulas independently of COOP availability. Apply verified fresh areas and preserve unresolved manual overrides as applicable. Surface partial restoration accurately, reconcile unclear commit/response failures, and keep save/dirty indicators aligned with the state actually published.
5. Use the proposed messages where their conditions can be verified. Say “Previously verified values for the selected reporting month are retained” only for compatible fallback. Say “COOP Consumption unavailable for the selected reporting month. Affected cells have been flagged” when no fallback is eligible. Report “COOP Consumption values from another reporting month were rejected” for an explicit period mismatch. Use the incomplete-area message when one or more accounts are unverified. Include affected areas and distinguish mixed outcomes in the same sync.

## 14. Files and functions requiring future modification

| File | Candidate functions or entry points |
|---|---|
| [`lib/coop-summary.php`](../lib/coop-summary.php#L31) | `coop_summary_values()`, `base_report_sql()`, and the persisted history schema. |
| [`lib/coop-registered-accounts.php`](../lib/coop-registered-accounts.php#L151), [`lib/coop-https-client.php`](../lib/coop-https-client.php#L119), [HTTPS endpoint](../deploy/coop-https-api/public/coop.php#L148) | `coop_registered_billing()`, `coop_registered_amount()`, `coop_registered_month()`, `coop_https_item()`, `coop_https_month()`, `coopApiBilling()`, `coopApiAmount()` and monthly response. |
| [`lib/base-report-sql-manual.php`](../lib/base-report-sql-manual.php#L33), [`lib/base-report.php`](../lib/base-report.php#L66), [`lib/base-report-export.php`](../lib/base-report-export.php#L5) | SQL cache/effective precedence, `base_report_calculate()`, and `base_report_export()`. |
| [`lib/monthly-snapshot.php`](../lib/monthly-snapshot.php#L18), [`base-report.php`](../base-report.php#L155) | Snapshot validation/context, month load and Save/restore responses. |
| [`lib/base-report-restore.php`](../lib/base-report-restore.php#L4), [`assets/base-report.js`](../assets/base-report.js#L648) | `base_report_restore()`, `displayCoopSync()`, `refreshCoop()`, `rebuildReport()`, and period-aware status rendering. |
| [`tests/coop-https-client.php`](../tests/coop-https-client.php), [`tests/coop-phase1-browser.cjs`](../tests/coop-phase1-browser.cjs) | Regression coverage for strict month checks, mixed area outcomes, configuration changes, saved and unsaved refresh, restore and export. |

## 15. Verification limitations

- The warning was supplied without the selected month, request/response trace or detailed account-view evidence. The inspected cache, workbook and read-only registry queries do not establish the incident’s exact month, account status, KWH or trigger for each null. Apache log tails did not contain the exact messages searched.
- The active Apache COOP connection settings and production HTTP payload were not verified. The CLI could not read the existing private connection from the locations tested. The inspection did not initialize private settings storage or invoke the live report/registry refresh routes, which can persist registry resolutions and write sidecars. HTTPS and direct SQL source findings refer to the checked-in versions, with transport mocked.
- The browser race tests executed the application functions in a controlled JavaScript harness. The existing end-to-end COOP browser fixture was not run because it creates users, grants privileges and changes a test schema through the local database server. No production browser save, export, or rollback was attempted.
- Workbook parsing, runtime formula evaluation, month-file reads and aggregate registry queries were read-only. No application code, database data, settings, templates or existing draft files were changed.

## 16. Final conclusion

| Mandatory question | Conclusion and evidence |
|---|---|
| 1. Is GENSTAT using a previous reporting month’s COOP Consumption in the reported incident? | **Not Verified — insufficient evidence.** The incident month and account response are absent. The ordinary cross-period cache test rejected October for November. |
| 2. Can GENSTAT accidentally use another month’s values? | **Confirmed Yes.** A matching envelope with an explicitly mismatched account billing month was accepted by `coop_https_month()` in T15. This requires a wrong source response and was not observed live. |
| 3. Are fallback values strictly isolated by ReportMonth? | **Confirmed No.** History lookups are physically period-scoped, but fallback records have no independent source billing month and multiple effective-value paths cannot verify origin. Ordinary cross-file reuse was not found. |
| 4. Where do the “last valid values” originate? | **Confirmed Yes — storage path identified.** The warning branch starts with period-sidecar/restore-generation history or a session entry. The rendered value can separately come from generic `latest`, a manual or draft value, a stored snapshot or a July seed. See section 5. |
| 5. Why did J26 and B26 fail synchronization? | **Not Verified — insufficient evidence for the individual causes.** The exact warning confirms null KWH for at least one non-skipped account in each cell and no overall billing-failed flag. It does not identify the account, billing month or reason. |
| 6. Why did Restore Report Formulas fail? | **Confirmed Yes — incomplete COOP can trigger the failure.** Strict `base_report_sql()` throws before locks or mutation, and T11 reproduced both the blocking condition and state preservation. The precise production response behind the two generic UI messages was not available. |
| 7. Can COOP failure affect unrelated formulas? | **Confirmed Yes.** The strict dependency prevents otherwise eligible unrelated formulas from being restored. Existing formula edits remain in place in the reproduced failure. |
| 8. Can missing billing data produce incorrect system-loss calculations? | **Confirmed Yes — for calculations that depend on COOP.** T06 reproduced missing-as-zero in B21 and Q26. **Confirmed No** for a direct effect on the tested stock loss formulas B30/B43/B44 with other inputs held fixed. Actual incorrect loss rates and additional custom loss dependencies are unverified. |
| 9. Are existing monthly drafts protected against cross-month contamination? | **Confirmed No — not end to end.** The loader isolates month files and verifies labeled snapshots, but cannot detect a wrong-period COOP number captured under the correct report month. Existing August draft and July snapshot evidence do not establish source-level provenance. |
| 10. Is corrective implementation necessary, and what is required? | **Confirmed Yes.** Require source period and exact enrollment provenance, centralize COOP fallback, propagate availability through calculation and export, and make unrelated restore work independently. See sections 13–14. |
