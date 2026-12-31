MediTrack

Web-Based Clinic Appointment and Patient Queue Tracking System

MediTrack is a web-based system designed to help clinics manage patient appointments and queue operations more efficiently. It provides a centralized platform for patients, clinic staff, and administrators.

System Features

1. Patient Portal
- Patient registration and login.
- Online appointment booking.
- Appointment information and status tracking.
- Queue status monitoring.
- Visit history.
- In-system notifications.
- AI Assistant for portal guidance.

2. Clinic Staff Portal
- Patient information management.
- Appointment management.
- Patient check-in.
- Queue management.
- Notification management.

3. Admin Portal
- Staff account management.
- Doctor information management.
- Doctor schedule management.
- Appointment monitoring.
- Reports.

Technologies Used

- PHP
- MySQL
- HTML5
- CSS3
- JavaScript
- Bootstrap
- Laragon
- phpMyAdmin
- Google Gemini API

Installation and Setup

1. Install Laragon and start Apache and MySQL.
2. Clone or download this repository into the Laragon `www` directory.
3. Create a MySQL database named `meditrack`.
4. Import `database/meditrack.sql` using phpMyAdmin.
5. Copy `config/database.example.php` and rename the copy to `database.php`. Update the database credentials in the new file.
6. Create the private AI configuration file `config/ai_secret.php` and configure your Gemini API key.
7. Open the system through your local browser:

   `http://localhost/meditrack/`

Security Notes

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

System Interface Preview

MediTrack provides three dedicated portals for different user roles.

1. Patient Portal

Patients can book appointments, monitor queue status, review visit history, receive notifications, and access the AI Assistant.

![Patient Dashboard](assets/images/patient_dashboard.png)

2. Clinic Staff Portal

Clinic staff can manage patient information, appointments, patient check-ins, queue operations, and notifications.

![Clinic Staff Dashboard](assets/images/staff_dashboard.png)

3. Admin Portal

Administrators can manage clinic staff, doctor information, doctor schedules, appointments, and reports.

![Admin Dashboard](assets/images/admin_dashboard.png)



