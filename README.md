# iquesters/report

Reports for the iquesters modules. Each module **describes** its reports (what the rows are, their columns, filters, totals and charts); this module shows every one of them on one page, the same way: summary cards, filters, quick filters, totals, charts, a table you can sort and choose the columns of, and downloads.

Without this module, the modules still show their few numbers on their own dashboards (`/dashboard/{module}`); with it, those dashboards get a *See the full report* link.

## What a report page has

- **Summary cards** (up to 3), the main one highlighted, e.g. *You can withdraw ₹12,400*.
- **Filters** in one row: the dates (This month … All time, or two dates of your own, in your time zone), the report's own selects (e.g. Event, Status), a search box.
- **Quick filters**: e.g. *Paid*, *Checked in*, *This month*, *Last year*.
- **Filtered totals**, e.g. Registrations 91 · People 240 · Checked in 54.
- **Charts**: a line over time, bars, a donut; point at a mark for its numbers, or *Show as a table*.
- **The table**: sort by a column, 25 a page, a row opens its details. **Columns** lets each person choose and order the columns (kept for them).
- **Select download**: CSV of the columns shown or of all of them, or *Print or save as PDF*.

## Install

```bash
composer require iquesters/report
php artisan migrate
php artisan report:seed
```

The menu gets **Report › Reports** for super-admins and organisation admins. Reports come from the installed modules: event (Registrations), commerce (Sales), payment (Payments, Online money).

## Who sees what

Hosts only: super-admins and people who administer an organisation. Every report reads only the organisations the person administers: the one chosen in the header, or all of theirs. A super-admin chooses an organisation first.

## Docs

- [Using reports](docs/user/reports.md)
- [Adding a report to a module](docs/developer/adding-a-report.md)
