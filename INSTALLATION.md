# JCC.LK – JAYATHISSA LANKA ENTERPRISES (PVT) LTD.
## Installation & Deployment Guide

### System Requirements
- PHP **8.2+** with extensions: `pdo`, `pdo_mysql`, `mbstring`, `fileinfo`, `json`, `openssl`
- MySQL **5.7+ / 8.0+** or MariaDB **10.4+**
- Apache with `mod_rewrite` and `mod_headers` (XAMPP, Bluehost, cPanel shared hosting)

---

### 1. Local Setup (XAMPP)
1. Ensure the project folder is inside `htdocs`:
   ```
   D:\Chandila\XAMP\htdocs\jcc_bus_booking
   ```
2. Open **XAMPP Control Panel** and start **Apache** and **MySQL**.
3. Open **phpMyAdmin**: `http://localhost/phpmyadmin`
4. Click **Import** → choose:
   ```
   database/jcc_enterprise_db.sql
   ```
   Click **Go**. This creates the database `jcc_enterprise_db` with all tables, foreign keys, indexes, all 4 buses, independent routes/stops, exact schedules, English + Sinhala fare stages, 12 divisions, 13 FAQ categories, and clearly labelled demo records.
5. Check database credentials in `config/database.php`:
   - Default XAMPP: `DB_HOST = 127.0.0.1`, `DB_USER = root`, `DB_PASS = ''`, `DB_NAME = jcc_enterprise_db`
6. Open the website:
   - Public site: `http://localhost/jcc_bus_booking/`
   - Online booking: `http://localhost/jcc_bus_booking/booking.php`
   - ERP Login: `http://localhost/jcc_bus_booking/login.php`

### Default Super Admin Login
- **Email:** `admin@jcc.lk`
- **Password:** `Admin@JCC2026` *(change immediately after first login!)*

---

### 2. Optional Composer Packages (PDF, Excel XLSX, SMTP)
The system works immediately **without** Composer (using clean SpreadsheetML `.xls`, print-ready PDF, and PHP `mail()`). For native server-side `.pdf` / `.xlsx` / PHPMailer SMTP, run in the project root:
```bash
composer require dompdf/dompdf phpoffice/phpspreadsheet phpmailer/phpmailer
```

---

### 3. Production Hosting Setup (Bluehost / cPanel)
1. Create a MySQL database & user in **cPanel → MySQL Databases** and assign ALL privileges.
2. Import `database/jcc_enterprise_db.sql` via **phpMyAdmin**.
3. Upload the project files to `public_html/` (or a subdomain folder).
4. Update `config/database.php` (or set environment variables `JCC_DB_HOST`, `JCC_DB_NAME`, `JCC_DB_USER`, `JCC_DB_PASS`).
5. Ensure `uploads/` and subfolders are writable (`chmod 755`).
6. Keep `APP_ENV = 'production'` in `config/app.php`.
7. Force HTTPS in cPanel / SSL AutoSSL so cookies use `Secure`.
8. Log in to **ERP → Settings** and configure:
   - SMTP credentials
   - Payment gateway credentials (leave `Disabled` until verified)
   - Strong random `gps_webhook_token` for physical GPS trackers
   - Remove Demo Data (`Clear Demo Data` button under Super Admin Controls) once live!

---

### 4. Connecting Physical GPS Trackers
Configure your hardware tracker gateway to POST JSON or form data to:
```
POST https://www.jcc.lk/api/gps.php
Header: X-GPS-TOKEN: <your_configured_gps_webhook_token>
Body: {
  "device_id": "IMEI_OR_ID",
  "latitude": 7.5900,
  "longitude": 81.0300,
  "speed_kmh": 52.4,
  "journey_status": "moving"
}
```
Match `device_id` to the bus's `GPS Device ID` under **ERP → Bus Management → Status/GPS**.

---

### 5. Security Checklist Before Go-Live
- [ ] Change Super Admin password immediately
- [ ] Click **Clear Demo Data** in Settings once ready for live operations
- [ ] Replace placeholder `gps_webhook_token` with a long random secret
- [ ] Enable HTTPS/SSL on Bluehost
- [ ] Verify `config/`, `database/`, `includes/`, `models/`, `controllers/` return `403 Forbidden` via Apache `.htaccess`
- [ ] Schedule regular database backups (see `database/backup_restore.md`)
