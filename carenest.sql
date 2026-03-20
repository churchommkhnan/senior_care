-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Mar 19, 2026 at 11:21 AM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `carenest`
--

-- --------------------------------------------------------

--
-- Table structure for table `admin_broadcasts`
--

CREATE TABLE `admin_broadcasts` (
  `id` int(10) UNSIGNED NOT NULL,
  `admin_user_id` int(10) UNSIGNED NOT NULL,
  `message` text NOT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `notifications`
--

CREATE TABLE `notifications` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `title` varchar(200) NOT NULL,
  `message` text NOT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `pal_profiles`
--

CREATE TABLE `pal_profiles` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `bio` text DEFAULT NULL,
  `service_radius_km` int(11) DEFAULT 10,
  `transport_mode` enum('walking','cycling','driving') NOT NULL DEFAULT 'driving',
  `background_check_status` enum('pending','submitted','approved','rejected') NOT NULL DEFAULT 'pending',
  `rating_avg` decimal(3,2) NOT NULL DEFAULT 0.00,
  `total_visits` int(11) NOT NULL DEFAULT 0,
  `availability_notes` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `proxy_senior_links`
--

CREATE TABLE `proxy_senior_links` (
  `id` int(10) UNSIGNED NOT NULL,
  `proxy_user_id` int(10) UNSIGNED NOT NULL,
  `senior_user_id` int(10) UNSIGNED NOT NULL,
  `relationship` varchar(50) DEFAULT NULL,
  `status` enum('pending','active') NOT NULL DEFAULT 'pending',
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `ratings`
--

CREATE TABLE `ratings` (
  `id` int(10) UNSIGNED NOT NULL,
  `visit_id` int(10) UNSIGNED NOT NULL,
  `rater_user_id` int(10) UNSIGNED NOT NULL,
  `ratee_user_id` int(10) UNSIGNED NOT NULL,
  `stars` tinyint(3) UNSIGNED NOT NULL,
  `comment` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `senior_profiles`
--

CREATE TABLE `senior_profiles` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `comfort_preferences` text DEFAULT NULL,
  `allergies` text DEFAULT NULL,
  `mobility_notes` text DEFAULT NULL,
  `emergency_contact_1_name` varchar(160) DEFAULT NULL,
  `emergency_contact_1_phone` varchar(30) DEFAULT NULL,
  `emergency_contact_2_name` varchar(160) DEFAULT NULL,
  `emergency_contact_2_phone` varchar(30) DEFAULT NULL,
  `vitals_bp` varchar(20) DEFAULT NULL,
  `vitals_hr` int(11) DEFAULT NULL,
  `membership_tier` enum('bronze','silver','gold') NOT NULL DEFAULT 'bronze'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `senior_profiles`
--

INSERT INTO `senior_profiles` (`id`, `user_id`, `comfort_preferences`, `allergies`, `mobility_notes`, `emergency_contact_1_name`, `emergency_contact_1_phone`, `emergency_contact_2_name`, `emergency_contact_2_phone`, `vitals_bp`, `vitals_hr`, `membership_tier`) VALUES
(1, 2, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, NULL, 'bronze');

-- --------------------------------------------------------

--
-- Table structure for table `service_categories`
--

CREATE TABLE `service_categories` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(120) NOT NULL,
  `icon` varchar(50) DEFAULT NULL,
  `description` text DEFAULT NULL,
  `base_points_cost` int(11) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `service_categories`
--

INSERT INTO `service_categories` (`id`, `name`, `icon`, `description`, `base_points_cost`) VALUES
(1, 'Grocery', 'basket', 'Shopping and grocery help.', 30),
(2, 'Transportation', 'car-front', 'Rides and transportation support.', 40),
(3, 'Medical Escort', 'heart-pulse', 'Escort to appointments.', 50),
(4, 'Companionship', 'people', 'Social visits and companionship.', 25),
(5, 'Home Maintenance', 'house-gear', 'Light household help.', 45),
(6, 'Other', 'stars', 'Custom support request.', 20);

-- --------------------------------------------------------

--
-- Table structure for table `silverpoints_ledger`
--

CREATE TABLE `silverpoints_ledger` (
  `id` int(10) UNSIGNED NOT NULL,
  `user_id` int(10) UNSIGNED NOT NULL,
  `transaction_type` enum('earned','spent','gifted','admin_award','admin_deduct','refund') NOT NULL,
  `amount` int(11) NOT NULL,
  `description` text DEFAULT NULL,
  `related_visit_id` int(10) UNSIGNED DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `skill_badges`
--

CREATE TABLE `skill_badges` (
  `id` int(10) UNSIGNED NOT NULL,
  `pal_id` int(10) UNSIGNED NOT NULL,
  `badge_name` varchar(100) NOT NULL,
  `verified` tinyint(1) NOT NULL DEFAULT 0,
  `document_path` varchar(255) DEFAULT NULL,
  `issued_at` date DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `id` int(10) UNSIGNED NOT NULL,
  `name` varchar(160) NOT NULL,
  `email` varchar(190) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `role` enum('admin','senior','pal','proxy') NOT NULL,
  `status` enum('pending','active','rejected','suspended') NOT NULL DEFAULT 'pending',
  `phone` varchar(30) DEFAULT NULL,
  `address` varchar(255) DEFAULT NULL,
  `profile_photo` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`id`, `name`, `email`, `password_hash`, `role`, `status`, `phone`, `address`, `profile_photo`, `created_at`, `updated_at`) VALUES
(1, 'CareNest Admin', 'admin@carenest.local', '$2y$10$WucWODZeO6ypr7qKrupdtuZPEuGSyXZ9lXSXO.IJZTnXqQpvdTu0W', 'admin', 'active', NULL, NULL, NULL, '2026-03-19 12:07:46', NULL),
(2, 'giovany', 'geovanygeorge3@gmail.com', '$2y$10$xUne/HTXc12wFsXq0qALwuZEedtfp/OKblmL7gxW683d4v9R0NLPW', 'senior', 'active', NULL, NULL, NULL, '2026-03-19 12:09:13', '2026-03-19 12:09:31');

-- --------------------------------------------------------

--
-- Table structure for table `visit_requests`
--

CREATE TABLE `visit_requests` (
  `id` int(10) UNSIGNED NOT NULL,
  `senior_id` int(10) UNSIGNED NOT NULL,
  `pal_id` int(10) UNSIGNED DEFAULT NULL,
  `service_category_id` int(10) UNSIGNED NOT NULL,
  `status` enum('requested','accepted','active','completed','cancelled') NOT NULL DEFAULT 'requested',
  `urgency` enum('low','medium','high') NOT NULL DEFAULT 'low',
  `description` text DEFAULT NULL,
  `scheduled_date` date DEFAULT NULL,
  `scheduled_time` time DEFAULT NULL,
  `estimated_duration_hrs` decimal(3,1) DEFAULT NULL,
  `frequency` enum('once','weekly','biweekly','monthly') NOT NULL DEFAULT 'once',
  `checkin_time` datetime DEFAULT NULL,
  `checkout_time` datetime DEFAULT NULL,
  `pal_notes` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Indexes for dumped tables
--

--
-- Indexes for table `admin_broadcasts`
--
ALTER TABLE `admin_broadcasts`
  ADD PRIMARY KEY (`id`),
  ADD KEY `fk_broadcasts_admin` (`admin_user_id`);

--
-- Indexes for table `notifications`
--
ALTER TABLE `notifications`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_notifications_user` (`user_id`,`is_read`);

--
-- Indexes for table `pal_profiles`
--
ALTER TABLE `pal_profiles`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_pal_profiles_user` (`user_id`);

--
-- Indexes for table `proxy_senior_links`
--
ALTER TABLE `proxy_senior_links`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_proxy_senior` (`proxy_user_id`,`senior_user_id`),
  ADD KEY `idx_proxy_senior_status` (`status`),
  ADD KEY `fk_senior_user` (`senior_user_id`);

--
-- Indexes for table `ratings`
--
ALTER TABLE `ratings`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_ratings_visit` (`visit_id`),
  ADD KEY `fk_ratings_rater` (`rater_user_id`),
  ADD KEY `fk_ratings_ratee` (`ratee_user_id`);

--
-- Indexes for table `senior_profiles`
--
ALTER TABLE `senior_profiles`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_senior_profiles_user` (`user_id`);

--
-- Indexes for table `service_categories`
--
ALTER TABLE `service_categories`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_service_categories_name` (`name`);

--
-- Indexes for table `silverpoints_ledger`
--
ALTER TABLE `silverpoints_ledger`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_ledger_user` (`user_id`),
  ADD KEY `idx_ledger_visit` (`related_visit_id`);

--
-- Indexes for table `skill_badges`
--
ALTER TABLE `skill_badges`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_skill_badges_pal` (`pal_id`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `uq_users_email` (`email`),
  ADD KEY `idx_users_role_status` (`role`,`status`);

--
-- Indexes for table `visit_requests`
--
ALTER TABLE `visit_requests`
  ADD PRIMARY KEY (`id`),
  ADD KEY `idx_visits_status` (`status`),
  ADD KEY `idx_visits_senior` (`senior_id`),
  ADD KEY `idx_visits_pal` (`pal_id`),
  ADD KEY `fk_visits_service` (`service_category_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `admin_broadcasts`
--
ALTER TABLE `admin_broadcasts`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `notifications`
--
ALTER TABLE `notifications`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `pal_profiles`
--
ALTER TABLE `pal_profiles`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `proxy_senior_links`
--
ALTER TABLE `proxy_senior_links`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `ratings`
--
ALTER TABLE `ratings`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `senior_profiles`
--
ALTER TABLE `senior_profiles`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `service_categories`
--
ALTER TABLE `service_categories`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `silverpoints_ledger`
--
ALTER TABLE `silverpoints_ledger`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `skill_badges`
--
ALTER TABLE `skill_badges`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- AUTO_INCREMENT for table `visit_requests`
--
ALTER TABLE `visit_requests`
  MODIFY `id` int(10) UNSIGNED NOT NULL AUTO_INCREMENT;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `admin_broadcasts`
--
ALTER TABLE `admin_broadcasts`
  ADD CONSTRAINT `fk_broadcasts_admin` FOREIGN KEY (`admin_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `notifications`
--
ALTER TABLE `notifications`
  ADD CONSTRAINT `fk_notifications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `pal_profiles`
--
ALTER TABLE `pal_profiles`
  ADD CONSTRAINT `fk_pal_profiles_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `proxy_senior_links`
--
ALTER TABLE `proxy_senior_links`
  ADD CONSTRAINT `fk_proxy_user` FOREIGN KEY (`proxy_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_senior_user` FOREIGN KEY (`senior_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `ratings`
--
ALTER TABLE `ratings`
  ADD CONSTRAINT `fk_ratings_ratee` FOREIGN KEY (`ratee_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_ratings_rater` FOREIGN KEY (`rater_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_ratings_visit` FOREIGN KEY (`visit_id`) REFERENCES `visit_requests` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `senior_profiles`
--
ALTER TABLE `senior_profiles`
  ADD CONSTRAINT `fk_senior_profiles_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `silverpoints_ledger`
--
ALTER TABLE `silverpoints_ledger`
  ADD CONSTRAINT `fk_ledger_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_ledger_visit` FOREIGN KEY (`related_visit_id`) REFERENCES `visit_requests` (`id`) ON DELETE SET NULL;

--
-- Constraints for table `skill_badges`
--
ALTER TABLE `skill_badges`
  ADD CONSTRAINT `fk_skill_badges_pal` FOREIGN KEY (`pal_id`) REFERENCES `users` (`id`) ON DELETE CASCADE;

--
-- Constraints for table `visit_requests`
--
ALTER TABLE `visit_requests`
  ADD CONSTRAINT `fk_visits_pal` FOREIGN KEY (`pal_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
  ADD CONSTRAINT `fk_visits_senior` FOREIGN KEY (`senior_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_visits_service` FOREIGN KEY (`service_category_id`) REFERENCES `service_categories` (`id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
