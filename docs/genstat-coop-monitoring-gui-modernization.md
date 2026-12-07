# GENSTAT COOP Consumption modal modernization

7 December 2026 · Local changes on `main` at `566780b`, with earlier monitoring and access work already in the working tree.

## Changes

The modal now presents the selected month beneath an icon-led header, with a calendar icon and a labeled close control. The metrics use three equal-width cards for Registered Accounts, With Billing and No Billing. The Total KWH card and visible Billing Status column were removed. Billing status remains available to the existing counters, eligibility rules, warnings and tests.

The search field has an inset search icon, a clear button and a themed focus ring. The area filter matches its height and stacks beneath it on small screens. The clear button resets the search while preserving the area selection.

The table uses Account Code, Account Name, GenStat Area and KWH in a 20/41/24/15 proportion. Text is left-aligned, KWH is right-aligned with tabular numerals, and longer names wrap. The table has horizontal separators, a tinted sticky header, rounded outer corners and row hover feedback. Zero values show muted `0.00`, and failed retrievals show a dash. The footer displays the filtered amount and record count, with partial or unavailable indications when needed.

The report stylesheet previously applied fixed layout, right alignment, tight padding and spreadsheet borders globally, some with `!important`. Modal-scoped overrides neutralize those inherited rules without changing the spreadsheet selectors. The browser regression verified that spreadsheet cell alignment, border, padding and wrapping properties remain the same while opening the modal.

## Verification

All six targeted suites passed. The monitoring browser suite also passed a final rerun after the mobile spacing and screenshot-fixture refinements.

| Requested checks | Result |
|---|---|
| 1–8. Toolbar access, modal opening, four columns, three count cards and correct counts | Passed in the monitoring browser suite. |
| 9–16. Internal status, alignment, long names, numeric zero and unavailable KWH | Passed. The test checks retained API statuses, computed alignments and row geometry, long-name wrapping, zero amounts and dashes. |
| 17–20. Search, clear, area filter, exact subtotal and filtered count | Passed. The test includes high-precision decimal values and verifies that clear preserves the area selection. |
| 21–26. Sticky header, scrolling, desktop/tablet/mobile, both themes and close behavior | Passed in the browser fixture. |
| 27–30. Billing request count, Row 26, snapshots and spreadsheet styling | Passed. The November fixture reconciled J26 to 146.00 KWH, opening and filtering made zero additional billing calls, and saved snapshot bytes matched after replay. |
| 31–32. Settings protection and existing COOP regressions | Verified by the monitoring browser, existing COOP browser, COOP summary and HTTPS client suites. |

Screenshots use synthetic test data:

- [Desktop light mode](screenshots/coop-modernization-desktop.png)
- [Desktop dark mode](screenshots/coop-modernization-dark.png)
- [Mobile](screenshots/coop-modernization-mobile.png)

No report calculation, billing retrieval, account eligibility, cloud API, storage format, authentication check, or Settings operation was changed for the modernization. The existing decimal subtotal and missing-billing aggregation used by Row 26 remain in place. No operational report save or refresh was run.

## Files and Git status

Presentation changes are in `partials/coop-monitoring.php`, `assets/coop-monitoring.js`, `assets/base-report.css` and `lib/ui-icons.php`. Regression and fixture changes are in `tests/coop-monitoring-browser.cjs` and `tests/coop-monitoring-fixture.php`. This report and three screenshots are new. Final Git status shows 10 modified and 16 untracked files, including the preceding monitoring and access correction work. Nothing was committed, pushed or deployed.
