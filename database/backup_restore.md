# Database Backup & Restore Guide (`jcc_enterprise_db`)

## Option A: Using phpMyAdmin (Recommended for Shared Hosting)
### Backup
1. Log in to **phpMyAdmin**.
2. Select **`jcc_enterprise_db`** from the left sidebar.
3. Click **Export** → choose **Quick** (or **Custom** to include `DROP TABLE IF EXISTS`).
4. Format: **SQL** → click **Export**.
5. Store the downloaded `.sql` file securely off-server (e.g. encrypted cloud drive).

### Restore
1. Select or create **`jcc_enterprise_db`** with collation `utf8mb4_unicode_ci`.
2. Click **Import** → choose your `.sql` backup file.
3. Click **Go** and verify row counts match.

## Option B: Using Command Line (`mysqldump` / `mysql`)
### Backup
```bash
mysqldump -u root -p --single-transaction --routines --triggers --default-character-set=utf8mb4 jcc_enterprise_db > jcc_backup_YYYYMMDD.sql
```
### Restore
```bash
mysql -u root -p --default-character-set=utf8mb4 jcc_enterprise_db < jcc_backup_YYYYMMDD.sql
```

## Backing Up Uploaded Files
Also archive the `uploads/` folder (receipts, compliance PDFs, fleet photos, staff photos, branding logo) weekly alongside your SQL backups.
