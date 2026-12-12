# CareShield — Smart Immunization Management System

A full-stack **Child and Adult Vaccination Schedule Tracker** built with **PHP, MySQL, Bootstrap 5, Chart.js**, a self-contained **pure-PHP QR Code library**, and a **pure-PHP PDF certificate generator**.

---

## Key Features
- **Role-Based Access Control (RBAC)**: Supports `Parent`, `Adult Patient`, `Doctor (Healthcare Professional)`, and `Admin`.
- **Healthcare Professional Verification Gate**: Only verified licensed doctors/clinicians can record administered vaccines or issue official QR vaccination certificates.
- **Approved Configurable Schedules**: Includes **United States (CDC 2025 Child & Adult)** and **India (MoHFW UIP 2025)** schedules, configurable by admins.
- **Automatic Age & Due-Date Calculator**: Computes age from DOB and classifies doses as `Completed`, `Due`, `Upcoming`, `Overdue`, or `Missed` (including minimum series intervals).
- **Clinic Vaccine Inventory**: Tracks vials, doses per vial, available doses, low-stock alerts, near-expiry/expired alerts, and auto-deducts doses on verified administration.
- **Appointments & Automated Email Reminders**: Book/confirm/cancel visits, run reminder scans (`admin_dashboard.php` or `cron_reminders.php`), and inspect the outbox log.
- **QR Code Certificates & PDF Export**: Generates scannable SVG/PNG QR codes, HMAC-SHA256 verification IDs, public verification portal (`verify_certificate.php`), and downloadable `.pdf` certificates.

---

## Project Folder Structure
```text
smart-immunization-system/
├── config/
│   ├── config.php              # App constants, URL helper, supported schedules
│   ├── database.php            # PDO MySQL connection + demo bcrypt initializer
│   └── mail.php                # Email & clinic settings loader
├── database/
│   └── smart_immunization.sql  # Full MySQL schema (11 tables) + seed data
├── includes/
│   ├── auth.php                # Session security, CSRF, password hashing, RBAC
│   ├── functions.php           # Age calculator, due-date engine, inventory sync
│   ├── mailer.php              # Automated reminder & alert engine
│   ├── qr_helper.php           # QR generation & HMAC signature helper
│   ├── pdf_helper.php          # Pure-PHP PDF 1.4 generator with vector QR
│   ├── header.php              # Responsive medical navbar
│   └── footer.php              # Footer + Bootstrap & Chart.js
├── libs/phpqrcode/qrlib.php    # Pure-PHP ISO/IEC 18004 QR Code library
├── assets/css/style.css        # White & light-blue medical UI theme
├── assets/js/app.js            # Live age preview, table filters, dose math
├── uploads/qrcodes/            # Generated QR code SVG/PNG files
├── index.php                   # 1. Home Page
├── about.php                   # 2. About Us
├── register.php                # 3. User Registration
├── login.php                   # 4. Login Page
├── dashboard.php               # 5. Patient Dashboard
├── add_patient.php             # 6. Add / Edit Patient Page
├── schedule.php                # 7. Vaccination Schedule Page
├── inventory.php               # 8. Vaccine Inventory Page
├── appointments.php            # 9. Appointment Page
├── history.php                 # 10. Vaccination History Page
├── certificate.php             # 11. QR Certificate Page (+ PDF Download)
├── verify_certificate.php      # Public QR Verification Portal
├── admin_dashboard.php         # 12. Admin Dashboard
├── contact.php                 # 13. Contact Us
├── cron_reminders.php          # CLI/Web Automated Reminder Runner
├── profile.php                 # User Profile & Password Management
├── logout.php                  # Secure Logout
└── tests/verify_logic.php      # Automated PHP verification script
```

---

## Step-by-Step Setup Instructions Using XAMPP (Windows)

### Step 1: Copy Project into XAMPP `htdocs`
1. Copy the entire `smart-immunization-system` folder into:
   `C:\xampp\htdocs\smart-immunization-system`

### Step 2: Start Apache & MySQL in XAMPP
1. Open **XAMPP Control Panel**.
2. Click **Start** next to **Apache**.
3. Click **Start** next to **MySQL**.

### Step 3: Import the MySQL Database
1. Open your browser and go to: `http://localhost/phpmyadmin`
2. Click the **Import** tab (or **SQL** tab).
3. Select `C:\xampp\htdocs\smart-immunization-system\database\smart_immunization.sql` and click **Import / Go**.
4. Verify that the database `smart_immunization_db` was created with all tables (`users`, `patients`, `vaccines`, `vaccination_schedules`, `vaccine_inventory`, `appointments`, `vaccination_records`, `certificates`, `reminders`, `clinic_settings`, `contact_messages`).

### Step 4: Configure Database Connection (Optional)
- `config/database.php` defaults to XAMPP standard settings:
  - Host: `127.0.0.1`
  - Port: `3306`
  - Database: `smart_immunization_db`
  - Username: `root`
  - Password: `""` (empty)
- Update `config/database.php` only if your MySQL root user has a custom password.

### Step 5: Launch the Website
Open your browser and visit:
`http://localhost/smart-immunization-system/`

---

## Demo Accounts for Testing
All pre-seeded demo accounts use the password **`Demo@1234`** (automatically hashed with PHP `password_hash()` bcrypt on first database connection; or use the one-click autofill buttons on `login.php`):

| Role | Email | Password | Capabilities |
|---|---|---|---|
| **Parent** | `parent@careshield.local` | `Demo@1234` | Manage children, view US/IN schedules, book appointments, download verified QR certificates |
| **Adult Patient** | `adult@careshield.local` | `Demo@1234` | Track adult vaccines (Flu, Tdap, Shingrix 50+, etc.), book appointments, view QR certificates |
| **Verified Doctor (US)** | `doctor@careshield.local` | `Demo@1234` | Administer & verify doses, deduct inventory, confirm appointments, issue official QR certificates |
| **Verified Doctor (IN)** | `doctor.in@careshield.local` | `Demo@1234` | Verified clinician for India UIP patients |
| **Administrator** | `admin@careshield.local` | `Demo@1234` | Verify doctor licenses, edit schedules, run email reminder scans, manage inventory & reports |

---

## Testing Automated Reminders & Verification Script
- **In Browser (Admin):** Log in as Admin → **Admin Panel** → click **Run Automated Reminder Scan** → check **Reminders & Settings** tab.
- **Via XAMPP CLI:**
  ```powershell
  C:\xampp\php\php.exe C:\xampp\htdocs\smart-immunization-system\tests\verify_logic.php
  C:\xampp\php\php.exe C:\xampp\htdocs\smart-immunization-system\cron_reminders.php
  ```
- **QR Verification Test:** Visit `http://localhost/smart-immunization-system/verify_certificate.php?vid=VER-8A4F29C1D7B3E052`.
