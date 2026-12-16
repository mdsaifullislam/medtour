# 🏥 MedTour Services — Medical Tourism Management System

[![PHP Version](https://img.shields.io/badge/PHP-8.2%2B-777BB4?style=for-the-badge&logo=php&logoColor=white)](https://www.php.net/)
[![Database](https://img.shields.io/badge/MySQL-MariaDB-4479A1?style=for-the-badge&logo=mysql&logoColor=white)](https://www.mysql.com/)
[![Frontend](https://img.shields.io/badge/Vanilla_CSS-1572B6?style=for-the-badge&logo=css3&logoColor=white)](assets/css/style.css)
[![License](https://img.shields.io/badge/License-MIT-green?style=for-the-badge)](LICENSE)

MedTour Services is a comprehensive, multi-role web-based application designed to bridge the gap between world-class medical healthcare and international travel support. The system manages the complex lifecycle of medical tourism, combining patient registrations, specialist consultations, hospital bookings, accommodation reservations, transportation scheduling, and visa processing under a unified portal.

---

## 📌 Project Overview

When patients travel abroad for medical treatment, they face logistical hurdles beyond clinical care. MedTour Services solves this by providing:
1. **🏥 Premium Healthcare Coordination:** Seamless appointment booking with specialized doctors at JCI-accredited partner hospitals.
2. **🌍 End-to-End Travel Logistics:** Integrated booking systems for hotel stays, airport/hospital transport, and medical visa processing.
3. **🛡️ Dedicated Portals:** Tailored interfaces for Patients, Doctor Specialists, and System Administrators.

---

## 🛠️ Technology Stack

- **Backend:** PHP 8.2 or newer (session-based auth, prepared SQL statements). PHP 8.3+ is recommended — 8.2 security support ends in December 2026.
- **Database:** MySQL / MariaDB (Relational structure with cascade triggers)
- **Frontend:** HTML5, Modern Vanilla JavaScript, CSS3
- **CSS:** Hand-written vanilla CSS design system (`assets/css/style.css`); no CSS framework
- **Typography:** Inter (via Google Fonts)
- **Icons:** SVG icons & Emojis

---

## 🔑 Key Features by User Role

### 1. 🙋‍♂️ Patient Portal
- **Dashboard:** At-a-glance booking metrics for appointments, transport, visas, and hotels.
- **Service Bookings:**
  - **Hospital Booking:** Schedule clinical consultations with specialist doctors.
  - **Hotel Booking:** Find and reserve accommodation close to partner hospitals.
  - **Transportation:** Book airport pickups, private cabs, or medical transport.
  - **Visa Assistance:** Request processing support for medical entry visas.
- **Booking Overview:** Access, review, and track status (`pending`, `confirmed`, `completed`, `cancelled`) for all active bookings.

### 2. 👨‍⚕️ Doctor Portal
- **Professional Overview:** Highlight doctor specialization, experience, and custom consultation fee structures.
- **Appointment Management:** View patient bookings, check patient details, and process appointment statuses.
- **Schedule Tracker:** Keep track of total appointments and upcoming patient check-ups.

### 3. 🛡️ Administrative Portal
- **Logistics Control Center:** Complete oversight of all patient transport requests, hotel bookings, hospital visits, and visa applications.
- **Status Approvals:** Power to change bookings status and process actions.
- **Account Registration:** Provision and register new admin accounts or verify medical doctor profiles.

---

## 📊 Database Schema (ER Diagram)

The system is built on a highly normalized relational database model designed to guarantee data integrity through foreign keys and cascading operations.

> **Note:** `treatments`, `bookings`, `payments`, and `reviews` exist in the schema (`database/mt_db.sql`) but no application code reads or writes them yet — they are planned tables, not live features. Live bookings use `appointments`, `hotel_bookings`, `transport_bookings`, and `visa_bookings`.

```mermaid
erDiagram
    USERS {
        int id PK
        varchar name
        varchar email UK
        varchar password
        enum role
        tinyint status
        timestamp created_at
    }
    PATIENTS {
        int id PK
        int user_id FK
        varchar phone
        varchar country
        varchar passport_no
        timestamp created_at
    }
    DOCTORS {
        int id PK
        int user_id FK
        varchar specialization
        int experience
        decimal consultation_fee
        timestamp created_at
    }
    HOSPITALS {
        int id PK
        varchar name
        varchar location
        text description
        timestamp created_at
    }
    TREATMENTS {
        int id PK
        int hospital_id FK
        varchar treatment_name
        decimal cost
        varchar duration
        timestamp created_at
    }
    APPOINTMENTS {
        int id PK
        int patient_id FK
        int doctor_id FK
        int hospital_id FK
        date appointment_date
        enum status
        timestamp created_at
    }
    BOOKINGS {
        int id PK
        int patient_id FK
        int treatment_id FK
        date booking_date
        enum status
        timestamp created_at
    }
    PAYMENTS {
        int id PK
        int booking_id FK
        decimal amount
        enum payment_method
        enum payment_status
        timestamp paid_at
        timestamp created_at
    }
    HOTELS {
        int id PK
        varchar name
        varchar location
        int stars
        text description
        timestamp created_at
    }
    ADMIN_LOGS {
        int id PK
        int admin_id FK
        text action
        timestamp created_at
    }
    HOTEL_BOOKINGS {
        int id PK
        int patient_id FK
        int hotel_id FK
        varchar hotel_name
        date checkin_date
        date checkout_date
        int num_guests
        varchar room_type
        enum status
        timestamp created_at
    }
    TRANSPORT_BOOKINGS {
        int id PK
        int patient_id FK
        varchar transport_type
        varchar pickup_location
        varchar destination
        date date
        time time
        enum status
        timestamp created_at
    }
    VISA_BOOKINGS {
        int id PK
        int patient_id FK
        varchar visa_type
        varchar country
        varchar passport_number
        date application_date
        enum status
        timestamp created_at
    }
    REVIEWS {
        int id PK
        int patient_id FK
        int doctor_id FK
        int rating
        text comment
        timestamp created_at
    }

    USERS ||--o| PATIENTS : "registers as"
    USERS ||--o| DOCTORS : "registers as"
    PATIENTS ||--o{ APPOINTMENTS : "books"
    PATIENTS ||--o{ BOOKINGS : "submits"
    PATIENTS ||--o{ HOTEL_BOOKINGS : "reserves"
    PATIENTS ||--o{ TRANSPORT_BOOKINGS : "arranges"
    PATIENTS ||--o{ VISA_BOOKINGS : "applies"
    PATIENTS ||--o{ REVIEWS : "writes"
    DOCTORS ||--o{ APPOINTMENTS : "attends"
    DOCTORS ||--o{ REVIEWS : "receives"
    HOSPITALS ||--o{ TREATMENTS : "offers"
    HOSPITALS ||--o{ APPOINTMENTS : "hosts"
    HOTELS ||--o{ HOTEL_BOOKINGS : "hosts"
    USERS ||--o{ ADMIN_LOGS : "records"
    TREATMENTS ||--o{ BOOKINGS : "associated_with"
    BOOKINGS ||--o| PAYMENTS : "billed_by"
```

---

## 📂 Project Structure

Key files and folders in this repository:

```text
├── actions/                  # State-changing POST form handlers (login, register, bookings)
├── admin/                    # Administrator control center & management interfaces
├── assets/                   # Static assets (CSS styles, optimized images)
│   ├── css/style.css         # Custom modern Vanilla CSS design system
│   └── images/               # High-resolution optimized illustrations & logo
├── config/                   # Env loader, system constants & database connection singleton
├── database/                 # Schema migrations & SQL dumps (mt_db.sql)
├── docs/                     # Architectural documentation & operational manuals
├── doctor/                   # Physician clinical appointment & consultation portals
├── includes/                 # Reusable layout components, auth guards, CSRF & flash helpers
├── logs/                     # System event & security audit log files
├── patient/                  # Patient dashboard, booking management & service forms
├── public/                   # Public-facing views (landing, services, help, unified login, signup)
│   ├── index.php             # Main landing page
│   ├── services.php          # Services catalog
│   ├── help.php              # FAQs & support center
│   ├── login.php             # Unified common login (Admin, Doctor, Patient)
│   └── signup_*.php          # User registration flows
├── .env.example              # Environment template (copy to .env; never commit .env)
├── .htaccess                 # Apache rewrite engine & legacy URL compatibility routing
├── LICENSE                   # MIT license
├── index.php                 # Root application router
└── README.md                 # Project documentation
```

---

## 🚀 Installation & Setup Guide

To run MedTour Services locally, follow these steps:

### Prerequisites
You need **PHP 8.2 or newer** (8.3+ recommended) with the `pdo_mysql` extension, plus MySQL/MariaDB. Make sure you have a local web server environment installed:
- **Windows:** XAMPP or WAMP
- **macOS:** MAMP
- **Linux:** LAMP Stack (Apache, MySQL, PHP)

### Step 1: Clone or Place the Project
Clone this repository or download the source code and place it inside the document root of your local server:
- For XAMPP / LAMPP: `/opt/lampp/htdocs/medtour` or `C:\xampp\htdocs\medtour`

### Step 2: Set Up MySQL Database
1. Start **Apache** and **MySQL** services from your XAMPP/LAMPP control panel.
2. Open your web browser and navigate to **phpMyAdmin** (`http://localhost/phpmyadmin`).
3. Click on the **Databases** tab, enter `mt_db` in the Database name field, and click **Create**.
4. Select the newly created `mt_db` database, click on the **Import** tab.
5. Click **Choose File** and select the database file: `database/mt_db.sql` inside this project.
6. Click **Import** (or **Go**) at the bottom to build the schema tables. The dump contains schema only — no seed rows (see Step 4).
7. Create a least-privilege database user for the app instead of connecting as MySQL `root` (adjust the password; use the same values in Step 3):

   ```sql
   CREATE USER 'medtour_app'@'localhost' IDENTIFIED BY 'change-me-to-a-strong-password';
   GRANT SELECT, INSERT, UPDATE, DELETE ON mt_db.* TO 'medtour_app'@'localhost';
   ```

### Step 3: Configure Environment Variables
Database credentials are read from environment variables — they are not hardcoded. Copy the template and fill in your values:

```bash
cp .env.example .env
```

Set at least `DB_USER` and `DB_PASS` (plus `DB_HOST`/`DB_PORT`/`DB_NAME` if they differ from the defaults). For local development keep `APP_ENV=local`; an explicitly empty `DB_PASS=` is tolerated only outside production. In production set `APP_ENV=production` and provide a non-empty `DB_PASS` — the app refuses to start otherwise. Prefer setting real server/hosting-panel environment variables over a `.env` file; if you use a file, keep it out of the web root where possible (`MEDTOUR_ENV_FILE` can point to its path) and never commit it (`.env` is gitignored and denied by `.htaccess`).

### Step 4: Add Reference Data (Hospitals & Hotels)
A fresh import has nothing to book: there is no seed data for hospitals or hotels. After creating an admin account (sign-up page), add partner hospitals from the admin portal (**Admin → Hospitals**). Hotels have no admin screen yet, so insert them directly, e.g.:

```sql
INSERT INTO hotels (name, location, stars, description)
VALUES ('Example Hotel', 'Example City', 4, 'Recovery stay near partner hospitals.');
```

### Step 5: Run the Application
1. Open your web browser.
2. Navigate to: `http://localhost/medtour/index.php`
3. You should see the homepage running with statistics read dynamically from the database.

---

## 💡 Quick Test Guide

1. **Sign Up & Sign In:** Use the header "Login" link (`login.php`) to sign into any account (Patient, Doctor, or Admin). The system automatically routes you to the appropriate dashboard.
2. **Bookings Flow:** Once logged in as a patient, select any service (e.g. transport) and fill in the booking details.
3. **Approval Flow:** Log in as an Administrator (`login.php`) to see the newly submitted booking, update its status, or delete records.

---

## 📄 License

This project is licensed under the MIT License — see the [LICENSE](LICENSE) file. Feel free to use and adapt this system for educational or real-world project scenarios.
