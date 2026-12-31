-- phpMyAdmin SQL Dump
-- version 5.2.2
-- https://www.phpmyadmin.net/
--
-- Host: localhost:3306
-- Generation Time: Dec 30, 2026 at 09:06 AM
-- Server version: 8.4.3
-- PHP Version: 8.3.26

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `meditrack`
--

-- --------------------------------------------------------

--
-- Table structure for table `appointment`
--

CREATE TABLE `appointment` (
  `appointment_id` int NOT NULL,
  `patient_id` int NOT NULL,
  `doctor_id` int NOT NULL,
  `appointment_date` date NOT NULL,
  `appointment_time` time NOT NULL,
  `appointment_status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Pending',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP
) ;

--
-- Dumping data for table `appointment`
--

INSERT INTO `appointment` (`appointment_id`, `patient_id`, `doctor_id`, `appointment_date`, `appointment_time`, `appointment_status`, `created_at`) VALUES
(1, 1, 1, '2026-12-16', '09:00:00', 'Completed', '2026-12-15 01:26:40'),
(2, 1, 4, '2026-12-21', '09:00:00', 'Completed', '2026-12-18 17:53:15'),
(3, 1, 2, '2026-12-22', '09:00:00', 'Completed', '2026-12-18 18:11:29'),
(4, 1, 3, '2026-12-23', '09:00:00', 'Completed', '2026-12-18 18:23:34'),
(5, 2, 3, '2026-12-24', '09:00:00', 'Completed', '2026-12-21 22:41:34'),
(6, 1, 3, '2026-12-28', '07:00:00', 'Completed', '2026-12-28 09:39:30'),
(7, 5, 3, '2026-12-31', '08:00:00', 'Completed', '2026-12-28 15:01:54'),
(8, 3, 2, '2026-12-31', '10:00:00', 'Completed', '2026-12-30 09:59:35'),
(9, 4, 3, '2026-12-31', '08:00:00', 'Completed', '2026-12-30 16:01:20');

-- --------------------------------------------------------

--
-- Table structure for table `doctor`
--

CREATE TABLE `doctor` (
  `doctor_id` int NOT NULL,
  `doctor_name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `specialization` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `doctor_status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Active'
) ;

--
-- Dumping data for table `doctor`
--

INSERT INTO `doctor` (`doctor_id`, `doctor_name`, `specialization`, `doctor_status`) VALUES
(1, 'Dr. Ahmad Test', 'General Practitioner', 'Inactive'),
(2, 'Dr. Siti', 'Paediatrician', 'Active'),
(3, '	Dr. Daniel', 'Dermatologist', 'Active'),
(4, 'Dr. Farah', 'Cardiovascular Specialist', 'Inactive'),
(5, 'Dr Test', 'General Practitioner', 'Inactive');

-- --------------------------------------------------------

--
-- Table structure for table `doctor_schedule`
--

CREATE TABLE `doctor_schedule` (
  `schedule_id` int NOT NULL,
  `doctor_id` int NOT NULL,
  `available_date` date NOT NULL,
  `start_time` time NOT NULL,
  `end_time` time NOT NULL,
  `schedule_status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Available'
) ;

--
-- Dumping data for table `doctor_schedule`
--

INSERT INTO `doctor_schedule` (`schedule_id`, `doctor_id`, `available_date`, `start_time`, `end_time`, `schedule_status`) VALUES
(3, 1, '2026-12-16', '09:00:00', '13:00:00', 'Unavailable'),
(4, 2, '2026-12-16', '14:00:00', '17:00:00', 'Unavailable'),
(5, 3, '2026-12-16', '09:00:00', '12:00:00', 'Unavailable'),
(6, 4, '2026-12-21', '09:00:00', '13:00:00', 'Unavailable'),
(7, 2, '2026-12-22', '09:00:00', '12:00:00', 'Unavailable'),
(8, 3, '2026-12-23', '09:00:00', '12:00:00', 'Unavailable'),
(9, 3, '2026-12-24', '09:00:00', '22:00:00', 'Unavailable'),
(10, 3, '2026-12-28', '07:00:00', '12:40:00', 'Available'),
(11, 2, '2026-12-28', '08:00:00', '22:00:00', 'Available'),
(12, 3, '2026-12-29', '09:00:00', '10:00:00', 'Available'),
(13, 3, '2026-12-29', '10:00:00', '23:00:00', 'Available'),
(14, 3, '2026-12-28', '14:00:00', '16:00:00', 'Available'),
(15, 3, '2026-12-28', '16:00:00', '18:00:00', 'Available'),
(16, 2, '2026-12-30', '08:00:00', '10:00:00', 'Available'),
(17, 2, '2026-12-30', '10:00:00', '12:00:00', 'Available'),
(18, 2, '2026-12-30', '12:00:00', '13:00:00', 'Available'),
(19, 2, '2026-12-30', '14:00:00', '16:00:00', 'Available'),
(20, 2, '2026-12-30', '16:00:00', '18:00:00', 'Available'),
(21, 3, '2026-12-31', '08:00:00', '10:00:00', 'Available'),
(22, 3, '2026-12-31', '10:00:00', '12:00:00', 'Available'),
(23, 3, '2026-12-31', '12:00:00', '13:00:00', 'Available'),
(24, 3, '2026-12-31', '14:00:00', '16:00:00', 'Available'),
(25, 3, '2026-12-31', '16:00:00', '18:00:00', 'Available'),
(26, 2, '2026-12-31', '08:00:00', '10:00:00', 'Available'),
(27, 2, '2026-12-31', '10:00:00', '12:00:00', 'Available'),
(28, 2, '2026-12-31', '12:00:00', '13:00:00', 'Available'),
(29, 2, '2026-12-31', '14:00:00', '16:00:00', 'Available'),
(30, 2, '2026-12-31', '16:00:00', '18:00:00', 'Available');

-- --------------------------------------------------------

--
-- Table structure for table `notification`
--

CREATE TABLE `notification` (
  `notification_id` int NOT NULL,
  `user_id` int NOT NULL,
  `message` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `notification_type` varchar(30) COLLATE utf8mb4_unicode_ci NOT NULL,
  `sent_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `read_status` tinyint(1) NOT NULL DEFAULT '0'
) ;

--
-- Dumping data for table `notification`
--

INSERT INTO `notification` (`notification_id`, `user_id`, `message`, `notification_type`, `sent_at`, `read_status`) VALUES
(1, 1, 'Your appointment has been confirmed successfully. Your queue number is 1.', 'Appointment', '2026-12-18 18:28:44', 1),
(2, 3, 'New appointment request from Nur Amirah Test with 	Dr. Daniel on 24 Dec 2026 at 09:00 AM. Please review the appointment.', 'Appointment', '2026-12-21 22:41:34', 1),
(3, 4, 'Your appointment has been confirmed successfully. Your queue number is 1.', 'Appointment', '2026-12-21 22:50:14', 1),
(4, 3, 'New appointment request from Ahmad Hakimi with 	Dr. Daniel on 28 Dec 2026 at 07:00 AM. Please review the appointment.', 'Appointment', '2026-12-28 09:39:30', 1),
(5, 1, 'Your appointment has been confirmed successfully. Your queue number is 1.', 'Appointment', '2026-12-28 09:40:24', 1),
(6, 3, 'New appointment request from Ammar Rafiq Razak with 	Dr. Daniel on 31 Dec 2026 at 08:00 AM. Please review the appointment.', 'Appointment', '2026-12-28 15:01:54', 1),
(7, 7, 'Your appointment has been confirmed successfully. Your queue number is 1.', 'Appointment', '2026-12-28 15:03:48', 0),
(8, 5, 'Your appointment request with Dr. Siti on 31 Dec 2026 at 10:00 AM has been submitted successfully. Your current status is Pending.', 'Appointment', '2026-12-30 09:59:35', 1),
(9, 3, 'New appointment request from Ahmad Zamarul Mahmuda with Dr. Siti on 31 Dec 2026 at 10:00 AM. Please review the appointment.', 'Appointment', '2026-12-30 09:59:35', 0),
(10, 5, 'Your appointment has been confirmed successfully. Your queue number is 2.', 'Appointment', '2026-12-30 10:00:19', 1),
(11, 5, 'It is your turn. Please proceed to the clinic consultation area. Your queue number is 2.', 'Queue', '2026-12-30 10:00:29', 1),
(12, 5, 'Your consultation has been completed. Thank you for visiting our clinic.', 'Queue', '2026-12-30 10:00:34', 1),
(13, 6, 'Your appointment request with 	Dr. Daniel on 31 Dec 2026 at 08:00 AM has been submitted successfully. Your current status is Pending.', 'Appointment', '2026-12-30 16:01:20', 1),
(14, 3, 'New appointment request from Amirul Hassan Basri with 	Dr. Daniel on 31 Dec 2026 at 08:00 AM. Please review the appointment.', 'Appointment', '2026-12-30 16:01:20', 0),
(15, 8, 'New appointment request from Amirul Hassan Basri with 	Dr. Daniel on 31 Dec 2026 at 08:00 AM. Please review the appointment.', 'Appointment', '2026-12-30 16:01:20', 1),
(17, 6, 'Your appointment has been confirmed successfully. Your queue number is 3.', 'Appointment', '2026-12-30 16:03:47', 1),
(18, 6, 'It is your turn. Please proceed to the clinic consultation area. Your queue number is 3.', 'Queue', '2026-12-30 16:03:55', 1),
(19, 6, 'Your consultation has been completed. Thank you for visiting our clinic.', 'Queue', '2026-12-30 16:03:58', 1);

-- --------------------------------------------------------

--
-- Table structure for table `password_reset_tokens`
--

CREATE TABLE `password_reset_tokens` (
  `reset_id` int NOT NULL,
  `user_id` int NOT NULL,
  `token_hash` char(64) COLLATE utf8mb4_unicode_ci NOT NULL,
  `expires_at` datetime NOT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `patient`
--

CREATE TABLE `patient` (
  `patient_id` int NOT NULL,
  `user_id` int NOT NULL,
  `date_of_birth` date NOT NULL,
  `gender` varchar(10) COLLATE utf8mb4_unicode_ci NOT NULL,
  `address` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `patient`
--

INSERT INTO `patient` (`patient_id`, `user_id`, `date_of_birth`, `gender`, `address`) VALUES
(1, 1, '2002-06-15', 'Male', 'No. 12, Jalan Melati, Shah Alam, Selangor'),
(2, 4, '2002-05-15', 'Female', 'Shah Alam, Selangor'),
(3, 5, '2004-10-10', 'Male', 'Ayer Hitam, Johor'),
(4, 6, '2026-05-01', 'Male', 'Pasir Gudang'),
(5, 7, '2004-02-20', 'Male', 'Klang, Selangor');

-- --------------------------------------------------------

--
-- Table structure for table `queue`
--

CREATE TABLE `queue` (
  `queue_id` int NOT NULL,
  `appointment_id` int NOT NULL,
  `queue_date` date NOT NULL,
  `queue_number` int NOT NULL,
  `check_in_time` datetime NOT NULL,
  `queue_status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `called_time` datetime DEFAULT NULL,
  `completed_time` datetime DEFAULT NULL
) ;

--
-- Dumping data for table `queue`
--

INSERT INTO `queue` (`queue_id`, `appointment_id`, `queue_date`, `queue_number`, `check_in_time`, `queue_status`, `called_time`, `completed_time`) VALUES
(1, 1, '2026-12-16', 1, '2026-12-16 00:31:27', 'Completed', '2026-12-18 17:14:22', '2026-12-18 17:15:06'),
(2, 2, '2026-12-21', 1, '2026-12-18 17:55:48', 'Completed', '2026-12-18 17:58:00', '2026-12-18 17:58:15'),
(3, 3, '2026-12-22', 1, '2026-12-18 18:11:49', 'Completed', '2026-12-18 18:11:58', '2026-12-18 18:11:59'),
(7, 4, '2026-12-23', 1, '2026-12-18 18:28:44', 'Completed', '2026-12-18 18:32:25', '2026-12-18 18:32:25'),
(8, 5, '2026-12-24', 1, '2026-12-21 22:50:14', 'Completed', '2026-12-21 22:51:00', '2026-12-21 22:51:27'),
(9, 6, '2026-12-28', 1, '2026-12-28 09:40:24', 'Completed', '2026-12-28 09:40:39', '2026-12-28 09:40:50'),
(10, 7, '2026-12-31', 1, '2026-12-28 15:03:48', 'Completed', '2026-12-28 15:04:02', '2026-12-28 15:04:10'),
(11, 8, '2026-12-31', 2, '2026-12-30 10:00:19', 'Completed', '2026-12-30 10:00:29', '2026-12-30 10:00:34'),
(12, 9, '2026-12-31', 3, '2026-12-30 16:03:47', 'Completed', '2026-12-30 16:03:55', '2026-12-30 16:03:58');

-- --------------------------------------------------------

--
-- Table structure for table `user`
--

CREATE TABLE `user` (
  `user_id` int NOT NULL,
  `full_name` varchar(100) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `password_hash` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `phone_number` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `role` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL,
  `account_status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Active'
) ;

--
-- Dumping data for table `user`
--

INSERT INTO `user` (`user_id`, `full_name`, `email`, `password_hash`, `phone_number`, `role`, `account_status`) VALUES
(1, 'Ahmad Hakimi', 'ahmad.hakimi.test@gmail.com', '$2y$10$rkgrsZLYfse2o3zDB9iYAOg7vr5TU6FL/cm88xfznm0zZVkBgSS8O', '0123456789', 'Patient', 'Active'),
(2, 'MediTrack Administrator', 'admin@meditrack.com', '$2y$10$TM4PAlUjRtaNteATz2p3WOzSel20GYR1dl.tLR3xaB8szIuwg4Dje', '0123456789', 'Admin', 'Active'),
(3, 'Nur Aisyah Test', 'aisyah.staff@meditrack.com', '$2y$10$36CfICFsrqZTi3v2LZmFqeMIU9VAd4.JRbZAPUIaczkDf5H0Imd0y', '0123456789', 'Clinic Staff', 'Active'),
(4, 'Nur Amirah Test', 'amirah.test@gmail.com', '$2y$10$y5h/fFiUY54iWY5hI/kcTOOsjm1KaJ8myrOAxLCqaW449k8k1fsuS', '0134567890', 'Patient', 'Active'),
(5, 'Ahmad Zamarul Mahmuda', 'ahmadzamarul@gmail.com', '$2y$10$upD3g23KQXGEWD0TkPVTq.9PIIkciBUrwaP4cgxRr93vBhNuxWrG2', '01115159650', 'Patient', 'Active'),
(6, 'Amirul Hassan Basri', 'hassan@gmail.com', '$2y$10$ADErm/XLHGjHHqt54dMPpOp9KYsuaMwhJwweAMlbeSHPAgEZp4DHq', '01124084366', 'Patient', 'Active'),
(7, 'Ammar Rafiq Razak', 'AmmarRafiq@gmail.com', '$2y$10$xJFCwSY1mqDC6myYF22PBOLasiu.zdQ1EhHH9BmDH7HA7yKytWmjK', '01164508304', 'Patient', 'Active'),
(8, 'Nur Syuhada Syakila Binti Hamrul Hisham', 'Syuhada.staff@gmail.com', '$2y$10$fqnuPiDcFTuAxJadmYTY0uCZcCf2bCwAEVqVMBO7Ip.rPLtWZjXOG', '0163820420', 'Clinic Staff', 'Active');

-- --------------------------------------------------------

--
-- Table structure for table `visit_history`
--

CREATE TABLE `visit_history` (
  `visit_id` int NOT NULL,
  `appointment_id` int NOT NULL,
  `visit_date` date NOT NULL,
  `visit_status` varchar(20) COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'Completed'
) ;

--
-- Dumping data for table `visit_history`
--

INSERT INTO `visit_history` (`visit_id`, `appointment_id`, `visit_date`, `visit_status`) VALUES
(1, 3, '2026-12-18', 'Completed'),
(2, 4, '2026-12-18', 'Completed'),
(3, 5, '2026-12-21', 'Completed'),
(4, 6, '2026-12-28', 'Completed'),
(5, 7, '2026-12-28', 'Completed'),
(6, 8, '2026-12-30', 'Completed'),
(7, 9, '2026-12-30', 'Completed');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `appointment`
--
ALTER TABLE `appointment`
  ADD PRIMARY KEY (`appointment_id`),
  ADD KEY `fk_appointment_patient` (`patient_id`),
  ADD KEY `fk_appointment_doctor` (`doctor_id`);

--
-- Indexes for table `doctor`
--
ALTER TABLE `doctor`
  ADD PRIMARY KEY (`doctor_id`);

--
-- Indexes for table `doctor_schedule`
--
ALTER TABLE `doctor_schedule`
  ADD PRIMARY KEY (`schedule_id`),
  ADD KEY `fk_schedule_doctor` (`doctor_id`);

--
-- Indexes for table `notification`
--
ALTER TABLE `notification`
  ADD PRIMARY KEY (`notification_id`),
  ADD KEY `fk_notification_user` (`user_id`);

--
-- Indexes for table `password_reset_tokens`
--
ALTER TABLE `password_reset_tokens`
  ADD PRIMARY KEY (`reset_id`),
  ADD KEY `user_id` (`user_id`),
  ADD KEY `token_hash` (`token_hash`);

--
-- Indexes for table `patient`
--
ALTER TABLE `patient`
  ADD PRIMARY KEY (`patient_id`),
  ADD UNIQUE KEY `user_id` (`user_id`);

--
-- Indexes for table `queue`
--
ALTER TABLE `queue`
  ADD PRIMARY KEY (`queue_id`),
  ADD UNIQUE KEY `appointment_id` (`appointment_id`),
  ADD UNIQUE KEY `uq_queue_daily_number` (`queue_date`,`queue_number`);

--
-- Indexes for table `user`
--
ALTER TABLE `user`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `email` (`email`);

--
-- Indexes for table `visit_history`
--
ALTER TABLE `visit_history`
  ADD PRIMARY KEY (`visit_id`),
  ADD UNIQUE KEY `appointment_id` (`appointment_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `appointment`
--
ALTER TABLE `appointment`
  MODIFY `appointment_id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `doctor`
--
ALTER TABLE `doctor`
  MODIFY `doctor_id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `doctor_schedule`
--
ALTER TABLE `doctor_schedule`
  MODIFY `schedule_id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `notification`
--
ALTER TABLE `notification`
  MODIFY `notification_id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `password_reset_tokens`
--
ALTER TABLE `password_reset_tokens`
  MODIFY `reset_id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `patient`
--
ALTER TABLE `patient`
  MODIFY `patient_id` int NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=6;

--
-- AUTO_INCREMENT for table `queue`
--
ALTER TABLE `queue`
  MODIFY `queue_id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `user`
--
ALTER TABLE `user`
  MODIFY `user_id` int NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `visit_history`
--
ALTER TABLE `visit_history`
  MODIFY `visit_id` int NOT NULL AUTO_INCREMENT;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `appointment`
--
ALTER TABLE `appointment`
  ADD CONSTRAINT `fk_appointment_doctor` FOREIGN KEY (`doctor_id`) REFERENCES `doctor` (`doctor_id`) ON DELETE RESTRICT ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_appointment_patient` FOREIGN KEY (`patient_id`) REFERENCES `patient` (`patient_id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `doctor_schedule`
--
ALTER TABLE `doctor_schedule`
  ADD CONSTRAINT `fk_schedule_doctor` FOREIGN KEY (`doctor_id`) REFERENCES `doctor` (`doctor_id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `notification`
--
ALTER TABLE `notification`
  ADD CONSTRAINT `fk_notification_user` FOREIGN KEY (`user_id`) REFERENCES `user` (`user_id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `password_reset_tokens`
--
ALTER TABLE `password_reset_tokens`
  ADD CONSTRAINT `password_reset_tokens_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `user` (`user_id`) ON DELETE CASCADE;

--
-- Constraints for table `patient`
--
ALTER TABLE `patient`
  ADD CONSTRAINT `fk_patient_user` FOREIGN KEY (`user_id`) REFERENCES `user` (`user_id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `queue`
--
ALTER TABLE `queue`
  ADD CONSTRAINT `fk_queue_appointment` FOREIGN KEY (`appointment_id`) REFERENCES `appointment` (`appointment_id`) ON DELETE RESTRICT ON UPDATE CASCADE;

--
-- Constraints for table `visit_history`
--
ALTER TABLE `visit_history`
  ADD CONSTRAINT `fk_history_appointment` FOREIGN KEY (`appointment_id`) REFERENCES `appointment` (`appointment_id`) ON DELETE RESTRICT ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
