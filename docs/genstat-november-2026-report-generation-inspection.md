# GENSTAT November 2026 report generation inspection

7 December 2026, Asia/Manila · Localhost XAMPP · Target ReportMonth `202611`

## 1. Executive summary

**The first confirmed failure is the reporting reader’s grant check.** GENSTAT connects to local `genstat_db` on `127.0.0.1:3306`. The reader has SELECT grants on five `_1` names in place of the five canonical tables required by GENSTAT. The canonical tables exist. The `_1` tables do not. `qs_db('reader')` throws **“Reporting account grants exceed the approved table allowlist.”** before issuing the month catalog query. A direct SELECT using the same configured credentials independently failed with MariaDB error **1142** for canonical `overallsalessummary`.

The exact catalog query, run through a separate existing local diagnostic connection in a read-only transaction, returned November. The canonical sales table independently reproduced **141 rows and 6,193,033.72 KWH**. Both saved report queries also returned 15 mapped areas for October and November through that diagnostic connection. The October-ending cache is a consequence of unavailable live discovery. The access failure is broader than November and blocks live SQL for October too.

The smallest correction is to restore the reader’s existing least-privilege contract on the canonical tables and remove the obsolete grants after approval. No source patch or change to a saved report is needed for that blocker. The absent cancellation trigger and indexes are separate schema drift.

## 2. Confirmed user-reported information

The operator reported importing `billadjustment.sql`, `billhistorycancelled.sql`, `billhistorycancelled_2.sql`, `latebills.sql` and `overallsalessummary.sql`, and that the live application can generate November. The operator supplied the matching source and local aggregate. The local result was independently reproduced. Live row parity, deployment revision and grants were unavailable. The smaller November count was not used as a validity threshold.

## 3. Actual failure scenario

**Scenario A is confirmed at server initialization.** A fresh open or an ordinary reload with no explicit month fell back to saved months only, yielding `["202607"]` in the real code path. An open tab can also show its older embedded October-ending list. **Scenario B is confirmed at the server selection path** if a November load is explicitly attempted: the request fails with “Reporting months are unavailable. Check the reporting database connection and try again.” before workbook initialization. These results were reproduced without calling the report endpoint. The exact initial screen the operator saw was not available. Scenario D can also manifest when a request reaches non-strict SQL preview during an existing working session. Formula engine failure, missing draft and renderer failure were not the first failing stage.

## 4. Local application version and Git state

Branch `main`, HEAD `82e967233494d353ece10a9a115d873b2bb38277`. Git reported alignment with the locally recorded `origin/main` at inspection. Origin is the repository `https://github.com/rjepoy002/genstat.git` for fetch and push, with no embedded credentials. No remote fetch was performed. The prior COOP inspection Markdown was already untracked.

| Commit | Subject |
|---|---|
| `82e9672` | Implement monthly report snapshots and improve saved status indicators |
| `b316b27` | Set default light mode and reorder toolbar theme and settings buttons |
| `011b169` | Improve GENSTAT toolbar and restore SQL values with report formulas |
| `f8b9df6` | Implement SQL cell manual overrides with MAN label and restore functionality |
| `864b5e2` | Refine GENSTAT Summary layout by hiding empty rows and removing last month column |

Relevant COOP history includes `921b96d`, which integrated remote HTTPS. No deployment artifact identifies the deployed live revision.

## 5. Database connection verification

[`index.php:4`](../index.php#L4) defaults to Base Report. [`qs_config()` and `qs_db()`](../lib/query-settings.php#L14) load `config/query-settings.local.php` relative to the application and explicitly pass configured host, user, database and port to `mysqli::real_connect()`. The reader and settings writer are distinct. The separate [monthly-source configuration](../config/monthly-source.php) is for annual workbook availability diagnostics and is not the Base Report reader. Its existing connection was used only for read-only diagnostics.

| Probe | Result |
|---|---|
| Configured reporting endpoint | `127.0.0.1:3306`, `genstat_db` |
| Configured reader credentials, direct mysqli plus read-only transaction | Database `genstat_db`, host `MAIN-CPD-LT23`, port `3306`, authenticated account `genstat_report_reader@127.0.0.1`, version `10.4.32-MariaDB` |
| Actual application `qs_db('reader')` | Connection established, then exact allowlist validation rejected the grants |
| Actual application `qs_db('writer')` | Same schema, host, port and version, authenticated settings-writer account. Read saved settings successfully. |
| phpMyAdmin | Local configuration points to `127.0.0.1` over TCP with no port override. The supplied schema and result match the independently verified local instance. The interactive phpMyAdmin session itself was not probed. |
| Apache and CLI | Apache configuration loads XAMPP’s PHP 8 module and sets `PHPINIDir` / `PHPRC` to the XAMPP PHP directory. CLI reports `C:\xampp\php\php.ini`. The application loader is file-based with no SAPI branch or reporting environment override in `qs_config()`. No runtime Apache diagnostic route was invoked. |

The configured reader has global USAGE, SELECT on `area_master`, `area_mapping` and `kwh_diff_allocation`, plus the following table grants.

| Actual SELECT grant | Required canonical SELECT grant |
|---|---|
| `overallsalessummary_1` | `overallsalessummary` |
| `billadjustment_1` | `billadjustment` |
| `billhistorycancelled_1` | `billhistorycancelled` |
| `billhistorycancelled_2_1` | `billhistorycancelled_2` |
| `latebills_1` | `latebills` |

Grant output was sanitized to omit authentication clauses. The first unexpected grant triggers rejection at [`lib/query-settings.php:28`](../lib/query-settings.php#L28). The next guard would still reject missing approved grants if only the surplus entries were removed. The diagnostic account confirmed all five required tables exist and none of the five suffixed names exists in this schema.

## 6. Reporting month catalog analysis

[`qs_available_months()`](../lib/query-settings.php#L39) opens the validated reader, then issues:

```sql
SELECT DISTINCT BillMonth FROM overallsalessummary
WHERE BillMonth REGEXP '^[0-9]{6}$'
```

Both that SQL and the non-null `DISTINCT` comparison returned the same seven months using the diagnostic connection. After PHP validation and descending sort the result is `202611, 202610, 202609, 202608, 202607, 202606, 202605`. The actual reader path stops before issuing SQL. Direct exact and comparison queries with its credentials returned 1142. There are no joins, date ceilings, row-count thresholds, area coverage checks or November workbook/snapshot dependencies in the query. [`base_report_valid_month()`](../lib/base-report-view.php#L6) checks the YYYYMM shape and `qs_select_month()` checks membership. November passed both with a healthy catalog fixture.

## 7. Year and Month dropdown analysis

[`base-report.php:20–49,202–216,304`](../base-report.php#L20) supplies the sorted month strings to the server-rendered selectors, embedded `report-data.periods` and load response. [`monthsFor(), syncSelectors(), loadPeriod()`](../assets/base-report.js#L789) keep the same strings. In the JavaScript fixture, the Year 2026 options included `202611` when it was supplied in the catalog. Switching from October emitted `load-period` with the current context month `202610` and separate `targetMonth: "202611"`. The server selects `targetMonth` for this action. The browser requires a matching response month and replaces report state after validation. The simulated server rejection returned the selector to October, exposed Retry and displayed “Could not load November 2026. Reporting months are unavailable. Check the reporting database connection and try again.” A successful fixture response retained November and delivered the November cell value to the renderer callback. No actual browser navigation was performed against the writing report endpoint.

## 8. Cache and session analysis

The on-disk catalog ended in October at inspection and was last updated 27 November 2026 at 10:49:37 Manila time. [`monthly_snapshot_available()`](../lib/monthly-snapshot.php#L77) merges saved month names and disk cache, then normally refreshes from the reader and writes the catalog only when the live list differs. A known saved month is an early return. A working action on the current month is also an early return. On failed live discovery, an open with no explicit month can fall back to saved months only. An explicit unsaved November request propagates the discovery error. Using the actual function body with cache publication intercepted and the actual failing reader reproduced all branches, including the retained October current-action exception.

The browser keeps the catalog in the initialization/response payload. Year selection filters that list. Selecting an unsaved month causes a new catalog check. A fresh reload ordinarily discovers new data, subject to the saved-month bypass and reader availability. No import-driven invalidation, session-storage catalog, browser local-storage catalog or cached DB query was found. The annual template poll is separate ([`assets/app.js:348–354`](../assets/app.js#L348)). The session remembers the selected month, scoped working data and a month-bound preview token, rather than a separate catalog. CLI PHP configuration showed no active OPcache settings overriding the inspected code. Apache OPcache runtime was not queried.

## 9. Imported table integrity

`SHOW CREATE TABLE` was run on all five canonical tables. All are InnoDB with `utf8mb4_unicode_ci`. Reporting keys exist in the schema. The four conventional `BillMonth` / `BillMonthRef` reporting tables use `CHAR(6)` month columns and non-null `DOUBLE` KWH. `latebills` uses nullable `VARCHAR(6)` month columns and nullable `DOUBLE` KWH. Across every table there were zero null KWH, null reporting months or invalid YYYYMM strings in its configured reporting-period column.

| Table | Rows | Primary key and other indexes |
|---|---:|---|
| `overallsalessummary` | 3,398 | No primary key. Unique `ux_sales_area_rowguid (SACode,rowguid)`, nonunique `ix_sales_area_month (SACode,BillMonth)`. |
| `billadjustment` | 5,264 | Primary `(SACode,EntryID)`. Same two other indexes. |
| `billhistorycancelled` | 547 | No primary, unique or nonunique index in current DDL. Both named indexes were documented in the previous [local inventory](genstat-database-table-inventory.md#L393). |
| `billhistorycancelled_2` | 2,297 | No primary key. Both expected `ux_sales_area_rowguid` and `ix_sales_area_month` present. |
| `latebills` | 3,577 | No primary or unique key. `ix_latebills_area_period (SACode,LateBillMonth)` present. |

The previously documented `genstat_uuid_billhistorycancelled` BEFORE INSERT trigger was absent in `SHOW TRIGGERS` and `information_schema.TRIGGERS` using a diagnostic account with trigger visibility. The older inventory describes its `UUID()` assignment for empty `TransID`. Current data had no blank `TransID` or duplicate `(SACode,TransID)` groups in that table, though 269 `rowguid` values were null. The November sales grain `(SACode,Area,Book,RateCode,LocationPoint)` had no repeated groups. A November comparison by `(SACode,AcctNo,BillNo)` found 9 repeated adjustment groups and none in the other three bill-level facts. Repeat bill identities can represent distinct adjustments and do not prove duplication.

The present grants and differences from the documented schema are consistent with table replacement or renaming during an import. The actual SQL dumps and DDL audit trail were unavailable. The exact statement and time that created the drift are unverified. The missing trigger affects future inserts and the missing indexes can affect validation/performance. Neither caused the catalog grant check or prevented the diagnostic SELECTs.

## 10. November reporting table coverage

| Table | Configured period filter | October rows / raw KWH | November rows / raw KWH | November count using `BillMonth` |
|---|---|---:|---:|---:|
| `overallsalessummary` | `BillMonth` | 555 / 39,044,324.52 | 141 / 6,193,033.72 | 141 |
| `billadjustment` | `BillMonthRef` | 1,219 / 431,630.50 | 803 / 103,277.10 | 723 |
| `billhistorycancelled` | `BillMonthRef` | 59 / 162,119.00 | 28 / 34,560.40 | 0 |
| `billhistorycancelled_2` | `BillMonthRef` | 15 / 19,046.00 | 1 / 739.00 | 1 |
| `latebills` | `LateBillMonth` | 29 / 11,205.00 | 2 / 521.00 | 0 |

For November adjustments 80 eligible Post-Sales rows yielded raw `KWH-ASBKWH` of 5,185.40. The other 723 reference-month rows were Pre-Sales. Both November late-bill rows satisfied the non-cancelled-or-null filter. Raw sums are not report formulas. All five fact tables are currently inaccessible to the configured reader under the observed grant set. Sales must exist to discover an unsaved month, but the saved SQL handles absent matching adjustment, cancellation and late-bill rows with left joins and `COALESCE`. Live-source comparison beyond the operator’s sales aggregate was not verified.

## 11. Service area coverage

| SACode | October records | November records | November KWH |
|---|---:|---:|---:|
| 01 | 269 | 0 | 0.00 |
| 02 | 19 | 19 | 1,270,994.00 |
| 03 | 44 | 43 | 2,728,748.00 |
| 04 | 33 | 42 | 1,424,027.80 |
| 05 | 57 | 0 | 0.00 |
| 06 | 45 | 0 | 0.00 |
| 07 | 51 | 0 | 0.00 |
| 08 | 37 | 37 | 769,263.92 |

The diagnostic found no November `(SACode,Area)` pair absent in October, and the configured output area names matched October. The catalog does not enforce service-area completeness. The SQL emits the configured report areas even when some have zero source sales. Whether that coverage is final for an official report remains an operational data question.

## 12. Area mapping analysis

The stored SQL joins facts by `SACode` and `Area` to distinct non-null `GenstatAreaID` destinations. Zero of 141 November sales were unmatched using that relationship. All 39 `area_mapping` rows resolved `AreaID`, `GenstatAreaID` and `kwhdiffAreaID` to master rows. There were no duplicate `(SACode,Area)` groups, so that join did not multiply November sales. Twelve mappings differ between `GenstatAreaID` and `kwhdiffAreaID`. The current queries explicitly use GenStat area and separately apply allocation rules, rather than consuming `kwhdiffAreaID` as a destination. An unmatched source fact would be filtered by the inner join and can understate area totals. A duplicate or missing bound result identity is separately rejected by [`qs_match()`](../lib/query-settings.php#L140). Neither condition was observed for November.

## 13. SQL Query Settings analysis

The settings writer returned two enabled mappings. Both use the same read dependencies and parameterized CTE pattern. [`qs_execute()`](../lib/query-settings.php#L101) parses approved SELECT-only SQL, opens the validated reader, binds `:ReportMonth` as a string parameter in a read-only transaction and applies output and size checks. [`qs_period_preview()`](../lib/query-settings.php#L202) validates the template hash, month, output columns and row mappings. In non-strict mode, query errors become warnings and configured Total KWH Sold targets can remain unavailable or use same-period SQL-manual state. Strict restore rejects failed or empty query results. [`base_sql_manual_effective()`](../lib/base-report-sql-manual.php#L54) applies manual overrides over generic latest values and live totals, subject to source context.

| Query identifier | Report target | Actual GENSTAT, October and November | Read-only diagnostic, October and November |
|---|---|---|---|
| `sales_kwh` | Total KWH Sold, B18:P18 | Failed for both before SELECT. “Reporting account grants exceed the approved table allowlist.” | Both returned 15 rows and 15 valid mapped cells, zero mapping errors. Totals 38,921,613.10 and 6,164,178.00. |
| `adj_kwh` | Bill Adjustment, B25:P25 | Same grant error for both months | Both returned 15 rows and 15 valid mapped cells, zero mapping errors. Applied expression totals −122,709.90 and −28,854.00. |

Both queries resolved the same 15 areas in each month: Puerto Princesa City, Aborlan, Narra, Quezon, Brooke’s Pt., Roxas, Taytay, Balabac, Araceli, San Vicente, El Nido, Cagayancillo, Cuyo, Agutaya and Rizal. The diagnostic parsed and bound the actual saved SQL, then ran `qs_validate_result_month()`, `qs_normalize()` and `qs_match()` against the actual layout and metadata. It used a separately authorized read-only transaction and did not alter the application reader.

November components totaled **6,193,032.00** Sales KWH after per-source `FLOOR`, **521.00** late bills, **5,185.40** KWH difference after `TRUNCATE(...,2)`, and **34,560.40** first-source cancellations. The second source returned **739.00** separately. The current saved sales expression subtracts `Cancelled_KWH` from the first source, not the combined alias. The saved adjustment expression is KWH difference plus late bills minus first-source cancellation. These are the actual saved definitions. No change in cancellation policy, rounding, approved area assignment or formula is recommended for the grant failure.

## 14. KWH difference allocation analysis

No October- or November-specific allocation exists. Three `202607` rules remain effective for both: Roxas→Roxas, Araceli→Roxas and Cagayancillo→Roxas. All source and destination IDs exist in `area_master`. The stored CTE selects the latest rule at or before `:ReportMonth` per source, and uses the source AreaID where no rule exists. That affects KWH difference only. Sales uses its original GenStat area. No records need to be generated or copied for November and no default write occurred.

## 15. COOP Consumption analysis

The [COOP integrity inspection](genstat-coop-report-month-integrity-inspection.md) established period-scoped cache lookup, generic cache and provenance weaknesses, and strict restore coupling. In this incident [`base_report_sql()`](../lib/coop-summary.php#L57) sits after month selection and begins with the reporting SQL preview. The confirmed catalog rejection happens before COOP is called. For a reachable month, [`coop_registered_month()`](../lib/coop-registered-accounts.php#L193) receives the selected period, and [`coop_https_month()`](../lib/coop-https-client.php#L153) uses it as `ReportMonth`. An isolated failure fixture observed `202611`, returned a COOP warning and blank B26, kept unrelated B18 at 110 and produced a 760-cell calculation. The strict version threw on that same outage before restore publication. COOP failure by itself did not revert the month in the tested normal path. The live endpoint and credentials were not exercised.

## 16. Monthly draft analysis

For the current workbook hash there is no November base draft, SQL-manual sidecar or draft lock. October has a readable monthly SQL-manual sidecar and lock, with no matching base draft. [`base_report_read_draft()`](../lib/base-report.php#L12) returns revision zero and empty values/formulas, replacements and sources when no scoped draft exists. It checks an embedded period if supplied. The unsuffixed legacy draft is considered only for July. The November probe read empty input and the isolated report calculation worked without an existing draft. No November file permissions or JSON failure was possible on those absent paths. Existing October context is scoped and did not resolve for November.

## 17. Monthly snapshot analysis

`monthly-snapshot-202607.json` was the only saved snapshot found. October and November returned null from [`monthly_snapshot_read()`](../lib/monthly-snapshot.php#L18). A missing snapshot uses fresh SQL/report calculation. If a snapshot exists, the loader validates its checksum, month, version, arrays and template hash before replaying the saved context. A corrupt matching-period file would fail explicitly and would not silently replay another month. Working state verifies scope and revision ([`monthly_snapshot_get_working()`](../lib/monthly-snapshot.php#L115)). An October fixture ID resolved only for October. The preview HMAC covers the scope and payload ([`lib/query-settings.php:257`](../lib/query-settings.php#L257)). Missing snapshots did not cause this failure.

## 18. Excel reference template analysis

The actual [reference workbook](../excel-files/reference/GENSTAT_BASE.xlsx) loaded through [`base_report_layout()`](../lib/base-report.php#L26). SHA-256 `752c1ad06bd770ea749ef7925a49adbc725ee81b3a7dd6342f5b1585253c3dce`. It has one sheet, `Jul26`, 402 expanded sheet formulas and a report range of `A8:S47`. The layout validates area headings, classified inputs and 20 COOP AreaID bindings. Configured mappings for rows 18 and 25 matched its headings and authorized cells. No `Nov26` worksheet is required for Base Report. Month context comes from the selector and changes inputs, calculation treatment and displayed period. Non-July calculation clears numeric template seeds and suppresses literal-only July formulas without eliminating reusable formula definitions ([`lib/base-report.php:81–91`](../lib/base-report.php#L81)). This differs from the legacy annual spreadsheet sheet-generation workflow.

## 19. Complete report generation trace

| Stage and source | October / November result and error handling | Normal persistence |
|---|---|---|
| Reader, [`qs_db()`](../lib/query-settings.php#L21) | Same host and schema. Both months blocked by first unexpected grant, before SELECT. | Connection/session settings only |
| Catalog, [`qs_available_months()`](../lib/query-settings.php#L39) and [`monthly_snapshot_available()`](../lib/monthly-snapshot.php#L77) | Diagnostic SQL sees both; normal fresh select fails and initial default may fall back to July. Existing October working actions can use cached month metadata. | Catalog may be atomically updated after successful discovery |
| Selection and validation, [`base-report.php:12–49`](../base-report.php#L12) and [JS `loadPeriod()`](../assets/base-report.js#L803) | November would validate with healthy list. Explicit November request currently rejected before layout. Fixture shows October retained and Retry displayed on failure. | Session and working context on successful load |
| Workbook and state, [`base_report_layout()`](../lib/base-report.php#L26), [`monthly_snapshot_draft()`](../lib/monthly-snapshot.php#L54) | Same reusable July workbook. Neither month has base draft or snapshot. October has its own sidecar. | Reads |
| Reporting SQL, mapping and allocation, [`qs_period_preview()`](../lib/query-settings.php#L202) | Configured execution currently fails for both; diagnostic returns 15 mapped areas each and valid July rule carry-forward. | Read-only database execution |
| COOP and effective values, [`base_report_sql()`](../lib/coop-summary.php#L57), [manual state](../lib/base-report-sql-manual.php#L54) | Never reached for rejected November load. Fixture passes November and returns a warning on outage, retaining unrelated SQL data. | Registry resolution, sidecar and session can be written on normal live load |
| Calculation, [`base_report_calculate()`](../lib/base-report.php#L66) | Diagnostic data reached formula engine for both months. No thrown formula/serialization failure; ratio cells can show missing-input errors. | No calculation writes |
| Response and renderer, [`base-report.php:37–49,197–200`](../base-report.php#L37), [`assets/base-report.js:296–313,812–833`](../assets/base-report.js#L296) | Current month-load path gives a reporting connection error. Successful fixture uses checked response and renders November data via callback. | Browser working state, URL and PHP session on success. Snapshot only written by Save. |

## 20. Formula engine analysis

The actual [`FormulaEngine`](../lib/formula-engine.php) evaluated 760 cells in both months from imported SQL outputs with no COOP overlay, no purchase input and no manual overrides supplied. November `Q18` was 6,164,178.00 and `Q25` was −28,854.00. October `Q18` was 38,921,613.10 and `Q25` was −122,709.90. Each run returned 95 `#DIV/0!` cells, beginning at B31, caused by blank/zero ratio denominators in that fixture. Those were cell-level results, not request-level failures. No circular reference, invalid reference, non-finite result or serialization failure appeared. November calculation JSON serialized with `JSON_THROW_ON_ERROR`; the full production response, with live COOP and operational inputs, was not generated. [Excel export](../lib/base-report-export.php#L5) consumes the same calculation/effective totals.

## 21. Relevant server and application logs

The Apache access log showed historical Base Report POSTs, including 27 November 2026 through 10:59:53 +0800 with status 200. Those entries do not record POST bodies or establish a November request. Searches in Apache and MariaDB error logs found no matching incident-specific `202611`, catalog/grant error or COOP/snapshot signature. The configured standalone PHP error log file was absent. No relevant DDL audit was found in the MariaDB error log. The exact browser request time and response are unavailable. The controlled CLI probes reproduce the actual PHP error and MariaDB denial without relying on the web logs.

## 22. Verification test results

| Test | Expected | Actual, impact and scope | Status |
|---|---|---|---|
| T01 | November in local phpMyAdmin | Operator result corroborated locally: 141 / 6,193,033.72. Interactive session not opened. | Pass |
| T02 | November accessible to application reader | Same database, reader blocked; direct SELECT 1142. | Fail |
| T03 | Actual catalog query executes | Application guard stops it. Exact SQL succeeds through diagnostic connection. | Fail |
| T04 | November in active catalog | Diagnostic list includes it; actual default falls back to July saved list. | Fail |
| T05 | November in Year 2026 options | Fixture renders `202611` when supplied; current server cannot supply it for fresh discovery. Direct UI not inspected. | Fail |
| T06 | Pass selected month | Actual JS body with mocked transport sent `targetMonth=202611` from October. | Pass |
| T07 | November passes server selection | Syntax and membership pass with valid fixture list. Current request blocked before selection. | Pass (validation) |
| T08 | Fresh catalog supersedes stale state | Actual availability body rejected reader and did not refresh catalog. Saved and working bypass branches reproduced. | Fail |
| T09 | Check all five November tables | Actual read-only counts in section 10. No live comparison apart from sales aggregate. | Pass |
| T10 | Required source structures preserved | Columns present; missing first cancellation UUID trigger and indexes verified. | Fail |
| T11 | Valid reader privileges | Five stale and five missing table grants. | Fail |
| T12 | November maps to valid areas | No unmatched sales and no mapping errors in diagnostics. | Pass |
| T13 | Missing month rule handled | July carry-forward and source defaults supported, queries executed in alternate diagnostic role. | Pass |
| T14 | Saved November queries execute | Both fail as application reader, both succeed under alternate read-only diagnostic. | Fail |
| T15 | Compare October and November | Both have identical permission failure. Both produce 15 mapped results per query in alternate diagnostics. | Pass (comparison) |
| T16 | Generate with no draft | Empty November draft default and 760-cell isolated result. | Pass (fixture) |
| T17 | Generate with no snapshot | Null November snapshot and isolated live load calculated. | Pass (fixture) |
| T18 | Propagate November to COOP | Stubbed registry retrieval observed `202611`; HTTPS client uses that value. No live request. | Pass (fixture) |
| T19 | Preserve unrelated report output on COOP outage | Warning and blank B26 alongside B18=110 under isolated non-strict load; strict restore raised an exception. | Pass (fixture) |
| T20 | Calculate imported November values | SQL-derived totals calculated, with expected missing-denominator cells in partial input fixture. Full operational inputs unavailable. | Pass (partial inputs) |
| T21 | Serialize November result | Calculation JSON encoded. Complete production HTTP response not exercised. | Pass (calculation) |
| T22 | Render browser report | JS fixture delivered matching November cell to renderer callback. Actual browser DOM rendering and user session not inspected. | Not Verified |
| T23 | Switch October to November | JS fixture showed error/retry and retained October on backend failure, switched to November on healthy response. Current catalog fails. | Fail (current system) |
| T24 | Reject stale October working context | Real session helper accepted October ID in October and rejected it under November scope. | Pass |
| T25 | Preserve saved reports | Read-only operations only; before/after SHA-256 comparison of saved report artifacts and catalog. | Pass |

## 23. Confirmed root cause

**Category A — database connection authorization** and **Category B — catalog discovery consequence**. The precise fault is an incompatible table grant set on the correct database instance. The first failing call is `qs_db('reader')` within `qs_available_months()`. The allowlist failure is fully sufficient to explain the unavailable November in the normal path.

**Category F** is a confirmed downstream consequence because both enabled queries fail for the same reason under the configured reader. **Category D** is confirmed separate schema drift. **Category C** explains stale UI/catalog symptoms but clearing state cannot fix database authorization. No evidence establishes G, H, I, J, K or L as the root cause.

## 24. Identified risks and severity

- **High:** Ordinary live report discovery is blocked, including November, and both configured queries fail under the application reader. A saved July report can still open, and this can mask the outage.
- **High:** Missing or unavailable live SQL data in a retained working context can leave incomplete or stale report values. The prior COOP fallback risks remain separately documented. No new live cross-month contamination or overwrite was observed.
- **Medium:** `billhistorycancelled` lost its documented UUID trigger and indexes. Later inserts with empty IDs and the performance or duplicate protections of future imports warrant separate review.
- **Medium:** “Reporting months are unavailable” obscures the actionable grant error. Cached selectors and saved-month fallback can make the incident look like an issue with November data alone.

## 25. Recommended corrective implementation

After approval, have the database administrator grant the configured reporting reader SELECT on the five canonical fact tables and revoke the five obsolete suffixed table grants. Keep the three valid reference table grants and the exact allowlist. Recheck the reader’s authenticated identity and sanitized grants, then run the application’s read-only catalog query and both stored queries for October and November. This needs neither schema replacement nor saved-report changes. A subsequent normal opening of an unsaved month can refresh the catalog naturally. Reconcile the cancellation trigger and indexes separately against approved local/live definitions and data. Do not reimport data or change SQL formulas to address the catalog blocker.

## 26. Files and functions requiring modification

**No application file needs modification for the confirmed incident.** The corrective surface is the local database grant configuration for the reporting account. [`tools/setup-query-settings.php:21`](../tools/setup-query-settings.php#L21) already shows the intended canonical grant model, and [`qs_db()`](../lib/query-settings.php#L21) enforces it. Do not rerun the setup script wholesale for this repair. If separately requested, diagnostics could be improved in `qs_available_months()` and `monthly_snapshot_available()` to expose a sanitized operational cause without weakening the check. A reviewed import procedure could also verify canonical table names, required indexes and triggers, and grants after import.

## 27. Verification limitations

The application-equivalent PHP probes ran through CLI, using the same file-based settings as Apache’s configured application. No production report endpoint, account resolver, live COOP API or browser save was invoked. The alternate SQL connection was used only in read-only transactions and did not stand in for a successful application reader login. Actual live-server version/configuration, live table DDL, SQL dump contents, import DDL sequence, Apache’s runtime PHP environment and the original November request trace were unavailable. The isolated JavaScript fixtures tested selection and response handling rather than full browser rendering.

## 28. Final conclusion

| Question | Verification status and finding |
|---|---|
| 1. Does November exist in GENSTAT’s database? | **Confirmed Yes.** The configured instance contains 141 records totaling 6,193,033.72 KWH. The configured reader cannot SELECT them. |
| 2. Does the actual catalog query return November? | **Confirmed Yes** when the exact SQL runs with authorized access. The actual app stops at the reader grant check before sending it. |
| 3. Is November excluded from the dropdown? | **Confirmed Yes** in the reproduced fresh server catalog and existing cached list. The selector includes it when supplied by a healthy catalog fixture. |
| 4. Is the stale catalog responsible? | **Confirmed No.** The reader failure blocks regeneration. Clearing the cache would leave it blocked. |
| 5. Same database as localhost phpMyAdmin? | **Confirmed Yes** at configured endpoint and schema level, corroborated by local connection identity and matching November aggregate. The original interactive session was not probed. |
| 6. Did imports affect structures, indexes or triggers? | **Confirmed Yes** for differences from the prior local baseline. The first cancellation table lost two indexes and its UUID trigger. The exact import statements or causal sequence were not verified. |
| 7. November records in all five tables? | **Confirmed Yes** using the configured period columns. |
| 8. November mappings valid? | **Confirmed Yes** for the tested sales joins and all 15 configured output areas. |
| 9. Do configured SQL queries execute for November? | **Confirmed No** as GENSTAT’s reader. Both execute and map with a separately authorized read-only connection. |
| 10. Is missing allocation preventing generation? | **Confirmed No.** July rules carry forward and unmatched sources retain their own area. |
| 11. Is COOP preventing November generation? | **Confirmed No** for the reproduced failure. Catalog discovery stops before COOP. |
| 12. Is an existing or missing draft responsible? | **Confirmed No.** No November draft exists and the empty default calculated in isolation. |
| 13. Is an existing or missing snapshot responsible? | **Confirmed No.** No November snapshot exists or is required. |
| 14. Can the engine calculate November with imported data? | **Confirmed Yes** for the diagnosed SQL-derived inputs. Blank ratio denominators gave cell-level errors and the result serialized. |
| 15. Was a successful server report lost in the browser? | **Confirmed No** for the reproduced November path. The backend stopped before layout. The actual user session was not inspected. |
| 16. Is there a verified live/local deployment difference? | **Not Verified — insufficient evidence.** No live revision/configuration artifact was available. |
| 17. First confirmed failure point? | **Confirmed Yes.** `qs_db('reader')` rejects the first non-allowlisted table grant during catalog retrieval. |
| 18. Exact root cause? | **Confirmed Yes.** The reporting reader has five obsolete `_1` grants and lacks the five corresponding canonical grants on the correct local database. |
| 19. Smallest safe correction? | **Confirmed Yes.** Restore exactly the five canonical SELECT grants and remove the obsolete entries. Recheck catalog and saved query execution. |
| 20. Can existing saved reports be preserved? | **Confirmed Yes.** A targeted grants repair needs no report, cache, template or formula edit as part of the correction. |

No source, database records, schemas, grants, settings, caches or saved reports were changed. The only persistent addition made by this inspection is this Markdown report. Corrective work is pending approval.
