# Changelog

All notable changes to `iquesters/report` are documented here.
The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

### Added (24 Dec): filters that come with a column
- **A report's filter can belong to a column** (`'column' => key` in `filters()`): it is there only while that column is shown (or while it filters, e.g. from a shared address). Taking the column away takes its filter off.
- **A column can sort by something else than it shows** (`'sort' => SQL` in `columns()`), e.g. a number kept as text.

### Fixed (22 Dec): chosen columns
- **Choosing columns in two tabs at once** no longer stops one of them with an error, and a choice is saved whole or not at all.

### Fixed (22 Dec): updating the database
- **The conversion of chosen columns can run again after it stopped halfway** (`php artisan migrate`), and so can undoing it: nothing is lost and nothing is there twice.

### Added (22 Dec): more tests
- **Tests** for who may download which rows (members, several organisations, a super-admin without one, a hidden report), a download having every row in the order asked, and wrong addresses and columns.

### Added (22 Dec): who downloaded a report
- **Every download is in the activity log** (foundation `ActivityLog`: *Downloaded a report*), and one info line in the log: which report, how many rows, the dates, which filters were set and whether something was searched for. Never the search text or a filter's value. With one organisation chosen (or administered) the entry is that organisation's; over several at once it has none, only their count.

### Added (22 Dec)
- **Its tables are registered as entities** (ReportSeeder): whose record it is, which fields are personal (masked in the activity log, in a person's export), what each belongs to. The generic entity API may only read them, and only platform admins; nothing changes for the module's own pages. Run `report:seed`.

### Changed (22 Dec): no JSON in saved column choices (team rule: a list gets its own table)
- **The columns a person chose for a report are rows** (migration `2026_12_22_000001_report_preference_columns_table`): `report_preferences.columns` → `report_preference_columns` (position, column_key). `ReportPreference::$columns` reads and writes the list as before. Every choice is converted; `down()` puts the JSON back (checked on a copy of a database: same lists).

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
