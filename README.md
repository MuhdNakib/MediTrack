## MediTrack

Web-Based Clinic Appointment and Patient Queue Tracking System

MediTrack is a web-based system designed to help clinics manage patient appointments and queue operations more efficiently. It provides a centralized platform for patients, clinic staff, and administrators.

## System Features

## Demo Access

MediTrack provides a centralized login page with role-based access control (RBAC).

Users are redirected to their respective dashboards based on their assigned roles.

### Available User Roles

| Role | Portal |
|---|---|
| Patient | Patient Dashboard |
| Clinic Staff | Clinic Staff Dashboard |
| Admin | Admin Dashboard |

**Login URL:** `http://localhost/meditrack/login.php`

Demo accounts can be created or configured locally for testing purposes.


## 1. Patient Portal
- Patient registration and login.
- Online appointment booking.
- Appointment information and status tracking.
- Queue status monitoring.
- Visit history.
- In-system notifications.
- AI Assistant for portal guidance.

## 2. Clinic Staff Portal
- Patient information management.
- Appointment management.
- Patient check-in.
- Queue management.
- Notification management.

## 3. Admin Portal
- Staff account management.
- Doctor information management.
- Doctor schedule management.
- Appointment monitoring.
- Reports.

## Technologies Used

- PHP
- MySQL
- HTML5
- CSS3
- JavaScript
- Bootstrap
- Laragon
- phpMyAdmin
- Google Gemini API

## System Requirements

Before installing MediTrack, ensure that your computer meets the following requirements:

## Software Requirements
- Windows 10 or Windows 11
- Laragon (Apache and MySQL)
- PHP 8.0 or later
- MySQL Database
- phpMyAdmin
- Modern web browser (Google Chrome, Microsoft Edge, or Firefox)
- Visual Studio Code (recommended)

## API Requirements
- Google Gemini API key for the AI Assistant feature
- Internet connection for AI Assistant functionality

## Project Dependencies
- PHP for server-side development
- MySQL for database management
- HTML5, CSS3, and JavaScript for the user interface
- Bootstrap for responsive interface components

## Installation and Setup

1. Install Laragon and start Apache and MySQL.
2. Clone or download this repository into the Laragon `www` directory.
3. Create a MySQL database named `meditrack`.
4. Import `database/meditrack.sql` using phpMyAdmin.
5. Copy `config/database.example.php` and rename the copy to `database.php`. Update the database credentials in the new file.
6. Create the private AI configuration file `config/ai_secret.php` and configure your Gemini API key.
7. Open the system through your local browser:

   `http://localhost/meditrack/`

## Security Notes

- Never upload API keys, passwords, or private credentials to GitHub.
- Keep `config/ai_secret.php` and `config/database.php` private.
- Use the provided example configuration files as references.
- This project is developed as an academic prototype.

Project Information

Project Name: MediTrack

Project Type: Web-Based Clinic Appointment and Patient Queue Tracking System

Development Environment: Localhost using Laragon

Database: MySQL

---

## System Interface Preview

MediTrack provides three dedicated portals for different user roles.

## 1. Patient Portal

Patients can book appointments, monitor queue status, review visit history, receive notifications, and access the AI Assistant.

![Patient Dashboard](assets/images/patient_dashboard.png)

## 2. Clinic Staff Portal

Clinic staff can manage patient information, appointments, patient check-ins, queue operations, and notifications.

![Clinic Staff Dashboard](assets/images/staff_dashboard.png)

## 3. Admin Portal

Administrators can manage clinic staff, doctor information, doctor schedules, appointments, and reports.

![Admin Dashboard](assets/images/admin_dashboard.png)


---

## Database Structure

MediTrack uses a centralized MySQL database consisting of nine related tables to manage user accounts, patient information, appointments, doctor schedules, queue operations, notifications, visit history, and password reset requests.

### Entity Relationship Diagram (ERD)

The following diagram illustrates the database entities and their relationships.

```mermaid
erDiagram
    USER ||--o| PATIENT : has
    USER ||--o{ NOTIFICATION : receives
    USER ||--o{ PASSWORD_RESET_TOKENS : requests

    PATIENT ||--o{ APPOINTMENT : books
    DOCTOR ||--o{ APPOINTMENT : assigned
    DOCTOR ||--o{ DOCTOR_SCHEDULE : has

    APPOINTMENT ||--o| QUEUE : generates
    APPOINTMENT ||--o| VISIT_HISTORY : records

    USER {
        int user_id PK
        string full_name
        string email UK
        string password_hash
        string phone_number
        string role
        string account_status
    }

    PATIENT {
        int patient_id PK
        int user_id FK
        date date_of_birth
        string gender
        string address
    }

    DOCTOR {
        int doctor_id PK
        string doctor_name
        string specialization
        string doctor_status
    }

    DOCTOR_SCHEDULE {
        int schedule_id PK
        int doctor_id FK
        date available_date
        time start_time
        time end_time
        string schedule_status
    }

    APPOINTMENT {
        int appointment_id PK
        int patient_id FK
        int doctor_id FK
        date appointment_date
        time appointment_time
        string appointment_status
        datetime created_at
    }

    QUEUE {
        int queue_id PK
        int appointment_id FK
        date queue_date
        int queue_number
        time check_in_time
        string queue_status
        time called_time
        time completed_time
    }

    NOTIFICATION {
        int notification_id PK
        int user_id FK
        string message
        string notification_type
        datetime sent_at
        string read_status
    }

    VISIT_HISTORY {
        int visit_id PK
        int appointment_id FK
        date visit_date
        string visit_status
    }

    PASSWORD_RESET_TOKENS {
        int reset_id PK
        int user_id FK
        string token_hash
        datetime expires_at
        datetime created_at
    }
```


