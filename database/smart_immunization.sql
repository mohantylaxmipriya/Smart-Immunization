-- ============================================================================
-- Smart Immunization Management System - MySQL Database Schema & Sample Data
-- Compatible with MySQL 5.7+ / MariaDB 10.4+ (XAMPP)
-- ============================================================================

CREATE DATABASE IF NOT EXISTS `smart_immunization_db`
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE `smart_immunization_db`;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS `reminders`;
DROP TABLE IF EXISTS `certificates`;
DROP TABLE IF EXISTS `vaccination_records`;
DROP TABLE IF EXISTS `appointments`;
DROP TABLE IF EXISTS `vaccine_inventory`;
DROP TABLE IF EXISTS `vaccination_schedules`;
DROP TABLE IF EXISTS `vaccines`;
DROP TABLE IF EXISTS `patients`;
DROP TABLE IF EXISTS `contact_messages`;
DROP TABLE IF EXISTS `clinic_settings`;
DROP TABLE IF EXISTS `users`;

SET FOREIGN_KEY_CHECKS = 1;

-- ----------------------------------------------------------------------------
-- 1. users: Parents, Adult Patients, Doctors (Healthcare Professionals), Admins
-- ----------------------------------------------------------------------------
CREATE TABLE `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `full_name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('parent', 'adult', 'doctor', 'admin') NOT NULL DEFAULT 'parent',
  `phone` VARCHAR(30) DEFAULT NULL,
  `license_number` VARCHAR(60) DEFAULT NULL COMMENT 'Required for verified healthcare professionals',
  `specialization` VARCHAR(100) DEFAULT NULL,
  `is_verified` TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Doctors require admin credential verification before administering/issuing certificates',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_email` (`email`),
  KEY `idx_users_role` (`role`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 2. patients: Child and Adult Patient Profiles
-- ----------------------------------------------------------------------------
CREATE TABLE `patients` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED NOT NULL COMMENT 'Owning parent or adult user account',
  `patient_code` VARCHAR(30) NOT NULL,
  `full_name` VARCHAR(120) NOT NULL,
  `patient_type` ENUM('child', 'adult') NOT NULL DEFAULT 'child',
  `date_of_birth` DATE NOT NULL,
  `gender` ENUM('Male', 'Female', 'Other') NOT NULL,
  `blood_group` ENUM('A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-', 'Unknown') NOT NULL DEFAULT 'Unknown',
  `country_code` VARCHAR(10) NOT NULL DEFAULT 'US' COMMENT 'Approved national immunization schedule code (US, IN)',
  `contact_phone` VARCHAR(30) NOT NULL,
  `contact_email` VARCHAR(150) NOT NULL,
  `address` TEXT DEFAULT NULL,
  `allergies` TEXT DEFAULT NULL,
  `medical_notes` TEXT DEFAULT NULL,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_patients_code` (`patient_code`),
  KEY `idx_patients_user` (`user_id`),
  KEY `idx_patients_type_country` (`patient_type`, `country_code`),
  CONSTRAINT `fk_patients_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_patients_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. vaccines: Master Vaccine Catalog
-- ----------------------------------------------------------------------------
CREATE TABLE `vaccines` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(30) NOT NULL,
  `name` VARCHAR(150) NOT NULL,
  `short_name` VARCHAR(40) NOT NULL,
  `disease_prevented` VARCHAR(255) NOT NULL,
  `target_group` ENUM('child', 'adult', 'both') NOT NULL DEFAULT 'both',
  `route` VARCHAR(60) NOT NULL,
  `standard_dosage` VARCHAR(50) NOT NULL,
  `description` TEXT DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_vaccines_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 4. vaccination_schedules: Approved Configurable Schedules by Country & Age
-- ----------------------------------------------------------------------------
CREATE TABLE `vaccination_schedules` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `vaccine_id` INT UNSIGNED NOT NULL,
  `country_code` VARCHAR(10) NOT NULL DEFAULT 'US',
  `schedule_source` VARCHAR(150) NOT NULL,
  `age_group` ENUM('child', 'adult') NOT NULL,
  `dose_number` INT UNSIGNED NOT NULL DEFAULT 1,
  `dose_label` VARCHAR(80) NOT NULL,
  `recommended_age_days` INT UNSIGNED NOT NULL COMMENT 'Days from Date of Birth',
  `grace_window_days` INT UNSIGNED NOT NULL DEFAULT 30 COMMENT 'Days after recommended date before marked Overdue',
  `missed_after_days` INT UNSIGNED NOT NULL DEFAULT 120 COMMENT 'Days after recommended date before marked Missed / Catch-up',
  `min_interval_days` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Minimum days after previous dose',
  `is_mandatory` TINYINT(1) NOT NULL DEFAULT 1,
  `notes` VARCHAR(255) DEFAULT NULL,
  `updated_by` INT UNSIGNED DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_sched_country_group` (`country_code`, `age_group`, `is_active`),
  KEY `idx_sched_vaccine` (`vaccine_id`),
  CONSTRAINT `fk_sched_vaccine` FOREIGN KEY (`vaccine_id`) REFERENCES `vaccines` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_sched_updater` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 5. vaccine_inventory: Clinic Stock, Vials, Doses, Batches & Expiry Tracking
-- ----------------------------------------------------------------------------
CREATE TABLE `vaccine_inventory` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `vaccine_id` INT UNSIGNED NOT NULL,
  `manufacturer` VARCHAR(120) NOT NULL,
  `batch_number` VARCHAR(60) NOT NULL,
  `expiry_date` DATE NOT NULL,
  `vials_count` INT UNSIGNED NOT NULL DEFAULT 0,
  `doses_per_vial` INT UNSIGNED NOT NULL DEFAULT 1,
  `available_doses` INT UNSIGNED NOT NULL DEFAULT 0,
  `low_stock_threshold` INT UNSIGNED NOT NULL DEFAULT 15,
  `storage_location` VARCHAR(100) DEFAULT 'Cold Chain Unit A (2-8°C)',
  `status` ENUM('available', 'low_stock', 'expired', 'depleted') NOT NULL DEFAULT 'available',
  `added_by` INT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_inventory_batch` (`vaccine_id`, `batch_number`),
  KEY `idx_inventory_expiry` (`expiry_date`),
  KEY `idx_inventory_status` (`status`),
  CONSTRAINT `fk_inv_vaccine` FOREIGN KEY (`vaccine_id`) REFERENCES `vaccines` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_inv_user` FOREIGN KEY (`added_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 6. appointments: Scheduled Vaccination Visits
-- ----------------------------------------------------------------------------
CREATE TABLE `appointments` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `appointment_code` VARCHAR(30) NOT NULL,
  `patient_id` INT UNSIGNED NOT NULL,
  `schedule_id` INT UNSIGNED DEFAULT NULL,
  `vaccine_id` INT UNSIGNED NOT NULL,
  `doctor_id` INT UNSIGNED DEFAULT NULL,
  `appointment_date` DATE NOT NULL,
  `appointment_time` TIME NOT NULL,
  `status` ENUM('pending', 'confirmed', 'completed', 'cancelled', 'missed') NOT NULL DEFAULT 'pending',
  `notes` TEXT DEFAULT NULL,
  `created_by` INT UNSIGNED NOT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_appt_code` (`appointment_code`),
  KEY `idx_appt_patient` (`patient_id`),
  KEY `idx_appt_date_status` (`appointment_date`, `status`),
  CONSTRAINT `fk_appt_patient` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_appt_schedule` FOREIGN KEY (`schedule_id`) REFERENCES `vaccination_schedules` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_appt_vaccine` FOREIGN KEY (`vaccine_id`) REFERENCES `vaccines` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_appt_doctor` FOREIGN KEY (`doctor_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_appt_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 7. vaccination_records: Healthcare Professional Verified Immunization Records
-- ----------------------------------------------------------------------------
CREATE TABLE `vaccination_records` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `patient_id` INT UNSIGNED NOT NULL,
  `vaccine_id` INT UNSIGNED NOT NULL,
  `schedule_id` INT UNSIGNED DEFAULT NULL,
  `inventory_id` INT UNSIGNED DEFAULT NULL,
  `appointment_id` INT UNSIGNED DEFAULT NULL,
  `dose_number` INT UNSIGNED NOT NULL DEFAULT 1,
  `administered_date` DATE NOT NULL,
  `next_due_date` DATE DEFAULT NULL,
  `batch_number` VARCHAR(60) NOT NULL,
  `injection_site` VARCHAR(80) DEFAULT 'Left Deltoid',
  `administered_by` INT UNSIGNED NOT NULL COMMENT 'Must reference a verified doctor/clinician',
  `verified_by` INT UNSIGNED NOT NULL COMMENT 'Healthcare professional verification required',
  `verified_at` DATETIME NOT NULL,
  `verification_status` ENUM('verified', 'revoked') NOT NULL DEFAULT 'verified',
  `adverse_reaction_notes` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_rec_patient` (`patient_id`),
  KEY `idx_rec_vaccine` (`vaccine_id`),
  KEY `idx_rec_date` (`administered_date`),
  CONSTRAINT `fk_rec_patient` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rec_vaccine` FOREIGN KEY (`vaccine_id`) REFERENCES `vaccines` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rec_schedule` FOREIGN KEY (`schedule_id`) REFERENCES `vaccination_schedules` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_rec_inventory` FOREIGN KEY (`inventory_id`) REFERENCES `vaccine_inventory` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_rec_appointment` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_rec_admin_by` FOREIGN KEY (`administered_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT,
  CONSTRAINT `fk_rec_verified_by` FOREIGN KEY (`verified_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 8. certificates: Official QR-Verified Digital Vaccination Certificates
-- ----------------------------------------------------------------------------
CREATE TABLE `certificates` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `certificate_number` VARCHAR(40) NOT NULL,
  `verification_id` VARCHAR(64) NOT NULL,
  `patient_id` INT UNSIGNED NOT NULL,
  `record_id` INT UNSIGNED DEFAULT NULL,
  `issued_by` INT UNSIGNED NOT NULL,
  `issue_date` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `qr_code_path` VARCHAR(255) DEFAULT NULL,
  `status` ENUM('valid', 'revoked') NOT NULL DEFAULT 'valid',
  `signature_hash` VARCHAR(128) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cert_number` (`certificate_number`),
  UNIQUE KEY `uq_cert_verification` (`verification_id`),
  KEY `idx_cert_patient` (`patient_id`),
  CONSTRAINT `fk_cert_patient` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_cert_record` FOREIGN KEY (`record_id`) REFERENCES `vaccination_records` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_cert_issuer` FOREIGN KEY (`issued_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 9. reminders: Automated Email Reminders & Clinic Alerts Log
-- ----------------------------------------------------------------------------
CREATE TABLE `reminders` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `patient_id` INT UNSIGNED DEFAULT NULL,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `schedule_id` INT UNSIGNED DEFAULT NULL,
  `appointment_id` INT UNSIGNED DEFAULT NULL,
  `reminder_type` ENUM('upcoming_due', 'overdue_alert', 'appointment_reminder', 'expiry_alert', 'low_stock_alert') NOT NULL,
  `recipient_email` VARCHAR(150) NOT NULL,
  `subject` VARCHAR(200) NOT NULL,
  `message_body` TEXT NOT NULL,
  `scheduled_for` DATE NOT NULL,
  `sent_at` DATETIME DEFAULT NULL,
  `status` ENUM('pending', 'sent', 'failed') NOT NULL DEFAULT 'pending',
  `error_message` VARCHAR(255) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_rem_patient` (`patient_id`),
  KEY `idx_rem_status_date` (`status`, `scheduled_for`),
  CONSTRAINT `fk_rem_patient` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_rem_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_rem_schedule` FOREIGN KEY (`schedule_id`) REFERENCES `vaccination_schedules` (`id`) ON DELETE SET NULL,
  CONSTRAINT `fk_rem_appt` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 10. clinic_settings & contact_messages (Supporting Configuration & Contact)
-- ----------------------------------------------------------------------------
CREATE TABLE `clinic_settings` (
  `setting_key` VARCHAR(80) NOT NULL,
  `setting_value` VARCHAR(255) NOT NULL,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE `contact_messages` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(120) NOT NULL,
  `email` VARCHAR(150) NOT NULL,
  `subject` VARCHAR(180) NOT NULL,
  `message` TEXT NOT NULL,
  `status` ENUM('new', 'reviewed') NOT NULL DEFAULT 'new',
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SEED DATA
-- ============================================================================

-- Clinic Settings
INSERT INTO `clinic_settings` (`setting_key`, `setting_value`) VALUES
('clinic_name', 'CareShield Smart Immunization Clinic'),
('clinic_email', 'notifications@careshieldclinic.local'),
('clinic_phone', '+1 (555) 234-8910'),
('clinic_address', '420 Medical Plaza Suite 300, Healthcare District'),
('default_country_code', 'US'),
('reminder_days_before', '7'),
('expiry_alert_days', '45'),
('email_notifications_enabled', '1'),
('send_overdue_alerts', '1');

-- Demo Users (Password for all seeded demo accounts is initialized cleanly to 'Demo@1234' via PHP password_hash on first boot)
INSERT INTO `users` (`id`, `full_name`, `email`, `password_hash`, `role`, `phone`, `license_number`, `specialization`, `is_verified`, `is_active`) VALUES
(1, 'Dr. Eleanor Vance (Admin)', 'admin@careshield.local', '__DEMO_SEED_PENDING__', 'admin', '+1-555-0100', 'ADM-MED-9001', 'Public Health Administration', 1, 1),
(2, 'Dr. Marcus Chen, MD', 'doctor@careshield.local', '__DEMO_SEED_PENDING__', 'doctor', '+1-555-0102', 'MD-PED-44821', 'Pediatrics & Immunization', 1, 1),
(3, 'Dr. Priya Nair, MD', 'doctor.in@careshield.local', '__DEMO_SEED_PENDING__', 'doctor', '+91-98200-11223', 'MCI-IN-77319', 'Community Medicine', 1, 1),
(4, 'Sarah Miller', 'parent@careshield.local', '__DEMO_SEED_PENDING__', 'parent', '+1-555-0145', NULL, NULL, 1, 1),
(5, 'Robert Davis', 'adult@careshield.local', '__DEMO_SEED_PENDING__', 'adult', '+1-555-0199', NULL, NULL, 1, 1);

-- Master Vaccines Catalog
INSERT INTO `vaccines` (`id`, `code`, `name`, `short_name`, `disease_prevented`, `target_group`, `route`, `standard_dosage`, `description`) VALUES
(1, 'HEPB', 'Hepatitis B Vaccine (Recombinant)', 'HepB', 'Hepatitis B Virus Infection', 'both', 'Intramuscular', '0.5 mL (Child) / 1.0 mL (Adult)', 'Protects against acute and chronic Hepatitis B liver infection.'),
(2, 'RV', 'Rotavirus Vaccine (Live, Oral)', 'Rotavirus', 'Rotavirus Gastroenteritis', 'child', 'Oral', '1.5 mL / 2.0 mL', 'Oral vaccine protecting infants from severe dehydrating rotavirus diarrhea.'),
(3, 'DTAP', 'Diphtheria, Tetanus, & Acellular Pertussis', 'DTaP', 'Diphtheria, Tetanus, Pertussis', 'child', 'Intramuscular', '0.5 mL', 'Pediatric combination vaccine for infants and young children under 7 years.'),
(4, 'HIB', 'Haemophilus influenzae type b Conjugate', 'Hib', 'Invasive Hib Disease (Meningitis)', 'child', 'Intramuscular', '0.5 mL', 'Protects infants and toddlers against bacterial meningitis and pneumonia.'),
(5, 'PCV15', 'Pneumococcal Conjugate Vaccine (15/20-valent)', 'PCV15/20', 'Pneumococcal Pneumonia & Meningitis', 'both', 'Intramuscular', '0.5 mL', 'Prevents invasive pneumococcal disease in children and adults 65+.'),
(6, 'IPV', 'Inactivated Poliovirus Vaccine', 'IPV', 'Poliomyelitis', 'child', 'Intramuscular / Subcutaneous', '0.5 mL', 'Inactivated polio vaccine preventing paralytic poliomyelitis.'),
(7, 'MMR', 'Measles, Mumps, and Rubella Vaccine', 'MMR', 'Measles, Mumps, Rubella', 'both', 'Subcutaneous', '0.5 mL', 'Live attenuated vaccine providing immunity against measles, mumps, and rubella.'),
(8, 'VAR', 'Varicella (Chickenpox) Vaccine', 'Varicella', 'Varicella-Zoster (Chickenpox)', 'both', 'Subcutaneous', '0.5 mL', 'Protects children and susceptible adults against chickenpox.'),
(9, 'HEPA', 'Hepatitis A Vaccine (Inactivated)', 'HepA', 'Hepatitis A Virus Infection', 'both', 'Intramuscular', '0.5 mL (Child) / 1.0 mL (Adult)', 'Prevents Hepatitis A viral liver infection.'),
(10, 'TDAP', 'Tetanus Toxoid, Reduced Diphtheria, Acellular Pertussis', 'Tdap', 'Tetanus, Diphtheria, Pertussis', 'both', 'Intramuscular', '0.5 mL', 'Adolescent and adult booster for tetanus, diphtheria, and pertussis.'),
(11, 'HPV', 'Human Papillomavirus 9-valent Vaccine', 'HPV9', 'HPV-Related Cancers & Warts', 'both', 'Intramuscular', '0.5 mL', 'Routine preteen and young adult catch-up vaccine preventing HPV cancers.'),
(12, 'MENACWY', 'Meningococcal Conjugate (Serogroups A,C,W,Y)', 'MenACWY', 'Meningococcal Meningitis', 'child', 'Intramuscular', '0.5 mL', 'Protects adolescents against invasive meningococcal disease.'),
(13, 'FLU', 'Influenza Vaccine (Seasonal Inactivated)', 'Influenza', 'Seasonal Influenza', 'both', 'Intramuscular', '0.5 mL', 'Annual seasonal flu shot recommended from 6 months through adulthood.'),
(14, 'RZV', 'Recombinant Zoster Vaccine (Shingrix)', 'Zoster (RZV)', 'Herpes Zoster (Shingles)', 'adult', 'Intramuscular', '0.5 mL', '2-dose series recommended for adults aged 50 years and older.'),
(15, 'RSV', 'Respiratory Syncytial Virus Vaccine', 'RSV', 'RSV Lower Respiratory Disease', 'adult', 'Intramuscular', '0.5 mL', 'Single dose recommended for adults aged 75+ (and 50-74 at risk).'),
(16, 'BCG', 'Bacillus Calmette-Guérin Vaccine', 'BCG', 'Severe Childhood Tuberculosis', 'child', 'Intradermal', '0.1 mL (0.05 mL <1 mo)', 'India UIP birth dose preventing disseminated TB and TB meningitis.'),
(17, 'BOPV', 'Bivalent Oral Polio Vaccine', 'bOPV', 'Poliomyelitis (Types 1 & 3)', 'child', 'Oral', '2 drops', 'India UIP oral polio schedule from birth through booster.'),
(18, 'PENTA', 'Pentavalent Vaccine (DPT-HepB-Hib)', 'Pentavalent', 'Diphtheria, Pertussis, Tetanus, HepB, Hib', 'child', 'Intramuscular', '0.5 mL', 'India UIP 5-in-1 infant vaccine given at 6, 10, and 14 weeks.'),
(19, 'MR_IN', 'Measles-Rubella Vaccine (India UIP)', 'MR', 'Measles and Rubella', 'child', 'Subcutaneous', '0.5 mL', 'India UIP 2-dose measles-rubella vaccine at 9-12 months and 16-24 months.'),
(20, 'TD_IN', 'Tetanus and Adult Diphtheria Vaccine', 'Td', 'Tetanus and Diphtheria', 'both', 'Intramuscular', '0.5 mL', 'India UIP booster at 10 years, 16 years, and pregnancy/adult protection.');

-- Approved Immunization Schedules: United States (CDC Child & Adolescent + Adult)
INSERT INTO `vaccination_schedules`
(`vaccine_id`, `country_code`, `schedule_source`, `age_group`, `dose_number`, `dose_label`, `recommended_age_days`, `grace_window_days`, `missed_after_days`, `min_interval_days`, `is_mandatory`, `notes`) VALUES
-- US Child & Adolescent (CDC)
(1, 'US', 'CDC 2025 Child & Adolescent Schedule', 'child', 1, 'Dose 1 (Birth)', 0, 14, 45, 0, 1, 'Administer within 24 hours of birth.'),
(1, 'US', 'CDC 2025 Child & Adolescent Schedule', 'child', 2, 'Dose 2 (1-2 Months)', 30, 30, 90, 28, 1, 'Minimum 4 weeks after Dose 1.'),
(2, 'US', 'CDC 2025 Child & Adolescent Schedule', 'child', 1, 'Dose 1 (2 Months)', 60, 30, 90, 0, 1, 'Start by 14 weeks 6 days of age.'),
(3, 'US', 'CDC 2025 Child & Adolescent Schedule', 'child', 1, 'Dose 1 (2 Months)', 60, 30, 90, 0, 1, 'Primary infant series.'),
(4, 'US', 'CDC 2025 Child & Adolescent Schedule', 'child', 1, 'Dose 1 (2 Months)', 60, 30, 90, 0, 1, 'Primary infant Hib series.'),
(5, 'US', 'CDC 2025 Child & Adolescent Schedule', 'child', 1, 'Dose 1 (2 Months)', 60, 30, 90, 0, 1, 'PCV15 or PCV20 infant series.'),
(6, 'US', 'CDC 2025 Child & Adolescent Schedule', 'child', 1, 'Dose 1 (2 Months)', 60, 30, 90, 0, 1, 'Inactivated polio Dose 1.'),
(2, 'US', 'CDC 2025 Child & Adolescent Schedule', 'child', 2, 'Dose 2 (4 Months)', 120, 30, 90, 28, 1, 'Second oral rotavirus dose.'),
(3, 'US', 'CDC 2025 Child & Adolescent Schedule', 'child', 2, 'Dose 2 (4 Months)', 120, 30, 90, 28, 1, 'Second DTaP dose.'),
(4, 'US', 'CDC 2025 Child & Adolescent Schedule', 'child', 2, 'Dose 2 (4 Months)', 120, 30, 90, 28, 1, 'Second Hib dose.'),
(5, 'US', 'CDC 2025 Child & Adolescent Schedule', 'child', 2, 'Dose 2 (4 Months)', 120, 30, 90, 28, 1, 'Second PCV15/20 dose.'),
(6, 'US', 'CDC 2025 Child & Adolescent Schedule', 'child', 2, 'Dose 2 (4 Months)', 120, 30, 90, 28, 1, 'Second IPV dose.'),
(3, 'US', 'CDC 2025 Child & Adolescent Schedule', 'child', 3, 'Dose 3 (6 Months)', 180, 30, 90, 28, 1, 'Third DTaP dose.'),
(5, 'US', 'CDC 2025 Child & Adolescent Schedule', 'child', 3, 'Dose 3 (6 Months)', 180, 30, 90, 28, 1, 'Third PCV15/20 dose.'),
(1, 'US', 'CDC 2025 Child & Adolescent Schedule', 'child', 3, 'Dose 3 (6-18 Months)', 180, 180, 365, 56, 1, 'Final infant HepB dose (at least 24 weeks of age).'),
(6, 'US', 'CDC 2025 Child & Adolescent Schedule', 'child', 3, 'Dose 3 (6-18 Months)', 180, 180, 365, 28, 1, 'Third IPV dose.'),
(13, 'US', 'CDC 2025 Child & Adolescent Schedule', 'child', 1, 'Annual Dose (6+ Months)', 180, 60, 180, 0, 1, 'Recommended annually from 6 months of age.'),
(7, 'US', 'CDC 2025 Child & Adolescent Schedule', 'child', 1, 'Dose 1 (12-15 Months)', 365, 90, 180, 0, 1, 'First MMR dose at 12-15 months.'),
(8, 'US', 'CDC 2025 Child & Adolescent Schedule', 'child', 1, 'Dose 1 (12-15 Months)', 365, 90, 180, 0, 1, 'First Varicella dose at 12-15 months.'),
(9, 'US', 'CDC 2025 Child & Adolescent Schedule', 'child', 1, 'Dose 1 (12-23 Months)', 365, 180, 365, 0, 1, 'First HepA dose (2-dose series 6 months apart).'),
(4, 'US', 'CDC 2025 Child & Adolescent Schedule', 'child', 3, 'Booster (12-15 Months)', 365, 90, 180, 56, 1, 'Final Hib booster dose.'),
(5, 'US', 'CDC 2025 Child & Adolescent Schedule', 'child', 4, 'Dose 4 (12-15 Months)', 365, 90, 180, 56, 1, 'Toddler PCV booster.'),
(3, 'US', 'CDC 2025 Child & Adolescent Schedule', 'child', 4, 'Dose 4 (15-18 Months)', 455, 90, 180, 180, 1, 'Fourth DTaP dose.'),
(9, 'US', 'CDC 2025 Child & Adolescent Schedule', 'child', 2, 'Dose 2 (18-23 Months)', 545, 180, 365, 180, 1, 'Administer at least 6 months after HepA Dose 1.'),
(3, 'US', 'CDC 2025 Child & Adolescent Schedule', 'child', 5, 'Dose 5 Booster (4-6 Years)', 1460, 365, 730, 180, 1, 'Pre-kindergarten DTaP booster.'),
(6, 'US', 'CDC 2025 Child & Adolescent Schedule', 'child', 4, 'Dose 4 Booster (4-6 Years)', 1460, 365, 730, 180, 1, 'Pre-kindergarten IPV booster.'),
(7, 'US', 'CDC 2025 Child & Adolescent Schedule', 'child', 2, 'Dose 2 (4-6 Years)', 1460, 365, 730, 28, 1, 'Second MMR dose.'),
(8, 'US', 'CDC 2025 Child & Adolescent Schedule', 'child', 2, 'Dose 2 (4-6 Years)', 1460, 365, 730, 90, 1, 'Second Varicella dose.'),
(10, 'US', 'CDC 2025 Child & Adolescent Schedule', 'child', 1, 'Adolescent Booster (11-12 Years)', 4015, 365, 730, 0, 1, 'Routine Tdap dose at 11-12 years.'),
(11, 'US', 'CDC 2025 Child & Adolescent Schedule', 'child', 1, 'Dose 1 (11-12 Years)', 4015, 365, 730, 0, 1, '2-dose series if started before age 15.'),
(12, 'US', 'CDC 2025 Child & Adolescent Schedule', 'child', 1, 'Dose 1 (11-12 Years)', 4015, 365, 730, 0, 1, 'First MenACWY dose.'),
(11, 'US', 'CDC 2025 Child & Adolescent Schedule', 'child', 2, 'Dose 2 (11-12 Years + 6 mo)', 4200, 365, 730, 150, 1, 'Second HPV dose 6-12 months after Dose 1.'),
(12, 'US', 'CDC 2025 Child & Adolescent Schedule', 'child', 2, 'Booster (16 Years)', 5840, 365, 730, 56, 1, 'MenACWY booster at age 16.'),

-- US Adult (CDC 19+ Years)
(13, 'US', 'CDC 2025 Adult Schedule', 'adult', 1, 'Annual Influenza (19+ Years)', 6935, 90, 365, 0, 1, '1 dose annually for all adults 19 years and older.'),
(10, 'US', 'CDC 2025 Adult Schedule', 'adult', 1, 'Tdap Booster (19+ Years)', 6935, 365, 730, 0, 1, '1 dose Tdap if not previously received, then Td/Tdap every 10 years.'),
(1, 'US', 'CDC 2025 Adult Schedule', 'adult', 1, 'Adult Series Dose 1 (19-59 Years)', 6935, 365, 730, 0, 1, 'Recommended for all adults 19-59 without prior immunity.'),
(7, 'US', 'CDC 2025 Adult Schedule', 'adult', 1, 'Catch-up MMR (Adults born >=1957)', 6935, 365, 730, 0, 0, '1 or 2 doses if lacking evidence of immunity.'),
(14, 'US', 'CDC 2025 Adult Schedule', 'adult', 1, 'Zoster Dose 1 (50+ Years)', 18250, 365, 730, 0, 1, 'Recommended for all immunocompetent adults aged 50 years and older.'),
(14, 'US', 'CDC 2025 Adult Schedule', 'adult', 2, 'Zoster Dose 2 (50+ Years + 2-6 mo)', 18340, 180, 365, 60, 1, 'Administer 2 to 6 months after Zoster Dose 1.'),
(5, 'US', 'CDC 2025 Adult Schedule', 'adult', 1, 'Pneumococcal PCV20/21 (65+ Years)', 23725, 365, 730, 0, 1, 'Recommended for adults 65+ without prior PCV.'),
(15, 'US', 'CDC 2025 Adult Schedule', 'adult', 1, 'RSV Single Dose (75+ Years)', 27375, 365, 730, 0, 1, 'Single dose for adults 75+ (or 50-74 at increased risk).'),

-- India UIP (National Immunization Schedule)
(16, 'IN', 'MoHFW India UIP 2025 Schedule', 'child', 1, 'Birth Dose (BCG)', 0, 14, 365, 0, 1, 'At birth or as early as possible till 1 year of age.'),
(17, 'IN', 'MoHFW India UIP 2025 Schedule', 'child', 1, 'bOPV-0 (Birth Dose)', 0, 14, 15, 0, 1, 'At birth or as early as possible within first 15 days.'),
(1, 'IN', 'MoHFW India UIP 2025 Schedule', 'child', 1, 'HepB Birth Dose', 0, 1, 2, 0, 1, 'Within 24 hours of birth.'),
(18, 'IN', 'MoHFW India UIP 2025 Schedule', 'child', 1, 'Pentavalent-1 (6 Weeks)', 42, 21, 60, 0, 1, 'DPT + HepB + Hib at 6 weeks.'),
(17, 'IN', 'MoHFW India UIP 2025 Schedule', 'child', 2, 'bOPV-1 (6 Weeks)', 42, 21, 60, 28, 1, 'First routine OPV dose at 6 weeks.'),
(2, 'IN', 'MoHFW India UIP 2025 Schedule', 'child', 1, 'RVV-1 (6 Weeks)', 42, 21, 60, 0, 1, 'First Rotavirus dose at 6 weeks.'),
(6, 'IN', 'MoHFW India UIP 2025 Schedule', 'child', 1, 'fIPV-1 (6 Weeks)', 42, 21, 60, 0, 1, 'Fractional IPV at 6 weeks.'),
(5, 'IN', 'MoHFW India UIP 2025 Schedule', 'child', 1, 'PCV-1 (6 Weeks)', 42, 21, 60, 0, 1, 'Pneumococcal conjugate dose 1 at 6 weeks.'),
(18, 'IN', 'MoHFW India UIP 2025 Schedule', 'child', 2, 'Pentavalent-2 (10 Weeks)', 70, 21, 60, 28, 1, 'At 10 weeks (min 4 weeks after Dose 1).'),
(17, 'IN', 'MoHFW India UIP 2025 Schedule', 'child', 3, 'bOPV-2 (10 Weeks)', 70, 21, 60, 28, 1, 'At 10 weeks.'),
(2, 'IN', 'MoHFW India UIP 2025 Schedule', 'child', 2, 'RVV-2 (10 Weeks)', 70, 21, 60, 28, 1, 'At 10 weeks.'),
(18, 'IN', 'MoHFW India UIP 2025 Schedule', 'child', 3, 'Pentavalent-3 (14 Weeks)', 98, 21, 60, 28, 1, 'At 14 weeks.'),
(17, 'IN', 'MoHFW India UIP 2025 Schedule', 'child', 4, 'bOPV-3 (14 Weeks)', 98, 21, 60, 28, 1, 'At 14 weeks.'),
(6, 'IN', 'MoHFW India UIP 2025 Schedule', 'child', 2, 'fIPV-2 (14 Weeks)', 98, 21, 60, 56, 1, 'At 14 weeks.'),
(5, 'IN', 'MoHFW India UIP 2025 Schedule', 'child', 2, 'PCV-2 (14 Weeks)', 98, 21, 60, 56, 1, 'At 14 weeks.'),
(19, 'IN', 'MoHFW India UIP 2025 Schedule', 'child', 1, 'MR-1 (9-12 Months)', 275, 90, 180, 0, 1, 'First Measles-Rubella dose at 9 completed months.'),
(5, 'IN', 'MoHFW India UIP 2025 Schedule', 'child', 3, 'PCV Booster (9-12 Months)', 275, 90, 180, 90, 1, 'PCV booster at 9-12 months.'),
(19, 'IN', 'MoHFW India UIP 2025 Schedule', 'child', 2, 'MR-2 (16-24 Months)', 485, 180, 365, 120, 1, 'Second Measles-Rubella dose.'),
(3, 'IN', 'MoHFW India UIP 2025 Schedule', 'child', 4, 'DPT Booster-1 (16-24 Months)', 485, 180, 365, 180, 1, 'First DPT booster.'),
(3, 'IN', 'MoHFW India UIP 2025 Schedule', 'child', 5, 'DPT Booster-2 (5-6 Years)', 1825, 365, 730, 365, 1, 'Second DPT booster at 5-6 years.'),
(20, 'IN', 'MoHFW India UIP 2025 Schedule', 'child', 1, 'Td (10 Years)', 3650, 365, 730, 0, 1, 'Tetanus & adult Diphtheria at 10 years.'),
(20, 'IN', 'MoHFW India UIP 2025 Schedule', 'child', 2, 'Td (16 Years)', 5840, 365, 730, 365, 1, 'Tetanus & adult Diphtheria at 16 years.'),
-- India Adult
(20, 'IN', 'MoHFW / API Adult Immunization Reference', 'adult', 1, 'Td Booster (Every 10 Years)', 6935, 365, 730, 0, 1, 'Adult Tetanus & Diphtheria booster every 10 years.'),
(13, 'IN', 'MoHFW / API Adult Immunization Reference', 'adult', 1, 'Annual Influenza (Adults)', 6935, 90, 365, 0, 1, 'Annual influenza vaccination for adults.'),
(1, 'IN', 'MoHFW / API Adult Immunization Reference', 'adult', 1, 'Hepatitis B Adult Dose 1', 6935, 365, 730, 0, 1, 'For unvaccinated adults at risk.');

-- Sample Patients (Dynamic dates relative to CURDATE() so overdue/upcoming/completed always stay realistic!)
INSERT INTO `patients` (`id`, `user_id`, `patient_code`, `full_name`, `patient_type`, `date_of_birth`, `gender`, `blood_group`, `country_code`, `contact_phone`, `contact_email`, `address`, `allergies`, `created_by`) VALUES
(1, 4, 'PAT-2026-0001', 'Liam Miller', 'child', DATE_SUB(CURDATE(), INTERVAL 13 MONTH), 'Male', 'O+', 'US', '+1-555-0145', 'parent@careshield.local', '742 Evergreen Terrace, Springfield', 'None known', 4),
(2, 4, 'PAT-2026-0002', 'Emma Miller', 'child', DATE_SUB(CURDATE(), INTERVAL 5 YEAR), 'Female', 'A+', 'US', '+1-555-0145', 'parent@careshield.local', '742 Evergreen Terrace, Springfield', 'Mild egg sensitivity (non-anaphylactic)', 4),
(3, 5, 'PAT-2026-0003', 'Robert Davis', 'adult', DATE_SUB(CURDATE(), INTERVAL 52 YEAR), 'Male', 'B+', 'US', '+1-555-0199', 'adult@careshield.local', '118 Oakwood Ave, Apt 4B', 'Penicillin allergy', 5),
(4, 4, 'PAT-2026-0004', 'Aarav Sharma', 'child', DATE_SUB(CURDATE(), INTERVAL 15 WEEK), 'Male', 'AB+', 'IN', '+91-98111-44556', 'parent@careshield.local', '22 MG Road, Sector 14', 'None known', 3);

-- Clinic Vaccine Inventory (Includes Healthy Stock, Low Stock, Near Expiry, and Expired for Testing Alerts)
INSERT INTO `vaccine_inventory` (`id`, `vaccine_id`, `manufacturer`, `batch_number`, `expiry_date`, `vials_count`, `doses_per_vial`, `available_doses`, `low_stock_threshold`, `storage_location`, `status`, `added_by`) VALUES
(1, 1, 'GlaxoSmithKline (Engerix-B)', 'GSK-HB-2601', DATE_ADD(CURDATE(), INTERVAL 240 DAY), 8, 10, 74, 15, 'Cold Chain Unit A (2-8°C)', 'available', 1),
(2, 3, 'Sanofi Pasteur (Daptacel)', 'SNF-DT-8812', DATE_ADD(CURDATE(), INTERVAL 180 DAY), 5, 10, 46, 15, 'Cold Chain Unit A (2-8°C)', 'available', 1),
(3, 7, 'Merck & Co. (M-M-R II)', 'MRK-MMR-401', DATE_ADD(CURDATE(), INTERVAL 22 DAY), 4, 5, 18, 10, 'Cold Chain Unit B (2-8°C)', 'available', 1),
(4, 8, 'Merck & Co. (Varivax)', 'MRK-VAR-119', DATE_ADD(CURDATE(), INTERVAL 150 DAY), 1, 10, 8, 15, 'Freezer Compartment C (-15°C)', 'low_stock', 1),
(5, 13, 'Seqirus (Flucelvax)', 'SEQ-FLU-904', DATE_ADD(CURDATE(), INTERVAL 90 DAY), 10, 10, 95, 20, 'Cold Chain Unit A (2-8°C)', 'available', 1),
(6, 14, 'GlaxoSmithKline (Shingrix)', 'GSK-RZV-331', DATE_ADD(CURDATE(), INTERVAL 25 DAY), 2, 5, 9, 10, 'Cold Chain Unit B (2-8°C)', 'low_stock', 1),
(7, 18, 'Serum Institute of India', 'SII-PNT-702', DATE_ADD(CURDATE(), INTERVAL 210 DAY), 6, 10, 58, 15, 'Cold Chain Unit D (2-8°C)', 'available', 1),
(8, 6, 'Sanofi Pasteur (IPOL)', 'SNF-IPV-009', DATE_SUB(CURDATE(), INTERVAL 10 DAY), 2, 10, 14, 10, 'Quarantine Shelf (Expired)', 'expired', 1),
(9, 5, 'Pfizer (Prevnar 20)', 'PFZ-PCV-552', DATE_ADD(CURDATE(), INTERVAL 300 DAY), 6, 5, 28, 12, 'Cold Chain Unit A (2-8°C)', 'available', 1),
(10, 10, 'Sanofi Pasteur (Adacel)', 'SNF-TDP-614', DATE_ADD(CURDATE(), INTERVAL 200 DAY), 4, 10, 39, 12, 'Cold Chain Unit A (2-8°C)', 'available', 1);

-- Verified Vaccination Records (Administered & Verified by Licensed Clinicians)
INSERT INTO `vaccination_records`
(`id`, `patient_id`, `vaccine_id`, `schedule_id`, `inventory_id`, `dose_number`, `administered_date`, `next_due_date`, `batch_number`, `injection_site`, `administered_by`, `verified_by`, `verified_at`, `verification_status`, `adverse_reaction_notes`) VALUES
(1, 1, 1, 1, 1, 1, DATE_SUB(CURDATE(), INTERVAL 395 DAY), DATE_SUB(CURDATE(), INTERVAL 365 DAY), 'GSK-HB-2601', 'Left Anterolateral Thigh', 2, 2, DATE_SUB(NOW(), INTERVAL 395 DAY), 'verified', 'Tolerated well, no immediate reaction.'),
(2, 1, 1, 2, 1, 2, DATE_SUB(CURDATE(), INTERVAL 335 DAY), DATE_SUB(CURDATE(), INTERVAL 215 DAY), 'GSK-HB-2601', 'Left Anterolateral Thigh', 2, 2, DATE_SUB(NOW(), INTERVAL 335 DAY), 'verified', 'Normal post-vaccination vitals.'),
(3, 1, 3, 4, 2, 1, DATE_SUB(CURDATE(), INTERVAL 330 DAY), DATE_SUB(CURDATE(), INTERVAL 270 DAY), 'SNF-DT-8812', 'Right Anterolateral Thigh', 2, 2, DATE_SUB(NOW(), INTERVAL 330 DAY), 'verified', 'No adverse reaction.'),
(4, 2, 7, 18, 3, 1, DATE_SUB(CURDATE(), INTERVAL 1430 DAY), DATE_ADD(CURDATE(), INTERVAL 10 DAY), 'MRK-MMR-401', 'Left Upper Arm', 2, 2, DATE_SUB(NOW(), INTERVAL 1430 DAY), 'verified', 'Tolerated well.'),
(5, 3, 13, 34, 5, 1, DATE_SUB(CURDATE(), INTERVAL 40 DAY), DATE_ADD(CURDATE(), INTERVAL 325 DAY), 'SEQ-FLU-904', 'Left Deltoid', 2, 2, DATE_SUB(NOW(), INTERVAL 40 DAY), 'verified', 'Seasonal adult influenza administered.'),
(6, 4, 16, 42, 7, 1, DATE_SUB(CURDATE(), INTERVAL 104 DAY), NULL, 'SII-PNT-702', 'Left Upper Arm (Intradermal)', 3, 3, DATE_SUB(NOW(), INTERVAL 104 DAY), 'verified', 'BCG birth dose verified.');

-- Appointments
INSERT INTO `appointments` (`id`, `appointment_code`, `patient_id`, `schedule_id`, `vaccine_id`, `doctor_id`, `appointment_date`, `appointment_time`, `status`, `notes`, `created_by`) VALUES
(1, 'APT-2026-1001', 1, 18, 7, 2, DATE_ADD(CURDATE(), INTERVAL 3 DAY), '10:30:00', 'confirmed', 'MMR Dose 1 routine visit', 4),
(2, 'APT-2026-1002', 3, 38, 14, 2, DATE_ADD(CURDATE(), INTERVAL 5 DAY), '14:00:00', 'pending', 'Shingrix Dose 1 consultation & administration', 5),
(3, 'APT-2026-1003', 4, 54, 18, 3, DATE_ADD(CURDATE(), INTERVAL 2 DAY), '11:00:00', 'confirmed', 'Pentavalent-3 (14-week visit)', 4);

-- Official QR Certificates (Issued by Verified Healthcare Professionals)
INSERT INTO `certificates` (`id`, `certificate_number`, `verification_id`, `patient_id`, `record_id`, `issued_by`, `issue_date`, `qr_code_path`, `status`, `signature_hash`) VALUES
(1, 'CERT-2026-LM001', 'VER-8A4F29C1D7B3E052', 1, 3, 2, DATE_SUB(NOW(), INTERVAL 10 DAY), NULL, 'valid', SHA2(CONCAT('CERT-2026-LM001|VER-8A4F29C1D7B3E052|1|CARESHIELD'), 256)),
(2, 'CERT-2026-RD003', 'VER-5C9E11A4F082D647', 3, 5, 2, DATE_SUB(NOW(), INTERVAL 5 DAY), NULL, 'valid', SHA2(CONCAT('CERT-2026-RD003|VER-5C9E11A4F082D647|3|CARESHIELD'), 256));

-- Sample Automated Reminders Log
INSERT INTO `reminders` (`patient_id`, `user_id`, `schedule_id`, `appointment_id`, `reminder_type`, `recipient_email`, `subject`, `message_body`, `scheduled_for`, `sent_at`, `status`) VALUES
(1, 4, 18, 1, 'appointment_reminder', 'parent@careshield.local', 'Upcoming Vaccination Appointment: Liam Miller (MMR Dose 1)', 'Dear Sarah Miller, this is a friendly reminder that Liam Miller has a confirmed MMR vaccination appointment in 3 days at 10:30 AM.', CURDATE(), NOW(), 'sent'),
(3, 5, 38, NULL, 'upcoming_due', 'adult@careshield.local', 'Recommended Adult Vaccine Due: Zoster (RZV) Dose 1', 'Dear Robert Davis, based on the CDC Adult Immunization Schedule (50+ Years), you are eligible for Zoster (RZV) Dose 1.', CURDATE(), NULL, 'pending');
