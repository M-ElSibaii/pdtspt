# Deploying the PDT category change

> **Deploy only after Mohamad confirms the production database update (categoryCode filled and object types updated). If deployed before, migration A would fill categoryCode from the old ENUM instead of the reviewed codes.**

This release changes how a template's category is stored. The new column
`productdatatemplates.categoryCode` (a code from `00` to `40`) replaces the old column
`productdatatemplates.category` (a list of Portuguese names).

The site owner has already added `categoryCode` to the production database and filled it
for every row. This deployment installs the code that uses it, then removes the old column.

## Before you start

**Back up the database.** Migration B drops a column, and that cannot be undone without the backup.

```
mysqldump --single-transaction --routines <database> > pdtspt_before_categories.sql
```

## Steps

```
git pull
composer install --no-dev --optimize-autoloader
php artisan down
php artisan migrate --force     # A is a no-op on production, B drops the old column
php artisan optimize:clear
php artisan up
```

## What `migrate` does

The release has two migrations, and they run in this order:

1. **`2026_12_18_120000_add_category_code_to_productdatatemplates` (A).** On production this
   changes nothing in the data. The column already exists, so it is not added again, and no
   code that is already filled in is overwritten. Rows that still have no code (for example
   a template created after the column was added) get one from the old category, or `00`.
   The column then becomes `NOT NULL DEFAULT '00'`.
2. **`2026_12_18_120100_drop_legacy_category_from_productdatatemplates` (B).** This drops the
   old `category` column. It first checks that every row has a valid two-digit code. If one
   doesn't, it stops with an error that names the rows, and changes nothing.

### If migration B stops with "Refusing to drop productdatatemplates.category"

The site stays in maintenance mode, and the old column is still there. Send the error
(it lists the row Ids) to the site owner. When those rows have a code, run
`php artisan migrate --force` again, then `php artisan optimize:clear` and `php artisan up`.

You can also bring the site back with `php artisan up` before then. The new code does not
use the old column, so it works with the column still present.

## Checks after deployment

- `php artisan migrate:status` lists both migrations as **Ran**.
- The PDT list (`/dashboard`) shows a category for each template, and its Categories filter works.
- `GET /api/productDataTemplates` returns `category` as a two-digit code, plus
  `category_label_en` and `category_label_pt`.

## Rolling back

- To undo only migration B: `php artisan migrate:rollback --step=1`. This re-creates the
  old `category` column and fills it from `categoryCode`. Each code becomes one old name,
  so the original names are not all restored exactly. Use the backup if you need them exactly.
- Rolling back migration A does nothing, on purpose: the column existed before the
  migration ran. To remove it on a non-production database, run
  `ALTER TABLE productdatatemplates DROP COLUMN categoryCode;`.
- The previous code needs the old `category` column. To go back to it, first undo
  migration B as above, or restore the backup, and then check out the previous release.
