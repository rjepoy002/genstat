# GENSTAT November 2026 COOP Consumption account-level inspection

7 December 2026, Asia/Manila · Localhost XAMPP · `genstat_db` · ReportMonth `202611`

## 1. Executive summary

The exact warning was recovered from a localhost working report preserved at **11:12:57 Manila time**. Localhost enrolled **22 accounts for B26** and **2 for J26**. The warning identifies at least one non-skipped account with null KWH in each cell. The account identities and upstream cause cannot be established from the report state because account-level results were discarded after aggregation.

Recalculation of the captured November working context produced **blank B26 and J26**. Neither cell had a COOP overlay, fallback value, generic latest value, manual override, saved snapshot or draft input. No October value was used for either cell in this captured report. **The two blanks cannot be certified as November consumption or as zero.** The same calculation produced a numeric Q26 total of **4,494.00** from the available cells despite incomplete area inputs.

A nearby local comparison database contained 23 matching active accounts, but its billing history ends at **202609**. It is unsuitable as the authoritative source for this incident. No October or November bills existed there for the 24 enrolled references. Access to the private Apache COOP settings was denied, and no authorized live account-level trace or database read was available.

## 2. Confirmed user-reported information

The operator reported the same warning for localhost and live after fixing the local reader grants. Running `qs_available_months()` through the configured reader now succeeded and returned `202611` through `202605` in descending order. The previously reported November sales aggregate was 141 rows and 6,193,033.72 KWH. Sales summary data and account-level COOP billing are different populations.

## 3. Previous inspection findings

The [COOP integrity inspection](genstat-coop-report-month-integrity-inspection.md) identified period scoping, missing item-period validation, fallback and blank-to-zero risks, and strict restore coupling. The [November report generation inspection](genstat-november-2026-report-generation-inspection.md) located the old grant failure before COOP. This inspection adds a captured November working context and a full localhost account inventory. It also narrows the generic latest finding to contexts with an absent SQL target map or a matching retained target. An explicitly present map that omits the cell excludes its cached value.

## 4. Current application version and Git state

Branch `main`, HEAD `82e967233494d353ece10a9a115d873b2bb38277`. The five most recent commits were `82e9672` (monthly report snapshots), `b316b27` (toolbar/theme), `011b169` (restore formulas/SQL values), `f8b9df6` (manual SQL overrides) and `864b5e2` (report layout). The recent COOP HTTPS integration is `921b96d`. Both preceding inspection reports were already untracked. Live revision and source parity were not verified.

## 5. Exact warning trigger

[`base_report_sql()` at lib/coop-summary.php:87–102](../lib/coop-summary.php#L87) uses the exact warning in the `elseif ($incomplete)` branch when the global billing failure flag is false. [`coop_summary_values()`](../lib/coop-summary.php#L31) maps registry AreaIDs to cell references, skips `No active account`, and marks a cell on the first non-skipped account with null KWH. The observed order means J26 was first marked before B26. It does not identify which registry entry failed.

A missing, invalid, duplicate or null-KWH bill can produce this condition. Account not found, ambiguous active resolution or a canonical collision can also produce null KWH. The API usually reports a transport, authentication, malformed/duplicated batch or envelope mismatch through the broader retrieval-failure branch. A mapping exception triggers the broad catch. An inactive-only population can produce zero with no incomplete warning. Failure to reuse cached values determines whether an incomplete total is available, not whether the cell is first marked incomplete. A rejected browser refresh can also retain the previous display with a separate “Last displayed values were kept” warning. [`lib/coop-registered-accounts.php:193–214`](../lib/coop-registered-accounts.php#L193), [`assets/base-report.js:654–668`](../assets/base-report.js#L654).

## 6. B26 and J26 area bindings

The actual `GENSTAT_BASE.xlsx` loaded as `Jul26` with SHA-256 `752c1ad06bd770ea749ef7925a49adbc725ee81b3a7dd6342f5b1585253c3dce`. B26 is workbook Main, registry AreaID **1**, Puerto Princesa City. J26 is workbook Araceli / Dumaran, registry AreaIDs **4** and **20**. [`coop_summary_targets()`](../lib/coop-summary.php#L7) uses fixed AreaID bindings, validated against the loaded worksheet headings, COOP row, writable input classification and absence of a formula. No mapping mismatch was found for these cells.

## 7. COOP account enrollment inventory

`SHOW COLUMNS` verified `coop_registered_accounts(ID, AcctCode, AcctNo, AccountName, GenstatAreaID, CreatedAt, UpdatedAt)`. The full registry has 30 rows, of which 24 contribute to these two cells. The inventory in section 26 contains all 24. Each record is present with a non-null stored canonical account number. Each listed `UpdatedAt` equaled its `CreatedAt`. These are record timestamps rather than a last successful resolution or synchronization timestamp. No active/inactive status or last success fields are stored in this registry.

No duplicate exact code, duplicate non-null canonical number, reuse across areas, or leading/trailing whitespace was found among the 24 against the full registry. The assigned area matches the code’s current local registry binding. Intended enrollment correctness in the authoritative system was not available. Codes and numbers were handled as strings. [Registry DDL](../migrations/005-coop-account-management.sql), [nullable resolution migration](../migrations/006-coop-unresolved-accounts.sql), [resolver](../lib/coop-registered-accounts.php#L53).

## 8. Local and live enrollment comparison

Localhost had 22 Main, one Araceli and one Dumaran enrollment, all with populated stored canonical numbers. Live account lists, counts, assignments, dates and canonical numbers were unavailable. The identical warning does not establish an identical account population.

## 9. COOP data source configuration

The captured November session and disk history each contained the same non-null source fingerprint. The checked-in [`base_report_sql()`](../lib/coop-summary.php#L65) emits such a fingerprint only for HTTPS, derived from connection identity and registered codes/AreaIDs. This supports HTTPS use for the captured localhost run. The fingerprint cannot identify the endpoint, backing schema or API version. The default approved endpoint is `paleco.net/genstat-api/coop.php`; its use in this run was not verified. The live-server connection type and endpoint are also unknown.

The CLI identity found the XAMPP private ProgramData directory but had no read access. No COOP credential environment values or readable explicit configuration were found in the inspected CLI/Apache locations. No ACL change, secret-store initialization or attempt to bypass the restriction was made. Default automatic initialization performs permission checks and can create files ([`lib/coop-phase1.php:26–112`](../lib/coop-phase1.php#L26)). Direct SQL is an alternate configured mode, with no automatic HTTPS-to-direct database failover.

## 10. HTTPS API implementation analysis

| Action | Checked-in request | Response and persistence |
|---|---|---|
| Health | Authenticated HTTPS GET, no query action | `success`, `database_connected`, version `1.1` and message. Executes `SELECT 1`. |
| Lookup/status | POST `{"action":"account_lookup","AcctCode":"<code>"}` | `success` and `data` containing code, canonical number/name and status. Reads `master`. No separate status action. |
| Monthly single/batch | POST `{"action":"monthly_consumption","ReportMonth":"202611","accounts":["<code>"]}`; 1–100 string codes, 32 KiB request cap | `success`, envelope `ReportMonth`, one item per requested code with `AcctCode`, `AcctNo`, `AccountName`, `status` and decimal-string or null `KWH`. No bill count, item month or billing row identifier. |
| Errors | HTTP response following validated action and authentication | 400 invalid request, 401 unauthorized, 403 HTTPS required, 405 method, 413 size, 503 retrieval failure with structured status, 500 generic exception. |

The checked-in implementation only reads business data. The settings/report wrappers can persist canonical resolution or cache state and were not invoked. The transport uses a configured authentication header, TLS hostname/peer verification, approved public DNS address pinning, no redirect or proxy, 3-second connection and 8-second request timeout, 512 KiB response cap. PDO has a 3-second timeout configuration. Normal access logging could occur on an authorized direct diagnostic; none was sent. [Endpoint](../deploy/coop-https-api/public/coop.php#L190), [transport](../lib/coop-https-client.php#L48).

## 11. Actual November API request and response diagnostics

No verified authorized HTTP trace was available for either environment. The active private credential was inaccessible and the deployed handler could not be independently confirmed as the checked-in read-only version. Individual lookup, single-account monthly requests and normal batches were not transmitted. HTTP status, response latency, returned period and account results are unavailable. The local access log recorded a Base Report POST **200 at 11:12:54** near the retained context; this is the application response, not upstream API status. It does not record request contents. Mock request and response results are listed in section 28.

## 12. Account master status analysis

The configured authoritative source was not verified. The checked-in lookup requires an exact binary `master.AcctCode`, one usable canonical `AcctNo` and `Status='A'`. For non-active records the API can emit `no_active_account` without identifying whether the status means closed, disconnected or transferred. It does not emit the raw status code. A separate, already available local read-only SQL connection showed a comparison schema containing `master` and `billhistory`. A parameterized binary-exact lookup there found 23 single `A` matches with matching canonical numbers and no duplicates; B26 registry ID 31 had no exact code match in that copy. Neither observation proves current source status. No personal names were read or recorded in these diagnostics. [`coopApiLookup()`](../deploy/coop-https-api/public/coop.php#L101).

## 13. November billing availability

The checked-in source query uses `billhistory.BillMonth = ?`, groups by exact canonical number, requires current active-master eligibility and exact DECIMAL sum metadata. The amount validator requires exactly one non-null nonnegative decimal KWH record. No posted, cancelled, adjustment or status predicate exists beyond active master and the amount/record tests. The comparison schema had `AcctNo VARCHAR(15)`, `BillMonth VARCHAR(6)` and `KWH DECIMAL(19,2)`, with no `Posted` or `Cancelled` columns in `billhistory`. All 24 local comparison references had zero matching November rows, but its **entire billing table ended at September**. Authoritative availability, exclusion, posting and upstream generation remain unknown. [`coopApiBilling()` / `coopApiAmount()`](../deploy/coop-https-api/public/coop.php#L148).

## 14. October and November billing comparison

Parameterized comparison SQL read both months for all 24 references. Both months returned no rows in the local comparison copy, which has about 3.84 million historical rows through `202609`. The October GENSTAT area cache had nonzero values, further showing why the local comparison copy is insufficient to attribute the current incident. Section 26 records the per-account results with this explicit scope. No October account KWH was used to estimate November.

## 15. Reporting month integrity

[`base-report.php:20–29`](../base-report.php#L20) validates and sets the selected month. [`base_report_sql()`](../lib/coop-summary.php#L79) passes it to [`coop_registered_month()`](../lib/coop-registered-accounts.php#L193). [`coop_https_month()`](../lib/coop-https-client.php#L153) sends `ReportMonth` as a string and rejects any envelope with a different exact value. The server only accepts valid YYYYMM strings, binds that same string to the billing predicate and echoes it. There is no previous-month conversion, lookup of latest bill, or previous-month fallback in the billing query. The legacy July default is for a layout without an explicit period. No per-account or per-bill month is returned. The client ignores a stray conflicting item `BillMonth`, and aggregation receives no period to recheck. The mock confirmed correct request propagation and rejection at envelope level only.

## 16. Missing versus zero consumption handling

The API returns `0.00` for a qualifying zero and null for no bill, invalid bill, failed lookup or retrieval failure. Partial batch shape is rejected. A sole explicitly inactive account is skipped and the cell stays at the initialized `0.00` with no valid contributor. A missing bill in an active population instead produces an incomplete cell and a null amount or whole-area fallback. In calculation, an omitted non-July input remains blank but arithmetic can coerce it to zero and SUM can ignore it. The local captured Q26 still returned a number. [Summary](../lib/coop-summary.php#L31), [formula arithmetic](../lib/formula-engine.php#L133).

## 17. Partial synchronization behavior

A correctly shaped batch can carry a mixture of statuses. An integrity error in one item or a missing/duplicate result invalidates that whole client batch. On area aggregation, ordinary successful accounts are summed; one failed non-skipped member causes that complete sum to be discarded and replaced with eligible historical **area** KWH or null. There is no account-by-account KWH fallback mixture. In the localhost artifact B26 and J26 both had history null and no preserved contributor list. Exact returned, active, valid, missing and invalid account counts therefore cannot be inferred. At least one account in each cell was non-skipped with null KWH.

## 18. COOP cache inventory

For the inspected workbook, `storage/base-report-<hash>-202611.json.sql-manual.json` was last modified **11:12:57**. Its keys were `latest`, `overrides`, `audit` and `coopHistory`. B26 and J26 had null history, empty/absent canonical contributor lists, and no latest or overrides. The session `coopSummary[<hash>-202611]` had the same nulls. One matching session/working scope was found among 89 readable session files using an in-memory session decoder and abort, without sharing session identifiers or writing files. The matching working context contained the exact warning, with neither cell in `total`, `preview`, `sqlTargets`, manual `latest` or overrides.

| Period | B26 history/latest | J26 history/latest | Storage |
|---|---:|---:|---|
| 202607 | 27,890.00 | 371.00 | Effective embedded restore generation and saved July snapshot |
| 202608 | 24,670.00 | 368.00 | Period sidecar; B26 also had a draft input |
| 202609 | 22,639.00 | 331.00 | Period sidecar |
| 202610 | 39,547.00 | 311.00 | Period sidecar, no October draft/snapshot |
| 202611 | None, history null | None, history null | Period sidecar and matching session, no draft/snapshot |

Historical cache stores area-level KWH, canonical contributor numbers and source fingerprint. No bill-period proof or retrieval timestamp is embedded per value. Date of file modification, session time and snapshot save time are not individual retrieval timestamps. The report-data object carries working totals; the preview token authenticates the scope and payload and does not identify a source bill. Browser local storage in this script holds preferences; no persisted COOP KWH was found there in source.

## 19. Fallback month provenance

On non-strict fetch the effective period sidecar history wins over session history. HTTPS verifies the connection/enrollment fingerprint before aggregating. A cell can reuse its old area value if its previous account numbers are a subset of active or retrieval-unknown numbers. A broad early exception can leave the initially assigned cached values in place before those checks. The generic SQL sidecar has a separate, period-scoped latest path, and manual overrides take precedence in effective calculation. [`lib/coop-summary.php:47–105`](../lib/coop-summary.php#L47), [`lib/base-report-sql-manual.php:33–59`](../lib/base-report-sql-manual.php#L33).

For the captured local November report, **no fallback was available or used for either cell**. There is no fallback source month to report. Other months’ stored aggregates are visible for comparison only. No live-server fallback data was available.

## 20. Cross-month contamination inspection

The synthetic October-only case scoped **12,345.00** to October and requested November with no bill. November returned no COOP overlay and raised the incomplete warning. A separate November fixture reused its own **246.00**. Session keys and disk files include month and workbook identity, and saved snapshots validate month/template. Failed period loads restore the still-current selector and report, while successful ones replace the working context. Strict restore ignores history. July template seeds do not populate November. Cached canonical account resolution by itself carries no KWH.

A mock envelope labeled November with an item explicitly tagged October was accepted by the real client. A value can therefore enter a November cache already mislabeled by upstream. In a generic latest test, a value of **99** was used when the target map was absent or retained the matching source, and excluded when an explicit map omitted the cell. That cache checks scoped storage and source label where applicable, but lacks a billing-period assertion. The subset fallback accepted an old area value after an added account had null KWH at the aggregation layer. The HTTPS enrollment fingerprint can reject such an enrollment change before that check. None of these mechanisms supplied an October value to either captured localhost cell.

## 21. Area aggregation analysis

`bcadd()` adds eligible decimal amounts without converting to a float at the COOP aggregation stage. The captured working context was passed read-only to the actual report calculation and both cells returned `value=null, display="", error=null`. The reconstructed Q26 returned `4494` despite unavailable B26/J26. These are outcomes from actual stored context, separate from synthetic test data. Their continued presence in the operator’s open browser and any unsaved client edits could not be verified. A verified November subtotal for these two areas cannot be calculated from the evidence.

## 22. Report cell source labels

[`sqlSource()` and `sqlIndicators()`](../assets/base-report.js#L242) use the target map and SQL state to emit the SQL indication, and use an override record for MAN. An eligible COOP fallback can look like an SQL-controlled value. Neither marker attests to month, freshness or completeness. The captured B26/J26 working context supports neither SQL nor MAN for those blank cells. No browser screenshot was available.

## 23. Monthly snapshot interaction

No localhost November base draft or snapshot existed. [`monthly_snapshot_load()`](../lib/monthly-snapshot.php#L97) replays a saved period’s calculation/context without fresh sync. Saved snapshots validate embedded month, workbook and checksum. Their ordinary refresh is skipped while saved. The captured warning was in an unsaved November working context and associated period history, not a saved snapshot replay. An isolated saved-state fixture replayed its stored 246.00 without retrieval. Live snapshot state remains unknown.

## 24. Restore Report Formulas interaction

[`base_report_restore()`](../lib/base-report-restore.php#L4) runs strict COOP/SQL before taking the draft lock or staging changes. The isolated fixture reproduced **“COOP Consumption: COOP sync incomplete for J26, B26. Check account and billing statuses.”** Strict mode excludes fallback, throws, and blocks unrelated formula and SQL restoration and publication of fresh results. Existing report values survive this early refusal. The client displays a failure message, not success. No operational restore was invoked.

## 25. Shared source failure analysis

| Comparison | Localhost | Live |
|---|---|---|
| Version | `82e9672` | Not verified |
| Connection | Captured HTTPS-derived fingerprint; endpoint/schema/version unknown | Not verified |
| Report period | `202611` in retained working scope and code path | Operator reported November; request not verified |
| Enrolled population | 24 local references for these cells | Not verified |
| Per-account statuses/billing, HTTP status and failing identities | Not verified against active authoritative source | Not verified |
| Warning | Exact string in preserved context | Operator reported same string |
| Display/fallback | Captured calculation produced blank cells, no fallback | Not verified |

A shared upstream dependency is possible. Same underlying cause, same configuration and identical accounts are unverified.

## 26. Complete account-level diagnostic table

The exact strings below are for this authorized local project only. All rows were enrolled with a populated stored resolution, had `UpdatedAt=CreatedAt`, and passed local whitespace/duplicate checks. **Requested month for the investigated context was `202611` for every row.** For each row, authoritative master status, returned billing month, upstream HTTP status/result, October/November bill counts and KWH, inclusion and account-specific failure are **NV** (not verified). The October/November columns show only the **separate historical local comparison copy** as `record count / KWH`; a dash is unavailable KWH. For every row, per-account fallback is not applicable because the system falls back by area. No area fallback was present for either cell in the captured context. Live inventory was unavailable.

| Environment | Cell / AreaID / area | Registry ID | AcctCode | Stored AcctNo | Enrolled at | Comparison master | Comparison Oct | Comparison Nov | Actual inclusion | Actual sync/reason |
|---|---|---:|---|---|---|---|---|---|---|---|
| Localhost | B26 / 1 / Puerto Princesa City | 10 | `02-0541-0040` | `PX2019020001017` | 2026-11-24 11:08:09 | A, exact match | 0 / — | 0 / — | NV | NV |
| Localhost | B26 / 1 / Puerto Princesa City | 11 | `02-0541-0080` | `PX2019020001019` | 2026-11-24 11:08:18 | A, exact match | 0 / — | 0 / — | NV | NV |
| Localhost | B26 / 1 / Puerto Princesa City | 12 | `02-0541-0140` | `PX2019020001020` | 2026-11-24 11:08:26 | A, exact match | 0 / — | 0 / — | NV | NV |
| Localhost | B26 / 1 / Puerto Princesa City | 13 | `02-0541-0160` | `PX2019020001021` | 2026-11-24 11:08:33 | A, exact match | 0 / — | 0 / — | NV | NV |
| Localhost | B26 / 1 / Puerto Princesa City | 14 | `02-0541-1111` | `PX2023020001016` | 2026-11-24 11:08:42 | A, exact match | 0 / — | 0 / — | NV | NV |
| Localhost | B26 / 1 / Puerto Princesa City | 15 | `02-0541-0180` | `PX2019020001022` | 2026-11-24 11:08:51 | A, exact match | 0 / — | 0 / — | NV | NV |
| Localhost | B26 / 1 / Puerto Princesa City | 16 | `02-0541-0200` | `PX2019020001023` | 2026-11-24 11:08:59 | A, exact match | 0 / — | 0 / — | NV | NV |
| Localhost | B26 / 1 / Puerto Princesa City | 17 | `02-0541-0220` | `PX2019020001024` | 2026-11-24 11:09:09 | A, exact match | 0 / — | 0 / — | NV | NV |
| Localhost | B26 / 1 / Puerto Princesa City | 18 | `02-0541-0240` | `PX2019020001025` | 2026-11-24 11:09:17 | A, exact match | 0 / — | 0 / — | NV | NV |
| Localhost | B26 / 1 / Puerto Princesa City | 19 | `02-0541-0260` | `PX2019020001026` | 2026-11-24 11:09:28 | A, exact match | 0 / — | 0 / — | NV | NV |
| Localhost | B26 / 1 / Puerto Princesa City | 20 | `02-0541-0280` | `PX2019020001027` | 2026-11-24 11:09:38 | A, exact match | 0 / — | 0 / — | NV | NV |
| Localhost | B26 / 1 / Puerto Princesa City | 21 | `02-0541-0320` | `PX2024020000010` | 2026-11-24 11:09:44 | A, exact match | 0 / — | 0 / — | NV | NV |
| Localhost | B26 / 1 / Puerto Princesa City | 22 | `02-0541-0340` | `PX2019020001029` | 2026-11-24 11:09:53 | A, exact match | 0 / — | 0 / — | NV | NV |
| Localhost | B26 / 1 / Puerto Princesa City | 23 | `02-0541-0360` | `PX2019020001030` | 2026-11-24 11:10:01 | A, exact match | 0 / — | 0 / — | NV | NV |
| Localhost | B26 / 1 / Puerto Princesa City | 24 | `02-0541-0380` | `PX2019020001031` | 2026-11-24 11:10:10 | A, exact match | 0 / — | 0 / — | NV | NV |
| Localhost | B26 / 1 / Puerto Princesa City | 25 | `02-0541-0400` | `PX2019020001032` | 2026-11-24 11:10:18 | A, exact match | 0 / — | 0 / — | NV | NV |
| Localhost | B26 / 1 / Puerto Princesa City | 26 | `02-0541-0440` | `PX2019020001034` | 2026-11-24 11:10:27 | A, exact match | 0 / — | 0 / — | NV | NV |
| Localhost | B26 / 1 / Puerto Princesa City | 27 | `02-0541-0460` | `PX2019020001035` | 2026-11-24 11:10:37 | A, exact match | 0 / — | 0 / — | NV | NV |
| Localhost | B26 / 1 / Puerto Princesa City | 28 | `02-0541-0480` | `PX2019020001036` | 2026-11-24 11:10:45 | A, exact match | 0 / — | 0 / — | NV | NV |
| Localhost | B26 / 1 / Puerto Princesa City | 29 | `02-0541-0500` | `PX2019020001037` | 2026-11-24 11:10:53 | A, exact match | 0 / — | 0 / — | NV | NV |
| Localhost | B26 / 1 / Puerto Princesa City | 30 | `02-0541-0520` | `PX2019020001038` | 2026-11-24 11:11:01 | A, exact match | 0 / — | 0 / — | NV | NV |
| Localhost | B26 / 1 / Puerto Princesa City | 31 | `02-0541-1196` | `PX2023020000837` | 2026-11-24 11:12:59 | No exact code | 0 / — | 0 / — | NV | NV |
| Localhost | J26 / 4 / Araceli | 2 | `37-0307-0071` | `RX2019370000254` | 2026-11-23 16:37:38 | A, exact match | 0 / — | 0 / — | NV | NV |
| Localhost | J26 / 20 / Dumaran | 3 | `41-0418-0055` | `TX2023410000184` | 2026-11-24 09:10:22 | A, exact match | 0 / — | 0 / — | NV | NV |

## 27. Area-level diagnostic summary

| Diagnostic | B26 | J26 |
|---|---|---|
| Binding and enrollment | Puerto Princesa City, Main, 1; 22 | Araceli / Dumaran, 4 and 20; 2 |
| Successfully retrieved, returned, inactive, no bill, invalid, confirmed zero or wrong month | Exact counts unavailable | Exact counts unavailable |
| Non-skipped null-KWH failures | At least one | At least one |
| Verified live November KWH | Unavailable | Unavailable |
| Verified same-month, wrong-month or unverified fallback used | None in captured context | None in captured context |
| Manual override | None in captured context | None in captured context |
| Display from captured context | Blank | Blank |
| Comparison-only missing November bills | 22 records queried by reference, zero bills returned | 2 references, zero bills returned |
| Completion and exact trigger | Incomplete, null KWH with overall billing-failed flag false | Same; marked before B26 |
| Exact account cause | Not verified | Not verified |

The live area-level counts, displayed values, override state and fallback are all not verified.

## 28. Verification test matrix

OP means operational localhost read-only evidence; CP means the separate historical comparison copy; FX means isolated fixture or source-assisted probe. NV means Not Verified.

| ID | Expected check | Evidence / actual result | Status |
|---|---|---|---|
| C01 | Verify B26 binding | OP workbook + AreaID 1 | Pass |
| C02 | Verify J26 binding | OP workbook + AreaIDs 4/20 | Pass |
| C03 | Enumerate B26 | OP registry, 22 | Pass |
| C04 | Enumerate J26 | OP registry, 2 | Pass |
| C05 | Compare live registry | Live inaccessible | NV |
| C06 | Verify endpoint | OP HTTPS fingerprint only; endpoint unknown | NV |
| C07 | Verify connectivity | No authorized HTTP probe | NV |
| C08 | Verify authentication | No authorized credential access | NV |
| C09 | Verify master existence | CP 23 matched, one absent; authority unknown | NV |
| C10 | Verify actual master status | CP 23 status A; authority unknown | NV |
| C11 | Verify November billing | CP zero bills and stale through September | NV |
| C12 | Verify October billing | CP zero bills and stale through September | NV |
| C13 | Compare Oct/Nov KWH | CP no KWH either month, OP October area totals only | NV |
| C14 | Single-account API | No live request | NV |
| C15 | Batch API | Real validator mocked; actual upstream batch unavailable | NV |
| C16 | Request correct month | FX validator callback observed `202611`; OP scope matches | Pass (FX) |
| C17 | Check envelope month | FX wrong envelope rejected | Pass (FX) |
| C18 | Verify item period | FX October item in November envelope accepted | Fail (FX) |
| C19 | Preserve real zero | FX valid zero returned `0.00` | Pass (FX) |
| C20 | Preserve missing vs zero downstream | OP blanks and still-numeric Q26. FX missing null and B21 arithmetic treating blank as zero | Fail |
| C21 | Inactive cohort | FX skipped; inactive-only area returned zero without contributors | Fail (FX) |
| C22 | Partial batch | FX missing item rejected for entire batch | Pass (FX) |
| C23 | Duplicate response | FX duplicate code rejected for entire batch | Pass (FX) |
| C24 | Area aggregation | FX partial success withheld for missing member. OP context has both affected cells omitted | Pass (FX) |
| C25 | Same-month reuse | FX November 246.00 eligible and warned | Pass (FX) |
| C26 | Guard generic latest | FX 99 applied with matching/missing map, filtered with cell absent in explicit map | Fail (no bill provenance) |
| C27 | Reject October scoped history | FX 12,345.00 absent from November overlay | Pass (FX) |
| C28 | Reject wrong-month amount | FX envelope rejection passed, item rejection failed | Fail (FX) |
| C29 | Establish fallback provenance | OP captured no fallback, path lacks bill source provenance when fallback exists | Fail (design) |
| C30 | Determine B26 displayed result | OP stored working context reconstructed blank; no browser capture | Pass (captured context) |
| C31 | Determine J26 displayed result | OP stored working context reconstructed blank; no browser capture | Pass (captured context) |
| C32 | Reproduce exact warning | OP working context and FX single missing member per cell | Pass |
| C33 | Check saved snapshot | OP November absent; FX saved value replayed without sync | Pass |
| C34 | Isolate restore interaction | FX exact strict rejection before publication | Pass |
| C35 | Preserve artifacts | OP read-only probes and hash comparison | Pass |
| C36 | Preserve source | OP hashes/Git state, only inspection file added | Pass |
| C37 | Identify operational failing accounts | OP area warning has no individual diagnostic. CP insufficient | NV |
| C38 | Establish authoritative cause | OP null-KWH condition verified, specific upstream cause unavailable | NV |

The existing `tests/coop-https-client.php` passed. Fixtures used the actual HTTPS validator with callback transport, actual summary/calculation functions with persistence stubs, and the actual restore preflight with a synthetic failure. Database probes used SELECT/metadata in read-only transactions.

## 29. Confirmed failing accounts

At least one non-skipped account failed to supply KWH in each mapped cell in the captured run. **No specific authoritative failing account was identified.** ID 31 is a comparison-copy lookup discrepancy only. It cannot be assigned to the incident because the operational source and lookup result are unknown. Neither missing master records nor legitimate billing non-generation can be declared for the active upstream source.

## 30. Exact root cause

Application-level condition confirmed: null account KWH reached area aggregation for J26 and B26 while the global billing-failure flag was false, and neither cell had an eligible retained value. The initiating account-level cause is **not verified**. No operational account can be assigned to categories A–G or K based on the available data. Verified design findings are **F/G** (fixture acceptance of mismatched item month), **H** (fallback provenance), **I/J** (numeric aggregate through incomplete or inactive inputs), and **L** (restore coupling and replay behavior). They do not establish the initiating cause.

## 31. Identified risks and severity

- **Critical, reproduced in fixture:** A wrong billing month on an account result can be accepted inside a correctly labeled envelope. No actual October value was found in the captured cells.
- **Critical, conditional:** A fallback without bill-period provenance can carry an ordinary SQL label. No fallback was used for either captured cell.
- **High:** An incomplete period can still display a numeric consolidated COOP total, and an inactive-only group can display a numeric zero indistinguishable from billed zero by amount alone.
- **High:** Strict COOP sync failure can block unrelated restoration. Individual account and bill-period evidence is absent from the retained report, preventing certification of incomplete consumption.
- **Medium:** The warning lacks account reason, source age and whether a fallback exists for a particular cell.

## 32. Recommended corrective implementation

The smallest safe **next diagnostic** is an authorized, read-only export of upstream account results for the exact codes in section 26, including raw master status, canonical resolution, number of eligible bills and verified source period for October and November. If the deployed read-only handler and credentials are verified, capture one monthly batch for each month and targeted single-account lookups for discrepancies. Preserve the raw decimal values and use only sanitized results. A source query is necessary for per-bill period/count proof because the endpoint lacks those fields.

An incident correction depends on that evidence. Use the smallest matching action: wait for or complete legitimate upstream billing, correct a verified enrollment discrepancy, or fix an evidenced retrieval/validation defect. Regardless of that decision, separately consider returning verifiable bill-period/completeness metadata, guarding generic and area fallback, propagating unavailable cells to dependent totals and decoupling unrelated restore. None requires rewriting historical snapshots.

## 33. Files and functions potentially requiring modification

- [`deploy/coop-https-api/public/coop.php`](../deploy/coop-https-api/public/coop.php#L148), [`lib/coop-https-client.php`](../lib/coop-https-client.php#L119) and [`lib/coop-registered-accounts.php`](../lib/coop-registered-accounts.php#L151) for authoritative lookup/billing diagnostics and period validation if indicated.
- [`lib/coop-summary.php`](../lib/coop-summary.php#L31), [`lib/base-report-sql-manual.php`](../lib/base-report-sql-manual.php#L33) and [`lib/base-report.php`](../lib/base-report.php#L66) for source/completeness carrying and calculation if separately approved.
- [`lib/base-report-restore.php`](../lib/base-report-restore.php#L4) and [`assets/base-report.js`](../assets/base-report.js#L242) for independent restoration and source labels. No file correction for the incident can yet be selected.

## 34. Verification limitations

No active API credentials, deployed handler revision, source database identity, live enrollment data, direct authoritative table access or operator browser capture were available. The report only reconstructs the matching stored local context. Candidate local data did not extend past September, so none of its account discrepancies is a confirmed November failure. No normal synchronization, browser endpoint, settings action, live HTTP diagnostic, production restore or save was run. No credentials, consumer names, addresses or session tokens are included.

## 35. Answers to all mandatory final questions

| # | Finding |
|---:|---|
| 1 | B26 contributors are the 22 localhost accounts in section 26, IDs 10–31. |
| 2 | J26 contributors are the two localhost accounts in section 26, IDs 2 and 3. |
| 3 | **Not Verified — insufficient evidence.** Null-KWH accounts were not identified by the retained state. |
| 4 | **Not Verified — insufficient evidence.** Authoritative account status is unavailable. |
| 5 | **Not Verified — insufficient evidence.** The comparison database is not authoritative. |
| 6 | **Not Verified — insufficient evidence.** Authoritative November bill availability is unknown. |
| 7 | **Not Verified — insufficient evidence.** October area cache does not prove per-account billing. |
| 8 | **Not Verified — insufficient evidence.** Missing upstream and exclusion cannot be distinguished. |
| 9 | **Confirmed Yes** for source and fixture, which send `202611`. Actual transport request was not captured. |
| 10 | **Not Verified — insufficient evidence.** No actual upstream response. |
| 11 | **Confirmed No** for independent verification of the captured report. The contract lacks the item period. |
| 12 | **Not Verified — insufficient evidence** of live incomplete batches. A partial mock was rejected. |
| 13 | **Confirmed Yes** at amount validation. Qualifying zero and missing bill differ. |
| 14 | **Confirmed Yes** downstream. An omitted cell can contribute zero to calculation, despite blank display. |
| 15 | B26 was marked when at least one mapped, non-skipped account had null KWH. |
| 16 | J26 was marked by the same condition across Araceli and Dumaran. |
| 17 | Captured localhost calculation: B26 blank. Direct browser display unobserved. |
| 18 | Captured localhost calculation: J26 blank. Direct browser display unobserved. |
| 19 | **Not Applicable — no numeric KWH was displayed** in the reconstructed cells. No verified November subtotal available. |
| 20 | **Confirmed No** in the captured local context. Live fallback not verified. |
| 21 | **Not Applicable — no fallback source month** for either captured local cell. |
| 22 | **Confirmed No** for both captured local cells. Live not verified. |
| 23 | **Confirmed Yes** conditionally. A wrong upstream item period can enter a November cache. Normal October namespace lookup was excluded. |
| 24 | **Confirmed Yes** for billing-source validation. Generic latest has no independent billing month. Its physical storage remains period-scoped. |
| 25 | **Confirmed No** locally. There is no November snapshot. |
| 26 | **Confirmed No** in the captured local context. |
| 27 | **Not Verified — insufficient evidence.** No live enrollment inventory. |
| 28 | **Not Verified — insufficient evidence.** No verified match for configured authoritative sources. |
| 29 | **Not Verified — insufficient evidence.** Same warning alone does not prove shared cause. |
| 30 | **Confirmed Yes.** Strict restore throws on that warning in the fixture. |
| 31 | Obtain the account-level read-only upstream results described in section 32 before selecting an incident correction. |
| 32 | **Not Verified — insufficient evidence.** Corrective surface depends on whether the source bill, enrollment or retrieval logic is responsible. |
| 33 | **Confirmed Yes.** The diagnostic and targeted prospective correction can preserve existing snapshots and drafts. |

## 36. Final conclusion

The local November report context verifies an area-level failure and blank B26/J26 values with no fallback, rather than October reuse. The source layer did not retain enough information to certify either blank as consumption or identify the account and bill cause for either cell. No application source, data, enrollments, cache or saved report was modified by the inspection. Only this inspection report was added. Corrective work awaits approval.
