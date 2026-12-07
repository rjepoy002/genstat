# GENSTAT COOP Consumption account monitoring modal

7 December 2026 · Local implementation and synthetic verification

The authentication sections below describe the initial implementation. The [monitoring access correction](genstat-coop-monitoring-access-correction.md) supersedes that restriction and uses the normal GENSTAT report session.

## 1. Executive summary

Authenticated report users can open **COOP Consumption** beside **Recovered Sales**. The read-only modal reconciles registered accounts against the same calculation as Row 26. Opening or filtering the modal adds no billing requests. Automatic report refresh replaces the modal dataset when a fresh report result is accepted.

## 2. Existing implementation inspection

The reference workbook maps the registry’s AreaIDs to Row 26 in `coop_summary_targets()`. `coop_registered_month()` validates retrieval results before `coop_summary_values()` computes report values. Previously, account results were discarded after aggregation. The report already had session-scoped working contexts and checksummed saved monthly snapshots. The new feature uses those mechanisms, and keeps the [missing-billing aggregation correction](genstat-coop-null-to-zero-aggregation-fix.md).

## 3. Repository baseline

Started with a clean working tree on `main` at `566780bf5991e246697abe11ebaabfd6355126d0`. The five recent changes were the missing-billing fix, monthly snapshots, toolbar/theme, formula restoration and SQL overrides. The baseline aggregation, HTTPS client and full COOP browser suites passed before editing.

## 4. Toolbar

The lightning-bolt button follows Recovered Sales and uses the same labeled-action style. The existing utility order and month controls stay intact. The button is available when the server supplies an authenticated report user.

## 5. Modal

One native dialog provides the selected month, four metrics, filters, an account table, filtered subtotal and record count. Header Close, footer Close and Escape restore focus to the toolbar without changing the grid. Loading, no enrollment, empty search, unavailable and retrieval states have distinct messages.

## 6. Registry

The modal retains the resolved row’s registry ID, registered code, usable name, individual AreaID and mapped cell. A previously registered name can be retained for the current resolution when the authoritative name is unavailable. Area names come from the existing `area_master` reader. No enrollment controls or canonical account numbers are exposed.

## 7. Shared data flow

`coop_summary_values()` records the modal contribution in the same branch that includes, excludes or rejects the corresponding Row 26 input. The dataset is captured during the report’s own monthly retrieval, then attached to its working context. Only the current context is read by the modal. There is no second SQL billing query or separate account cache.

## 8. Report month validation

The read-only route verifies the active session month, CSRF token, current workbook hash, working report ID, report-user identity and saved revision. The modal rejects a mismatched response month and cancels stale requests on refresh or close. Changing months closes the modal and the next open reads the new month.

## 9. Missing billing

A confirmed missing bill has null source KWH and contributes `0.00`. A valid zero remains Available. Inactive and invalid/retrieval results contribute no account KWH. The existing aggregate policy is unchanged.

## 10. Status classification

The display distinguishes Available, No Billing, Inactive, Account Not Found, Account Error, Invalid Billing, Billing Error, Retrieval Error and Period Error. Direct SQL can identify duplicates explicitly. The existing HTTPS contract can report invalid or duplicate billing through the same incomplete status, which the modal displays as Invalid Billing. An older saved snapshot without captured detail is shown as unavailable.

## 11. Search

Case-insensitive partial matching uses code, name and individual area, with outer whitespace ignored. Names and codes are assigned through text nodes.

## 12. Area filter

Options are built from the dataset’s assigned AreaIDs and names. Area and text filters intersect. Selecting All Areas preserves the search term.

## 13. Summary

Registered counts include inactive and failed accounts. With Billing counts valid bills, including valid zeros. No Billing counts explicitly confirmed missing bills. Incomplete totals are labeled partial if some contributions exist and unavailable if none can be used. A compact message shows failed and inactive counts when present.

## 14. Filtered subtotal

JavaScript uses scaled `BigInt` arithmetic on decimal strings, preserving amounts beyond floating-point integer precision. Unavailable inputs do not contribute. A matching set with invalid or retrieval-error rows is labeled partial. No matches gives a zero subtotal and zero displayed rows.

## 15. Row 26 reconciliation

Each available row is mapped to its existing COOP cell. Complete account totals reconcile with the calculated area values. Separate Araceli and Dumaran filters still roll up to J26. The modal does not change Q26 or the underlying formulas.

## 16. Manual overrides

The modal reports calculated account values and names overridden report cells in a note. It never allocates a manual difference across accounts. Existing MAN, SQL, undo and restore behavior remains available.

## 17. Working reports

Accepted COOP refreshes, restoration, manual changes and saves notify an open modal to read its new working state. No additional refresh timer or cloud retrieval is introduced. A month change dismisses the old view.

## 18. Saved snapshots

Authorized new reports save the captured dataset inside the existing snapshot context and checksum. Opening one uses the captured data and identifies it as saved report data. A saved report explicitly restored into working state follows the existing save process.

## 19. Historical limits

Old saved reports retain their exact bytes and stored values. A missing historical dataset produces the unavailable message and no fresh lookup.

## 20. Fallback

If Row 26 uses a previously verified area amount, the modal identifies the affected cells and states that the fallback’s individual breakdown is unavailable. Individually verified current inputs can still be shown as partial. An aggregate fallback is never assigned to account rows.

## 21. API and authorization

[`coop-monitoring-api.php`](../coop-monitoring-api.php) accepts only a narrow POST report-context payload. It reads the working session, aborts it without persisting changes, and verifies the saved revision if applicable. It does not query billing or change settings. The project has no application report-user login and the inspected localhost configuration did not authenticate these report routes. To protect account codes and names, the modal and route require a trusted server-supplied `REMOTE_USER`, and the route requires the same authenticated user that created the working context. The Settings PIN, administrative endpoints and route access are unchanged. No client header is used for authentication in production.

## 22. Responsive layout

The existing report toolbar wraps at small widths. The compact dialog uses a viewport-bounded height, a scrollable table and a sticky table header. The mobile table scrolls horizontally inside the dialog.

## 23. Light and dark mode

The browser fixture exercised desktop light mode, desktop dark mode, tablet and 390px mobile, plus horizontal scrolling and sticky headers. Screenshots use synthetic account data.

- [Desktop light screenshot](screenshots/coop-monitoring-desktop.png)
- [Mobile screenshot](screenshots/coop-monitoring-mobile.png)

## 24. Files created

- `coop-monitoring-api.php`, `lib/coop-monitoring.php`, `partials/coop-monitoring.php`, `assets/coop-monitoring.js`.
- `tests/coop-monitoring-browser.cjs`, `tests/coop-monitoring-fixture.php`.
- This report and two screenshots in `docs/screenshots/`.

## 25. Files modified

`base-report.php`, `assets/base-report.js`, `assets/base-report.css`, `lib/coop-summary.php`, `lib/coop-registered-accounts.php`, `lib/base-report-restore.php`, `lib/monthly-snapshot.php` and `tools/run-tests.cjs`.

## 26. Functions created or modified

New server helpers: `coop_monitoring_user()`, `coop_monitoring_status()`, `coop_monitoring_dataset()`, `coop_monitoring_response()`. Updated server paths: `coop_resolve_registered_accounts()`, `coop_registered_month()`, `coop_summary_values()`, `base_report_sql()`, `monthly_snapshot_context()`, `monthly_snapshot_update_working()` and `base_report_restore()`. The modal’s JavaScript provides `decimalTotal()`, `renderRows()`, `fill()` and `load()`. Report refresh, restore, save, manual edit and period switch dispatch the relevant lifecycle events.

## 27. Regression results

**71 checks passed, none failed and one was not executed.** The monitoring browser, COOP summary, HTTPS client, existing COOP browser, SQL settings style and test-runner suites passed. Pass means exercised by the monitoring fixture or a relevant existing COOP suite. The combined unrelated application suite was outside the targeted run.

| ID | Check and observed outcome | Result |
|---|---|---|
| T01 | Button follows Recovered Sales | Pass |
| T02 | Opens the named native dialog | Pass |
| T03 | Shows selected November label | Pass |
| T04 | Header button closes | Pass |
| T05 | Footer button closes | Pass |
| T06 | Escape closes | Pass |
| T07 | Repeated trigger keeps one dialog | Pass |
| T08 | Relevant existing report toolbar controls exercised across COOP suites | Pass |
| T09 | All fixture accounts appear including excluded rows | Pass |
| T10 | Exact enrolled account codes shown | Pass |
| T11 | Fixture names shown including literal markup | Pass |
| T12 | Separate Araceli and Dumaran assignments | Pass |
| T13 | Araceli 146.00 | Pass |
| T14 | 0.00 Available | Pass |
| T15 | 0.00 No Billing | Pass |
| T16 | Dumaran-only filter returns 0.00 and existing COOP suite verifies numeric area zero | Pass |
| T17 | Retrieval Error shows dash | Pass |
| T18 | Inactive shows dash and is excluded | Pass |
| T19 | Invalid Billing has distinct label | Pass |
| T20 | Duplicate classified as Billing Error and not added | Pass |
| T21 | Combined J26 equals 146.00 | Pass |
| T22 | Exact filtered subtotal beyond safe JS integer precision | Pass |
| T23 | Registered count 2 | Pass |
| T24 | With Billing count 1 | Pass |
| T25 | No Billing count 1 | Pass |
| T26 | Total 146.00 | Pass |
| T27 | Mixed error results shown as partial and totals with no verified contributions as unavailable | Pass |
| T28 | Search code fragment | Pass |
| T29 | Search name fragment | Pass |
| T30 | Search area name | Pass |
| T31 | Uppercase and outer spaces handled | Pass |
| T32 | Area selection filters | Pass |
| T33 | Combined filters intersect | Pass |
| T34 | Araceli 146.00, Dumaran 0.00 | Pass |
| T35 | Filtered and registered counts distinguished | Pass |
| T36 | Empty search gives a message and zero subtotal | Pass |
| T37 | Clear filters returns both rows | Pass |
| T38 | November returns fixture 146.00 | Pass |
| T39 | October returns fixture 311.00 | Pass |
| T40 | Wrong-month response rejected and pending response discarded on switch | Pass |
| T41 | Wrong active month and revision rejected by server | Pass |
| T42 | November remains independent of October | Pass |
| T43 | Same result updates J26 and modal on refresh | Pass |
| T44 | Open/close preserves billing call count | Pass |
| T45 | Search preserves billing call count | Pass |
| T46 | Area filter preserves billing call count | Pass |
| T47 | Existing refresh emits one new retrieval and retains filter | Pass |
| T48 | Saved report values preserved on reopen | Pass |
| T49 | Snapshot bytes unchanged after replay | Pass |
| T50 | New snapshot contains two captured rows | Pass |
| T51 | Legacy snapshot shows unavailable details | Pass |
| T52 | Legacy/saved open performs zero fresh billing calls | Pass |
| T53 | J26 override at 200.00 remains | Pass |
| T54 | Calculated total still 146.00 | Pass |
| T55 | J26 override note present | Pass |
| T56 | Undo restores 146.00 | Pass |
| T57 | Restore regenerates shared working data | Pass |
| T58 | Outage fallback gives explanation and no invented account KWH | Pass |
| T59 | Modal only has read and filter controls | Pass |
| T60 | No action column or enrollment/delete controls | Pass |
| T61 | Existing authenticated Settings PIN browser suite passes | Pass |
| T62 | Missing identity and different working-report owner rejected | Pass |
| T63 | No credential or canonical number in response | Pass |
| T64 | Extra account-lookup parameter rejected | Pass |
| T65 | Literal markup never becomes an HTML element | Pass |
| T66 | Desktop light with screenshot | Pass |
| T67 | Desktop dark color scheme verified | Pass |
| T68 | Mobile report fits and table scrolls internally | Pass |
| T69 | Sticky header holds while synthetic long table scrolls | Pass |
| T70 | Arrow stays in search, focus and grid selection restored | Pass |
| T71 | Working report and manual edit unchanged by open/close | Pass |
| T72 | Full unrelated application/browser suite | Not executed |

## 28. Existing baseline failures

The relevant COOP baseline suites were green before the change. The previous report’s five broader browser failures were historical observations. Those suites were not rerun in this feature’s targeted verification.

## 29. November reproduction

Araceli account 37-0307-0071 was Available at 146.00. Dumaran account 41-0418-0055 was No Billing at a 0.00 contribution. Registered 2, With Billing 1, No Billing 1 and total 146.00. The two separate filters returned 146.00 and 0.00. J26 showed 146.00.

## 30. Performance

The fixture counted calls at the existing monthly retrieval boundary. Opening, closing, searching, filtering and saved replay did not increase the count. An accepted report refresh added one call. The read-only endpoint uses no database connection. Generation may read the existing area names once when capturing a populated dataset for an authenticated user.

## 31. Limitations

Operational customers, cloud billing and browser sessions were not exercised. The HTTPS response can only validate an independent per-item billing period where the deployment supplies it. An unverified or unconfigured web authentication boundary cannot disclose account details.

## 32. Deployment

Deploy the listed application files together. Before enabling customer details, configure or verify an approved Apache authentication boundary for the report entry points and the monitoring route, with authenticated report users exposed as `REMOTE_USER`. Use a fresh report session after signing in. Existing Settings PIN controls remain separate. No migration, database permission change or cloud API deployment is required.

## 33. Rollback

Restore the prior application files and remove the new monitoring route and UI assets from the release. Leave saved snapshots and report storage in place. Older code ignores the additive context member.

## 34. Git status

The eight tracked files in section 25 are modified. The new files in section 24 are untracked. No commit, push or deployment was performed.

## 35. Final conclusion

The modal uses the report’s validated data and preserves the monthly calculation, historical snapshots and Settings access boundary. Operational use requires an authenticated report access path. Deployment awaits review.
