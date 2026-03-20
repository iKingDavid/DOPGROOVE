# Marriage Registry (LAN) — Mini Web App (PHP + MySQL)

A lightweight, LAN-only marriage registry system with:

- User accounts (Admin / Clerk)
- Marriage registrations (auto Reg No)
- Invoice generation (auto Invoice No + line items)
- Payment recording (auto receipt generation)
- WhatsApp Outbox (manual copy/send; no API needed) + optional Twilio SMS/WhatsApp sending
- Printable invoice / receipt / certificate (print or “Save as PDF”)
- CSV exports + SQL data dump backup

## Requirements

- PHP 8.x (XAMPP/WAMP/Laragon)
- MySQL/MariaDB
- A browser on the LAN

## Quick setup (recommended)

1. Copy this folder into your server web root:
   - XAMPP: `C:\xampp\htdocs\marriage-registry`
2. Edit `config/app.php` with your DB credentials, org name, fees, and (optional) BASE_URL.
3. Start Apache + MySQL.
4. Open: `http://localhost/marriage-registry/install.php`
5. Login:
   - Username: `admin`
   - Password: `admin123` (change it immediately in **Users**)

## LAN access

From another device on the same network:

- Find the host PC’s IP address (e.g. `192.168.0.50`)
- Open: `http://192.168.0.50/marriage-registry`

> Tip: If you use notification links, set `BASE_URL` in `config/app.php` to match the LAN URL.

## SMS / WhatsApp notifications

Default mode is **Outbox** (manual send/copy) which works even without internet.

If you want automatic sending:
- Set `NOTIFY_PROVIDER` to `twilio` in `config/app.php`
- Add your Twilio credentials
- (WhatsApp requires Twilio WhatsApp setup and internet access)

## Backup

- Use **Backup** page for CSV exports and a quick SQL data dump.
- For full backups, use phpMyAdmin Export or `mysqldump`.

## Notes

- This is designed for LAN use. If you expose it to the internet, add stronger security controls.


## Certificate template
Edit `config/app.php` and set `CERT_PREFIX` (e.g. `ASKMA/KMS/AS`). The certificate number will print like: `ASKMA/KMS/AS/001/2026`.


## Deleting registrations
- Admins can delete a registration from **Registrations** (and it will also remove related invoices/receipts).
- A confirmation prompt is shown before deletion.


## Certificate/Licence reminders (Signing only)
For **Signing** records, the system can remind clients to come for their certificate/licence.

- **Ready date** = Marriage date + `CERT_REMINDER_DAYS` (default **21**)
- **Reminder date** = Ready date − `CERT_REMINDER_LEAD_DAYS` (default **3**)

### Manual (inside the app)
- Go to **Registrations** → open a **Signing** record → click **Send reminder now**.
- Or go to **Outbox** to copy and send queued WhatsApp messages.

### Automatic (recommended) — Windows Task Scheduler
Run the CLI task daily (e.g., 8:00 AM):

- Program/script: `C:\xampp\php\php.exe`
- Add arguments: `-f C:\xampp\htdocs\marriage-registry\tasks\cert_due_cli.php`

Edit timing in `config/app.php`:
- `CERT_REMINDER_DAYS`
- `CERT_REMINDER_LEAD_DAYS`

(A backward-compatible alias `CERT_READY_AFTER_DAYS` also exists.)
