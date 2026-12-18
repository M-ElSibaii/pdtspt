# Deploying release 2026-12

> **Deploy only after Mohamad confirms the production database update (categoryCode filled and object types updated). If deployed before, migration A would fill categoryCode from the old ENUM instead of the reviewed codes.**

This release has two changes:

1. **PDT categories.** A template's category is stored as a code from `00` to `40`
   in a new column, `productdatatemplates.categoryCode`. It replaces the old column
   `productdatatemplates.category` (a list of Portuguese names), which this deployment drops.
2. **Shared object types.** One object type (`constructionobjects`) can be used by many
   templates. New templates choose an existing Active object type. New versions and
   revisions keep the object type of their template. This change has no migration.

The site owner updates the production database before the deployment: the
`categoryCode` column is added and filled for every row, and the object types are
merged, with the unused ones set to InActive. This deployment installs the code that
uses that data, then removes the old category column.

## Before you start

**Back up the database.** Migration B drops a column, and that cannot be undone without the backup.

```
mysqldump --single-transaction --routines <database> > pdtspt_before_release-2026-12.sql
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

### Expected on production: the column already exists

On production, `categoryCode` already exists before `migrate` runs. It was added by hand
(`CHAR(2)` with the index `idx_pdt_categoryCode`) and filled for every row, and the old
`category` column is still there. This is the expected case, and it is tested:

- Migration A does not add the column or a second index, because they already exist.
  It never overwrites an existing code. It only fills rows whose `categoryCode` is still
  NULL (a template created after the SQL ran), then sets the column to `NOT NULL DEFAULT '00'`.
- No migration creates or fills a categories table. The category list is shipped in
  `config/pdt_categories.php`.
- Migration B then drops `category`, because every row has a code.
- Running `migrate` again changes nothing.

### If migration B stops with "Refusing to drop productdatatemplates.category"

The site stays in maintenance mode, and the old column is still there. Send the error
(it lists the row Ids) to the site owner. When those rows have a code, run
`php artisan migrate --force` again, then `php artisan optimize:clear` and `php artisan up`.

You can also bring the site back with `php artisan up` before then. The new code does not
use the old column, so it works with the column still present.

## Images are now named by GUID

`git pull` moves the template and property pictures from `public/img/<English name>.png` to
`public/img/pdt/<GUID>.png` and `public/img/property/<GUID>.png` (mapping in
`docs/image-guid-map.csv`). Nothing to run. Admin uploads in `public/img/pdt-uploads` and
`public/img/property-uploads` are not tracked and are not touched. Logos and other site
images stay in `public/img`. A picture now follows its record through renames.

## Checks after deployment

- `php artisan migrate:status` lists both migrations as **Ran**.
- The PDT list (`/dashboard`) shows a category for each template, and its Categories filter works.
- `GET /api/productDataTemplates` returns `category` as a two-digit code, plus
  `category_label_en` and `category_label_pt`.
- Admin → Create a PDT: the Object type list offers only Active object types.
- The page of an object type lists the templates that use it.

## Rolling back

- To undo only migration B: `php artisan migrate:rollback --step=1`. This re-creates the
  old `category` column and fills it from `categoryCode`. Each code becomes one old name,
  so the original names are not all restored exactly. Use the backup if you need them exactly.
- Rolling back migration A does nothing, on purpose: the column existed before the
  migration ran. To remove it on a non-production database, run
  `ALTER TABLE productdatatemplates DROP COLUMN categoryCode;`.
- The previous code needs the old `category` column. To go back to it, first undo
  migration B as above, or restore the backup, and then check out the previous release.
