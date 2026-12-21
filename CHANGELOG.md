# Changelog

All notable changes to `iquesters/report` are documented here.
The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

### Fixed (review, 21 Dec)
- **The row details always belong to the row opened last**: an earlier row's details that came late replaced them. Signed out meanwhile, the page goes to sign in (a sign-in page could show inside the panel). Test: `node --test tests/js/detail.test.mjs`.

### Added (19 Dec): the first version
- **One page for every report** the installed modules offer (foundation `Reporting\Report`, tag `reports`): `/reports` lists them by group; `/reports/{key}` shows one, laid out like a bank or Upwork's Transactions page: the title, up to 3 summary cards (the main one highlighted, with its button), the filters in one row (the dates, the report's selects, a search box), quick filters as chips (the report's own, and This month / This year / Last year), *Columns*, *Select download*, the filtered totals, the charts and the table.
- **Dates in the viewer's own time zone**: This month, Last month, Last 30 days, Last 12 months (the default), This year, Last year, All time, or two typed dates.
- **Charts drawn here, no library**: a line over time (by day, week, month or year, to fit the dates), bars (the biggest 6), a donut (up to 6 parts, the smaller ones together as *Other*; each value always the same colour). Pointing at a mark shows its numbers; *Show as a table* shows them as a table. Colours: the theme's main colour for lines and bars; a fixed colour-blind-safe order for the parts of a donut.
- **The table**: sort by any column (click again: the other way), 25 rows a page, statuses as coloured labels, a row opens its details beside the table (from its module).
- **Columns each person chooses** (shown, hidden, in their order), kept per person and report (`report_preferences`); *Use the default* goes back to the report's own.
- **Downloads**: CSV of the columns shown or of every column, with the filters applied (opens in Excel as UTF-8; text starting with = + - @ can't run as a formula; a mobile like +91 98000 00001 stays as it is); *Print or save as PDF* prints only the report.
- **Every choice is in the address**, so a filtered report can be shared and Back works; without JavaScript the page still works with plain links and the form.
- **Who sees what**: hosts only (super-admins and organisation admins, `ensure.report.viewer`); a report reads only the organisations the person administers (the one chosen in the header). A super-admin chooses an organisation first. What the address asks for is checked: an unknown column, filter or value is ignored.
- Named rate limits: `report-download` (20 a minute) and `report-columns` (60 a minute).
- Deleting or merging accounts (foundation `AccountLifecycle`): a person's chosen columns go, or move to the kept account.
