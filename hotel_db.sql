-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 03, 2026 at 07:25 AM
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
-- Database: `hotel_db`
--

-- --------------------------------------------------------

--
-- Table structure for table `addon`
--

CREATE TABLE `addon` (
  `addon_id` int(11) NOT NULL,
  `code` varchar(50) NOT NULL,
  `name` varchar(50) NOT NULL,
  `description` varchar(50) NOT NULL,
  `price` decimal(10,2) NOT NULL,
  `pricing_mode` enum('per_guest_night','per_booking','per_room','per_guest') NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `addon`
--

INSERT INTO `addon` (`addon_id`, `code`, `name`, `description`, `price`, `pricing_mode`) VALUES
(1, 'breakfast', 'Breakfast Buffet', 'Breakfast Buffet', 450.00, 'per_guest_night'),
(2, 'shuttle', 'Bus Terminal Shuttle', 'Bus Terminal Shuttle', 900.00, 'per_booking'),
(3, 'late', 'Late Check-out 4 PM', 'Late Check-out 4 PM', 1000.00, 'per_room'),
(4, 'tour', 'Baguio City Tour', 'Baguio City Tour', 1800.00, 'per_guest'),
(5, 'massage', 'Hilot Massage', 'Traditional Cordilleran Hilot Massage', 1500.00, 'per_guest'),
(6, 'hall', 'Function Hall', 'Private Function Hall Rental', 12000.00, 'per_booking');

-- --------------------------------------------------------

--
-- Table structure for table `booking`
--

CREATE TABLE `booking` (
  `booking_id` int(11) NOT NULL,
  `reference_no` varchar(50) NOT NULL,
  `guest_id` int(11) NOT NULL,
  `room_type_id` int(11) NOT NULL,
  `check_in_date` date NOT NULL,
  `check_out_date` date NOT NULL,
  `num_guests` int(11) NOT NULL,
  `num_rooms` int(11) NOT NULL,
  `status` enum('confirmed','checked-in','completed','cancelled') NOT NULL DEFAULT 'confirmed',
  `room_subtotal` decimal(10,2) NOT NULL,
  `weekend_surcharge` decimal(10,2) NOT NULL,
  `addons_total` decimal(10,2) NOT NULL,
  `service_charge` decimal(10,2) NOT NULL,
  `total_amount` decimal(10,2) NOT NULL,
  `created_at` datetime NOT NULL,
  `cancelled_at` datetime DEFAULT NULL,
  `handled_by` int(11) DEFAULT NULL,
  CONSTRAINT `chk_booking_dates` CHECK (`check_out_date` > `check_in_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `booking`
--

INSERT INTO `booking` (`booking_id`, `reference_no`, `guest_id`, `room_type_id`, `check_in_date`, `check_out_date`, `num_guests`, `num_rooms`, `status`, `room_subtotal`, `weekend_surcharge`, `addons_total`, `service_charge`, `total_amount`, `created_at`, `cancelled_at`, `handled_by`) VALUES
(1, 'VH-8AC7', 1, 1, '2026-12-02', '2026-12-04', 2, 1, 'confirmed', 6400.00, 0.00, 0.00, 640.00, 7040.00, '2026-12-01 14:45:04', NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `booking_addon`
--

CREATE TABLE `booking_addon` (
  `booking_id` int(11) NOT NULL,
  `addon_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1,
  `unit_price_at_booking` decimal(10,2) NOT NULL,
  `line_total` decimal(10,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `booking_room`
--

CREATE TABLE `booking_room` (
  `room_id` int(11) NOT NULL,
  `booking_id` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `gallery_photo`
--

CREATE TABLE `gallery_photo` (
  `photo_id` int(11) NOT NULL,
  `title` varchar(50) NOT NULL,
  `category` enum('rooms & views','dining','explore baguio','festivals & heritage') NOT NULL,
  `file_path` varchar(100) NOT NULL,
  `credit` varchar(50) NOT NULL,
  `license` varchar(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `guest`
--

CREATE TABLE `guest` (
  `guest_id` int(11) NOT NULL,
  `full_name` varchar(50) NOT NULL,
  `email` varchar(50) NOT NULL,
  `mobile_number` varchar(50) NOT NULL,
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `guest`
--

INSERT INTO `guest` (`guest_id`, `full_name`, `email`, `mobile_number`, `created_at`) VALUES
(1, 'Justin Licayan', 'jblicayan1@up.edu.ph', '09934612396', '2026-12-01 14:45:04');

-- --------------------------------------------------------

--
-- Table structure for table `inquiry`
--

CREATE TABLE `inquiry` (
  `inquiry_id` int(11) NOT NULL,
  `handled_by` int(11) DEFAULT NULL,
  `sender_name` varchar(50) NOT NULL,
  `email` varchar(50) NOT NULL,
  `topic` enum('room_reservation','group_booking','shuttle_tour','other') NOT NULL,
  `message` text NOT NULL,
  `status` enum('new','replied','closed') NOT NULL DEFAULT 'new',
  `created_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `inquiry`
--

INSERT INTO `inquiry` (`inquiry_id`, `handled_by`, `sender_name`, `email`, `topic`, `message`, `status`, `created_at`) VALUES
(1, NULL, 'Justin Reuben', 'jblicayan1@up.edu.ph', 'room_reservation', 'Wituwiturde', 'new', '2026-12-01 15:49:57');

-- --------------------------------------------------------

--
-- Table structure for table `payment`
--

CREATE TABLE `payment` (
  `payment_id` int(11) NOT NULL,
  `booking_id` int(11) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `method` enum('cash','gcash','card') NOT NULL,
  `paid_at` datetime NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `rate_policy`
--

CREATE TABLE `rate_policy` (
  `policy_id` int(11) NOT NULL,
  `name` varchar(50) NOT NULL,
  `value` decimal(10,2) NOT NULL,
  `description` text NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `rate_policy`
--

INSERT INTO `rate_policy` (`policy_id`, `name`, `value`, `description`) VALUES
(1, 'weekend_surcharge', 0.15, '15% surcharge on Friday and Saturday nights'),
(2, 'service_charge', 0.10, '10% hotel service charge'),
(3, 'free_cancellation_hours', 72.00, '72-hour free cancellation window before check-in');

-- --------------------------------------------------------

--
-- Table structure for table `review`
--

CREATE TABLE `review` (
  `review_id` int(11) NOT NULL,
  `reviewer_name` varchar(50) NOT NULL,
  `traveler_type` enum('couple','family','solo','business','barkada') NOT NULL,
  `rating` int(11) NOT NULL,
  `message` text DEFAULT NULL,
  `created_at` datetime NOT NULL,
  `is_published` tinyint(1) NOT NULL DEFAULT 1,
  `room_type_id` int(11) DEFAULT NULL,
  `booking_id` int(11) DEFAULT NULL,
  CONSTRAINT `chk_review_rating` CHECK (`rating` BETWEEN 1 AND 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `review`
--

INSERT INTO `review` (`review_id`, `reviewer_name`, `traveler_type`, `rating`, `message`, `created_at`, `is_published`, `room_type_id`, `booking_id`) VALUES
(1, 'Maria Reyes', 'couple', 5, 'Walking distance to Session Road and Burnham Park! The fireplace lounge made our Baguio evenings unforgettable.', '2026-12-01 15:23:57', 1, 2, NULL),
(2, 'Jun Dizon', 'family', 5, 'Spacious room for the whole family, hot showers, and strawberry taho at breakfast. Will return for Panagbenga!', '2026-12-01 15:23:57', 1, 3, NULL),
(3, 'Angela Tan', 'business', 4, 'Quiet room, reliable fiber Wi-Fi for work calls, and warm Cordilleran staff who remembered my coffee order.', '2026-12-01 15:23:57', 1, 1, NULL),
(4, 'Carlo Mendoza', 'couple', 5, 'Panoramic city lights at night and spotless rooms. Best anniversary stay we have had up north.', '2026-12-01 15:23:59', 1, 4, NULL),
(9, 'Justin Licayan', 'solo', 5, 'Grabe ang ganda pero bakit may tax sa kape :<', '2026-12-01 15:41:07', 1, 3, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `room`
--

CREATE TABLE `room` (
  `room_id` int(11) NOT NULL,
  `room_type_id` int(11) NOT NULL,
  `room_number` varchar(50) NOT NULL,
  `floor` int(11) NOT NULL,
  `status` enum('available','occupied','maintenance') NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------

--
-- Table structure for table `room_type`
--

CREATE TABLE `room_type` (
  `room_type_id` int(11) NOT NULL,
  `code` varchar(50) NOT NULL,
  `name` varchar(50) NOT NULL,
  `base_rate` decimal(10,2) NOT NULL,
  `max_capacity` int(11) NOT NULL,
  `size_sqm` int(11) NOT NULL,
  `bed_config` varchar(100) NOT NULL,
  `description` text NOT NULL,
  `photo_path` varchar(255) NOT NULL,
  `breakfast_included` tinyint(1) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `room_type`
--

INSERT INTO `room_type` (`room_type_id`, `code`, `name`, `base_rate`, `max_capacity`, `size_sqm`, `bed_config`, `description`, `photo_path`, `breakfast_included`) VALUES
(1, 'standard', 'Pine Classic Room', 3500.00, 2, 24, '1 Queen bed', 'Cozy room with pine garden views, hot shower, wool blankets, and free Wi-Fi.', 'images/room-standard.jpg', 0),
(2, 'deluxe', 'Deluxe Mountain View', 4800.00, 2, 32, '1 King bed', 'Private balcony facing the Cordillera mountains, plus breakfast for two.', 'images/room-deluxe.jpg', 1),
(3, 'family', 'Family Highland Room', 6500.00, 4, 40, '2 Double beds', 'Spacious room for families or barkadas overlooking Burnham Park, with breakfast for four.', 'images/room-family.jpg', 1),
(4, 'suite', 'Session Executive Suite', 9800.00, 3, 58, '1 King + sofa bed', 'Separate living room, electric fireplace, soaking tub, and Baguio night lights view.', 'images/room-suite.jpg', 1);

-- --------------------------------------------------------

--
-- Table structure for table `staff`
--

CREATE TABLE `staff` (
  `staff_id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password_hash` varchar(255) NOT NULL,
  `full_name` varchar(50) NOT NULL,
  `role` enum('admin','manager','front_desk','housekeeping','kitchen') NOT NULL,
  `is_active` tinyint(1) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `staff`
--

INSERT INTO `staff` (`staff_id`, `username`, `password_hash`, `full_name`, `role`, `is_active`) VALUES
(1, 'admin', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Front Desk Admin', 'admin', 1);

--
-- Indexes for dumped tables
--

--
-- Indexes for table `addon`
--
ALTER TABLE `addon`
  ADD PRIMARY KEY (`addon_id`),
  ADD UNIQUE KEY `uq_addon_code` (`code`),
  ADD UNIQUE KEY `addon_id` (`addon_id`);

--
-- Indexes for table `booking`
--
ALTER TABLE `booking`
  ADD PRIMARY KEY (`booking_id`),
  ADD UNIQUE KEY `reference_no` (`reference_no`),
  ADD KEY `room_type_id` (`room_type_id`),
  ADD KEY `guest_id` (`guest_id`),
  ADD KEY `handled_by` (`handled_by`);

--
-- Indexes for table `booking_addon`
--
ALTER TABLE `booking_addon`
  ADD PRIMARY KEY (`booking_id`,`addon_id`),
  ADD KEY `idx_addon_id` (`addon_id`);

--
-- Indexes for table `booking_room`
--
ALTER TABLE `booking_room`
  ADD PRIMARY KEY (`room_id`,`booking_id`),
  ADD KEY `idx_booking_id` (`booking_id`);

--
-- Indexes for table `gallery_photo`
--
ALTER TABLE `gallery_photo`
  ADD PRIMARY KEY (`photo_id`),
  ADD UNIQUE KEY `photo_id` (`photo_id`);

--
-- Indexes for table `guest`
--
ALTER TABLE `guest`
  ADD PRIMARY KEY (`guest_id`);

--
-- Indexes for table `inquiry`
--
ALTER TABLE `inquiry`
  ADD PRIMARY KEY (`inquiry_id`),
  ADD KEY `handled_by` (`handled_by`);

--
-- Indexes for table `payment`
--
ALTER TABLE `payment`
  ADD PRIMARY KEY (`payment_id`),
  ADD KEY `booking_id` (`booking_id`);

--
-- Indexes for table `rate_policy`
--
ALTER TABLE `rate_policy`
  ADD PRIMARY KEY (`policy_id`);

--
-- Indexes for table `review`
--
ALTER TABLE `review`
  ADD PRIMARY KEY (`review_id`),
  ADD KEY `idx_room_type_id` (`room_type_id`),
  ADD KEY `idx_booking_id` (`booking_id`);

--
-- Indexes for table `room`
--
ALTER TABLE `room`
  ADD PRIMARY KEY (`room_id`),
  ADD UNIQUE KEY `uq_room_number` (`room_number`),
  ADD KEY `idx_room_type_id` (`room_type_id`);

--
-- Indexes for table `room_type`
--
ALTER TABLE `room_type`
  ADD PRIMARY KEY (`room_type_id`),
  ADD UNIQUE KEY `uq_room_type_code` (`code`),
  ADD UNIQUE KEY `room_type_id` (`room_type_id`);

--
-- Indexes for table `staff`
--
ALTER TABLE `staff`
  ADD PRIMARY KEY (`staff_id`),
  ADD UNIQUE KEY `uq_staff_username` (`username`),
  ADD UNIQUE KEY `staff_id` (`staff_id`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `addon`
--
ALTER TABLE `addon`
  MODIFY `addon_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT for table `booking`
--
ALTER TABLE `booking`
  MODIFY `booking_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `gallery_photo`
--
ALTER TABLE `gallery_photo`
  MODIFY `photo_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `guest`
--
ALTER TABLE `guest`
  MODIFY `guest_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `inquiry`
--
ALTER TABLE `inquiry`
  MODIFY `inquiry_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- AUTO_INCREMENT for table `payment`
--
ALTER TABLE `payment`
  MODIFY `payment_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `rate_policy`
--
ALTER TABLE `rate_policy`
  MODIFY `policy_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `review`
--
ALTER TABLE `review`
  MODIFY `review_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `room`
--
ALTER TABLE `room`
  MODIFY `room_id` int(11) NOT NULL AUTO_INCREMENT;

--
-- AUTO_INCREMENT for table `room_type`
--
ALTER TABLE `room_type`
  MODIFY `room_type_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- AUTO_INCREMENT for table `staff`
--
ALTER TABLE `staff`
  MODIFY `staff_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=2;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `booking`
--
ALTER TABLE `booking`
  ADD CONSTRAINT `booking_ibfk_1` FOREIGN KEY (`room_type_id`) REFERENCES `room_type` (`room_type_id`),
  ADD CONSTRAINT `booking_ibfk_2` FOREIGN KEY (`guest_id`) REFERENCES `guest` (`guest_id`),
  ADD CONSTRAINT `booking_ibfk_3` FOREIGN KEY (`handled_by`) REFERENCES `staff` (`staff_id`);

--
-- Constraints for table `booking_addon`
--
ALTER TABLE `booking_addon`
  ADD CONSTRAINT `fk_booking_addon_addon` FOREIGN KEY (`addon_id`) REFERENCES `addon` (`addon_id`),
  ADD CONSTRAINT `fk_booking_addon_booking` FOREIGN KEY (`booking_id`) REFERENCES `booking` (`booking_id`) ON DELETE CASCADE;

--
-- Constraints for table `booking_room`
--
ALTER TABLE `booking_room`
  ADD CONSTRAINT `fk_booking_room_booking` FOREIGN KEY (`booking_id`) REFERENCES `booking` (`booking_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `fk_booking_room_room` FOREIGN KEY (`room_id`) REFERENCES `room` (`room_id`);

--
-- Constraints for table `inquiry`
--
ALTER TABLE `inquiry`
  ADD CONSTRAINT `inquiry_ibfk_1` FOREIGN KEY (`handled_by`) REFERENCES `staff` (`staff_id`);

--
-- Constraints for table `payment`
--
ALTER TABLE `payment`
  ADD CONSTRAINT `payment_ibfk_1` FOREIGN KEY (`booking_id`) REFERENCES `booking` (`booking_id`);

--
-- Constraints for table `review`
--
ALTER TABLE `review`
  ADD CONSTRAINT `review_ibfk_1` FOREIGN KEY (`room_type_id`) REFERENCES `room_type` (`room_type_id`),
  ADD CONSTRAINT `review_ibfk_2` FOREIGN KEY (`booking_id`) REFERENCES `booking` (`booking_id`);

--
-- Constraints for table `room`
--
ALTER TABLE `room`
  ADD CONSTRAINT `room_ibfk_1` FOREIGN KEY (`room_type_id`) REFERENCES `room_type` (`room_type_id`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
