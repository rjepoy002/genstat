# GENSTAT COOP Consumption missing billing aggregation fix

7 December 2026, Asia/Manila. Source baseline `82e967233494d353ece10a9a115d873b2bb38277` on `main`.

## 1. Executive summary

GENSTAT now adds zero for an eligible account with explicitly confirmed missing selected-month billing. It keeps valid consumption from other accounts in the area, returns a numeric zero when every eligible bill is missing, and retains genuine retrieval and validation errors. The November reproduction calculated J26 at **146.00 KWH** with the SQL source and no warning. A separate 22-account synthetic B26 fixture calculated **231.00 KWH**.

## 2. Confirmed original behavior

Any non-skipped null account amount marked the entire cell incomplete. The report then discarded successful contributions and could show a historical area value or a blank. The prior captured November working report showed B26 and J26 blank.

## 3. Operator-confirmed cloud evidence

The operator supplied read-only results from cloud `palecxzp_pal_db`: one active Main account had 10,407.00 KWH in October and no November bill; Araceli had 124.00 and 146.00 respectively; Dumaran had 187.00 and no November bill. This evidence established the likely J26 input scenario and one missing B26 contribution. The complete live B26 total and actual HTTPS payload were unavailable.

## 4. Existing implementation inspection

The [COOP integrity inspection](genstat-coop-report-month-integrity-inspection.md) established the month scopes and fallback risks. The [November generation inspection](genstat-november-2026-report-generation-inspection.md) identified the earlier database-reader grant failure. The [account-level inspection](genstat-coop-november-2026-account-level-inspection.md) captured the subsequent COOP warning and no fallback for either cell. The current registry resolver, direct and HTTPS billing paths, report overlay, restore, monthly snapshots, manual state and export were inspected before editing.

## 5. Exact root cause

`coop_registered_month()` already preserved the distinction between `No billing record` and invalid/retrieval states. The old `coop_summary_values()` ignored it and treated both as null failures. Strict restore reused the same aggregate and therefore rejected a missing bill.

## 6. Updated aggregation rules

All 15 COOP report cells use the same rule. Add valid decimal KWH and treat an explicit `No billing record` for a resolved eligible account as a zero contribution. Count billed zeros and missing bills separately. Skip explicitly inactive accounts under the existing policy. Empty areas retain their prior zero initialization. Continue to reject unresolved, invalid, duplicate and conflicting-period results. The source KWH for a missing bill remains null.

## 7. Missing billing versus retrieval failure classification

HTTPS `no_billing_record` and the direct query’s absent grouped record map to `No billing record`. An ambiguous null, negative KWH, multiple rows or a null KWH in a present row remains invalid. Authentication, transport and response errors remain distinguishable in the report warning and diagnostics. Missing billing alone does not appear in the warning. Each area emits counts, failure reasons, calculated total, completion and fallback metadata without account identifiers.

## 8. Files modified

- COOP retrieval and aggregation: [coop-summary.php](../lib/coop-summary.php), [coop-registered-accounts.php](../lib/coop-registered-accounts.php), [coop-https-client.php](../lib/coop-https-client.php), and [cloud endpoint](../deploy/coop-https-api/public/coop.php).
- Report integration: [base-report.php](../base-report.php), [base-report.js](../assets/base-report.js), [base-report-sql-manual.php](../lib/base-report-sql-manual.php), [base-report-restore.php](../lib/base-report-restore.php), [monthly-snapshot.php](../lib/monthly-snapshot.php), and [query-settings-api.php](../query-settings-api.php).
- Local verification: [coop-summary.php test](../tests/coop-summary.php), [COOP browser suite](../tests/coop-phase1-browser.cjs), [HTTPS mock](../tests/coop-https-mock.php), and [test runner](../tools/run-tests.cjs).

## 9. Functions modified

`coop_summary_values()` and `base_report_sql()` classify and publish totals. `coop_registered_month()` carries billing period and failure metadata, and `coop_registered_view()` keeps a missing bill from incrementing the incomplete count. `coop_https_addresses()`, `coop_https_exchange()`, `coop_https_response()` and `coop_https_month()` distinguish retrieval and response validation failures. `coopApiBilling()` and the cloud monthly response expose an optional bill period. `base_sql_manual_latest()`, `base_sql_manual_effective()`, `base_sql_manual_edit()`, `monthly_snapshot_context()`, `monthly_snapshot_layout()` and `base_report_restore()` propagate approved values and diagnostics. Report and SQL-settings handlers carry the approved COOP overlay, including through Apply & Save and recovery.

## 10. API contract changes

The cloud endpoint adds `BillMonth` to monthly account responses. For `ok` it comes from the matched bill period. For missing and other nonnumeric results it is null. `ReportMonth`, version 1.1 health response, actions, limits, authentication, prepared statements and source statuses are unchanged. Older clients can ignore the additive property. The current client accepts an older response with explicit `no_billing_record`. A legacy numeric result without item period is usable under the existing envelope contract but cannot seed numeric fallback. An ambiguous legacy null is rejected.

## 11. Reporting month validation

Both source queries retain selected-month predicates and their account constraints. The client validates the exact response envelope and rejects a conflicting supplied item month. A present item-period field must agree with the presence or absence of numeric KWH. Full account-level verification for HTTPS numeric values depends on deploying the enhanced endpoint. The aggregate applies the same month check as a second guard. No prior period is queried or substituted.

## 12. Decimal-safe calculation

`bcadd()` preserves exact decimal arithmetic and uses the greatest existing fractional scale, at least two decimal places. This retains existing precision for amounts with additional valid decimals. Missing billing leaves the initialized `0.00` contribution unchanged. The original worksheet calculations and formulas are unchanged.

## 13. Cache and fallback handling

A complete fresh area wins over history, including when every eligible bill is absent. Fallback is restricted to an actual retrieval failure and requires matching explicit report month, workbook scope, connection/enrollment fingerprint and exact eligible canonical account set. A previously accepted legacy HTTPS number without item month does not qualify. Old history with no explicit provenance is not reused prospectively. An exception before provenance validation cannot reapply a cached number. Only actual fallback is described as such in the warning. Generic latest COOP amounts no longer drive prospective calculation, including in SQL settings updates. Old saved snapshots retain their captured behavior.

## 14. SQL label preservation

Calculated zero and positive values are both present in the existing COOP SQL target map. The report renders zero as `0.00` with SQL provenance. Manual overrides retain MAN. No source label, font color or table layout was added or changed.

## 15. Consolidated total behavior

Q26 uses its existing Excel SUM formula. Fully calculated area results feed that formula normally. An unresolved genuine failure without verified fallback is passed as unavailable, so a dependent total cannot quietly sum a subset as a fully available result. A verified fallback remains accompanied by the visible COOP warning. Excel export retains numeric zero and the existing Q26 formula.

## 16. Restore Report Formulas behavior

Strict restore accepts valid amounts plus confirmed missing bills. It continues restoring original and configured formulas, SQL-configured values and affected COOP overrides through the existing workflow. Genuine retrieval/validation failure still stops restoration before publication. The fixture confirmed both paths.

## 17. Manual override preservation

Existing explicit overrides win over the approved COOP overlay. The normal editor and undo keep the report-period scope. A single-cell SQL restore uses the validated COOP value from the working context. A legitimate missing bill never clears an override by itself. Explicit report restoration still resets overrides for successfully restored cells.

## 18. Monthly snapshot preservation

Existing historical snapshots continue opening with their captured values, legacy calculations and checksums. No migration or cache purge is needed. New diagnostics are included in future captures. A saved report still requires its existing explicit workflow to restore and save recalculated results.

## 19. Complete required regression results

All 40 requested checks passed in the fixture suite. Paths below identify the production behavior exercised. Browser and transport results are recorded separately in section 25.

| Test | Expected | Observed | Result | Path |
|---|---|---|---|---|
| T01 | Positive sum 300.00 | 300.00 | Pass | Summary |
| T02 | 146 plus missing gives 146.00 | 146.00 | Pass | Summary |
| T03 | Two missing give 0.00 | 0.00 | Pass | Summary |
| T04 | Genuine zero distinguishable from missing | 0.00, one billed zero, one missing | Pass | Summary diagnostics |
| T05 | 100 plus missing plus 200 gives 300.00 | 300.00 | Pass | Summary |
| T06 | Decimal sum 300.60 | 300.60 | Pass | Summary |
| T07 | 21 valid plus one missing | Synthetic 231.00 | Pass | Summary |
| T08 | Combine Araceli/Dumaran with SQL provenance | 146.00, one missing, zero failures, no warning/fallback | Pass | Report overlay |
| T09 | October history excluded | November 0.00 with October 12,345.00 seeded | Pass | Scoped history |
| T10 | Fresh amount wins over older same-month cache | 25.00 replaced prior 100.00 | Pass | Report overlay |
| T11 | Valid zero retained | 0.00 | Pass | Summary |
| T12 | All missing numeric | 0.00 | Pass | Summary |
| T13 | Missing account fails resolution | Unavailable and named resolution failure | Pass | Summary |
| T14 | Ambiguous account fails validation | Unavailable and named ambiguity | Pass | Summary |
| T15 | Invalid KWH rejected | Batch rejected | Pass | HTTPS client |
| T16 | Duplicate bills rejected | Incomplete billing data | Pass | Direct amount validator |
| T17 | Present bill with null KWH rejected | Incomplete billing data | Pass | Direct amount validator |
| T18 | Timeout retained with verified fallback | Timeout warning and scoped 25.00 fallback | Pass | Report overlay |
| T19 | Authentication failure visible | Invalid key/access denied retained | Pass | HTTPS client |
| T20 | Malformed response rejected | Invalid JSON rejected | Pass | HTTPS client |
| T21 | Wrong envelope rejected | Prior envelope rejected | Pass | HTTPS client |
| T22 | Wrong item period rejected | Prior item rejected and validation failure cannot reuse history | Pass | HTTPS client / summary |
| T23 | Missing batch item rejected | Batch rejected | Pass | HTTPS client |
| T24 | Duplicate result rejected | Batch rejected | Pass | HTTPS client |
| T25 | Ambiguous legacy null rejected | Rejected; explicit legacy missing supported | Pass | HTTPS client |
| T26 | Missing billing does not prevent strict restore | Success, 146.00 and 0.00 | Pass | Restore |
| T27 | Genuine API failure still prevents strict restore | Timeout error raised | Pass | Restore |
| T28 | Calculated zero SQL label | COOP SQL target and 0.00 display | Pass | Overlay / manual state |
| T29 | Manual value remains scoped | 12.50, period 202611 | Pass | Manual edit |
| T30 | Undo returns to SQL zero | 0.00 and no override | Pass | Manual undo |
| T31 | Q26 uses original formula | 146 and formula retained in exported sheet | Pass | Calculation / Excel export |
| T32 | Existing October snapshot replays unchanged | Stored value and original file hash preserved | Pass | Legacy snapshot fixture |
| T33 | Existing November snapshot replays unchanged | Stored value and original file hash preserved | Pass | Snapshot fixture |
| T34 | No cross-period working context reuse | November rejected October working ID | Pass | Monthly working context |
| T35 | Empty enrollment preserves prior behavior | 0.00 | Pass | Summary |
| T36 | Inactive group follows existing eligibility | Counted as excluded | Pass | Summary |
| T37 | Exact decimal precision | 9,007,199,254,740,992.60 | Pass | BCMath |
| T38 | Shared behavior on every mapped cell | All 15 returned 0.00 for missing-only input | Pass | Workbook mapping / summary |
| T39 | Missing-only has no blocking warning | Null warning | Pass | Report overlay |
| T40 | Unrelated SQL-configured row preserved | Adjustment restored at 7.25 | Pass | Restore |

## 20. November J26 reproduction

Provided cloud evidence was represented by two isolated account records. Araceli contributed 146.00 and Dumaran contributed 0.00 from explicit missing billing. J26 returned 146.00, SQL target, one missing account, zero failed accounts, complete calculation and no warning or fallback.

## 21. November B26 synthetic reproduction

The fixture used 21 amounts from 1.00 through 21.00 KWH and one missing result. B26 summed to 231.00 KWH. This does not determine the operational B26 value.

## 22. Operational verification

No production API call, account resolution, database write, report refresh or saved report change was performed. The test infrastructure used temporary report files, mocked transport and isolated fixtures. SHA-256 matched the inspection baseline for all 21 operational report storage files compared. The cloud account results above came from the operator’s read-only queries.

## 23. Deployment requirements

The app fix works with the documented existing explicit missing-billing status. To verify HTTPS numeric periods per account and populate verified fallback, deploy the prepared additive [cloud endpoint](../deploy/coop-https-api/public/coop.php) as well. Confirm the deployed API sends the documented statuses before approving the release. Deploy the cloud file first, then the modified GENSTAT application files listed in section 8. The old client ignores the new member. No database migration, permission change, cloud-data edit or cache clear is required. After approval, verify November through normal authorized live retrieval. Confirm the returned envelope and numeric item months, J26 source/result, B26 against independently retrieved account totals, a missing-only group, true error warnings, manual undo and the explicit restore workflow. Open an existing saved report and confirm its stored figures are preserved.

## 24. Rollback procedure

Restore the prior GENSTAT application files from the approved release, then restore the prior cloud endpoint if needed. The additive property is compatible with the prior client and need not be removed first. Do not delete snapshots, sidecars or enrollments. Use the existing user-controlled save/restore workflow for report state. A rolled-back application resumes its prior all-or-nothing behavior.

## 25. Remaining limitations and broader regression status

The full live B26 total, deployed API version and actual November API records were not verified. No live deployment was performed.

The final targeted runs passed the COOP aggregation, HTTPS client, HTTPS transport and COOP browser suites. The aggregation suite logged 49 passing assertions covering all 40 requested cases and additional guards. The COOP browser exercised direct MariaDB, mocked HTTPS, genuine failure and verified fallback, missing-billing SQL labels, manual override and strict restore.

The first full run passed 30 of 36 standard suites. The COOP browser suite passed its final targeted rerun after updating its missing-billing expectations and stale report-status assertions. Across those runs, 31 suites passed and five remained red. All five also failed on an isolated archive of unchanged HEAD.

| Existing browser suite | Failure |
|---|---|
| `base-report-compact.cjs` | Toolbar ordering assertion on both trees |
| `base-report-browser.cjs` | Exact legacy status text assertion on both trees |
| `recovered-sales-browser.cjs` | Waiting for exact legacy unsaved status text on both trees |
| `query-apply-save-browser.cjs` | Expected legacy empty-report status text on both trees |
| `headers-browser.cjs` | Mobile header coverage assertion on the modified tree. The unchanged baseline also failed, with an earlier wait timeout. |

## 26. Final Git status

The application, endpoint, tests and test runner files listed above are modified locally. This report and the three earlier inspection reports are untracked. Nothing was staged, committed or pushed.

## 27. Final conclusion

The local implementation meets the missing-billing aggregation rule in the 40 requested checks. J26 is 146.00 in the November reproduction, and genuine failures remain visible and block strict restore. Release and live verification await approval.
