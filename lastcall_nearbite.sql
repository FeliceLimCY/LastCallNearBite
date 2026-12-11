-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Host: 127.0.0.1
-- Generation Time: Dec 11, 2026 at 09:50 PM
-- Server version: 10.4.32-MariaDB
-- PHP Version: 8.1.25

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `lastcall_nearbite`
--

-- --------------------------------------------------------

--
-- Table structure for table `categories`
--

CREATE TABLE `categories` (
  `categoryId` int(11) NOT NULL,
  `categoryName` varchar(50) NOT NULL,
  `categoryDesc` varchar(100) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `categories`
--

INSERT INTO `categories` (`categoryId`, `categoryName`, `categoryDesc`) VALUES
(1, 'Bakery & Pastries', 'Freshly baked breads, croissants, puffs, and artisanal pastries.'),
(2, 'Ready-to-Eat', 'Prepared meals, sandwiches, and bento boxes ready for immediate consumption.'),
(3, 'Chilled Cakes & Desserts', 'Refrigerated sliced cakes, tarts, and sweet treats.');

-- --------------------------------------------------------

--
-- Table structure for table `consumers`
--

CREATE TABLE `consumers` (
  `consumerId` int(11) NOT NULL,
  `latitude` decimal(10,8) DEFAULT NULL,
  `longitude` decimal(11,8) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `consumers`
--

INSERT INTO `consumers` (`consumerId`, `latitude`, `longitude`) VALUES
(11, 3.11621000, 101.76608800),
(13, 3.21310000, 101.72260000),
(14, 3.21310000, 101.72260000),
(15, 3.21310000, 101.72260000),
(16, 3.21310000, 101.72260000),
(18, 3.21310000, 101.72260000);

-- --------------------------------------------------------

--
-- Table structure for table `ingredients`
--

CREATE TABLE `ingredients` (
  `ingredientId` int(11) NOT NULL,
  `ingredientName` varchar(100) NOT NULL,
  `allergenNote` varchar(50) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `ingredients`
--

INSERT INTO `ingredients` (`ingredientId`, `ingredientName`, `allergenNote`) VALUES
(1, 'Wheat Flour', 'Gluten'),
(2, 'Fresh Butter', 'Dairy'),
(3, 'Whole Milk', 'Dairy'),
(4, 'Eggs', 'Eggs'),
(5, 'Soy Lecithin', 'Soy'),
(6, 'Peanut Butter', 'Legumes'),
(7, 'Tree Nuts', 'Nuts'),
(8, 'Sesame', 'Sesame');

-- --------------------------------------------------------

--
-- Table structure for table `ingredient_lists`
--

CREATE TABLE `ingredient_lists` (
  `itemId` int(11) NOT NULL,
  `ingredientId` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `ingredient_lists`
--

INSERT INTO `ingredient_lists` (`itemId`, `ingredientId`) VALUES
(13, 1),
(14, 1),
(15, 1),
(16, 1),
(17, 1),
(18, 1),
(19, 1),
(20, 1),
(13, 2),
(15, 2),
(16, 2),
(17, 2),
(20, 2),
(13, 3),
(16, 3),
(17, 3),
(18, 3),
(20, 3),
(13, 4),
(14, 4),
(16, 4),
(17, 4),
(18, 4),
(20, 4),
(23, 4),
(21, 8),
(22, 8);

-- --------------------------------------------------------

--
-- Table structure for table `items`
--

CREATE TABLE `items` (
  `itemId` int(11) NOT NULL,
  `itemName` varchar(50) NOT NULL,
  `availableQty` int(11) NOT NULL,
  `oriPrice` decimal(8,2) NOT NULL,
  `discPrice` decimal(8,2) NOT NULL,
  `itemPhoto` varchar(255) NOT NULL,
  `pickupStartTime` time NOT NULL,
  `pickupEndTime` time NOT NULL,
  `itemStatus` varchar(20) NOT NULL,
  `vendorId` int(11) NOT NULL,
  `categoryId` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `items`
--

INSERT INTO `items` (`itemId`, `itemName`, `availableQty`, `oriPrice`, `discPrice`, `itemPhoto`, `pickupStartTime`, `pickupEndTime`, `itemStatus`, `vendorId`, `categoryId`) VALUES
(13, 'Chocolate Roll', 3, 13.00, 10.00, 'item_8_1795793149.jpg', '20:00:00', '21:30:00', 'Active', 8, 3),
(14, 'Curry Chicken Bun', 5, 5.00, 3.50, 'item_8_1795793359.jpg', '20:00:00', '21:30:00', 'Active', 8, 1),
(15, 'Ham Cheese Toast', 3, 3.50, 2.00, 'item_8_1795793519.jpg', '20:00:00', '21:30:00', 'Active', 8, 1),
(16, 'Chocolate Muffin 3 pcs', 2, 5.50, 4.50, 'item_12_1795794377.jpg', '19:00:00', '20:00:00', 'Active', 12, 3),
(17, 'Butter Crossaint', 3, 3.00, 2.00, 'item_12_1795794610.jpg', '19:00:00', '20:00:00', 'Active', 12, 1),
(18, 'Pandan Layer Cake', 3, 14.00, 10.00, 'item_19_1795795607.jpg', '20:40:00', '22:00:00', 'Active', 19, 3),
(19, 'Sourdough Bread', 2, 18.00, 12.00, 'item_19_1795795736.jpg', '20:40:00', '22:00:00', 'Active', 19, 1),
(20, 'Egg Tart 2pcs', 5, 5.00, 3.50, 'item_19_1795795826.jpg', '20:40:00', '22:00:00', 'Active', 19, 1),
(21, 'Chicken Karaage Bento', 3, 15.00, 11.00, 'item_17_1795796260.jpg', '20:00:00', '22:00:00', 'Active', 17, 2),
(22, 'Grilled Fish Bento', 2, 18.00, 13.00, 'item_17_1795796334.jpg', '20:00:00', '22:00:00', 'Active', 17, 2),
(23, 'Chicken Fried Rice Bento', 2, 13.00, 9.00, 'item_17_1795796453.jpg', '20:00:00', '22:00:00', 'Active', 17, 2);

-- --------------------------------------------------------

--
-- Table structure for table `reservations`
--

CREATE TABLE `reservations` (
  `reservationId` int(11) NOT NULL,
  `reservationCode` varchar(6) NOT NULL,
  `reservationStatus` varchar(30) NOT NULL,
  `reservationDatetime` datetime NOT NULL,
  `pickupCutoff` datetime NOT NULL,
  `completedDatetime` datetime DEFAULT NULL,
  `paymentMethod` varchar(30) DEFAULT NULL,
  `consumerId` int(11) NOT NULL,
  `vendorId` int(11) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `reservations`
--

INSERT INTO `reservations` (`reservationId`, `reservationCode`, `reservationStatus`, `reservationDatetime`, `pickupCutoff`, `completedDatetime`, `paymentMethod`, `consumerId`, `vendorId`) VALUES
(1, 'NB3001', 'Collected', '2026-10-29 20:10:00', '2026-10-29 22:00:00', '2026-10-29 20:42:00', 'Cash', 11, 17),
(2, 'NB2702', 'Collected', '2026-11-01 20:25:00', '2026-11-01 22:00:00', '2026-11-01 21:05:00', 'DuitNow QR', 13, 17),
(3, 'NB2303', 'Expired', '2026-11-05 20:15:00', '2026-11-05 22:00:00', NULL, NULL, 14, 17),
(4, 'NB1904', 'Collected', '2026-11-09 20:05:00', '2026-11-09 22:00:00', '2026-11-09 20:35:00', 'DuitNow QR', 15, 17),
(5, 'NB1405', 'Collected', '2026-11-14 20:30:00', '2026-11-14 22:00:00', '2026-11-14 21:12:00', 'Cash', 16, 17),
(6, 'NB0906', 'Cancelled', '2026-11-19 20:10:00', '2026-11-19 22:00:00', NULL, NULL, 18, 17),
(7, 'NB0507', 'Collected', '2026-11-23 20:18:00', '2026-11-23 22:00:00', '2026-11-23 20:50:00', 'DuitNow QR', 11, 17),
(8, 'NB0208', 'Collected', '2026-11-26 20:20:00', '2026-11-26 22:00:00', '2026-11-26 21:00:00', 'Cash', 13, 17),
(9, 'SB2401', 'Collected', '2026-11-04 20:05:00', '2026-11-04 21:30:00', '2026-11-04 20:33:00', 'DuitNow QR', 11, 8),
(10, 'SB1802', 'Collected', '2026-11-10 20:15:00', '2026-11-10 21:30:00', '2026-11-10 20:48:00', 'Cash', 14, 8),
(11, 'SB1103', 'Expired', '2026-11-17 20:20:00', '2026-11-17 21:30:00', NULL, NULL, 15, 8),
(12, 'SB0604', 'Collected', '2026-11-22 20:12:00', '2026-11-22 21:30:00', '2026-11-22 20:40:00', 'DuitNow QR', 16, 8),
(13, 'SB0205', 'Collected', '2026-11-26 20:25:00', '2026-11-26 21:30:00', '2026-11-26 20:55:00', 'Cash', 18, 8),
(14, 'RT1801', 'Collected', '2026-11-10 20:45:00', '2026-11-10 22:00:00', '2026-11-10 21:15:00', 'Cash', 11, 19),
(15, 'RT1202', 'Collected', '2026-11-16 20:50:00', '2026-11-16 22:00:00', '2026-11-16 21:20:00', 'DuitNow QR', 13, 19),
(16, 'RT0703', 'Cancelled', '2026-11-21 20:42:00', '2026-11-21 22:00:00', NULL, NULL, 14, 19),
(17, 'RT0104', 'Collected', '2026-11-27 20:48:00', '2026-11-27 22:00:00', '2026-11-27 21:18:00', 'DuitNow QR', 11, 19),
(18, 'BL1001', 'Collected', '2026-11-18 19:05:00', '2026-11-18 20:00:00', '2026-11-18 19:30:00', 'Cash', 15, 12),
(19, 'BL0402', 'Expired', '2026-11-24 19:10:00', '2026-11-24 20:00:00', NULL, NULL, 16, 12),
(20, 'BL0103', 'Collected', '2026-11-27 19:12:00', '2026-11-27 20:00:00', '2026-11-27 19:38:00', 'DuitNow QR', 18, 12),
(21, 'NB0021', 'Expired', '2026-11-28 00:21:49', '2026-11-28 03:41:49', NULL, NULL, 11, 17),
(22, 'VZ4D8Z', 'Reserved', '2026-11-28 14:52:43', '2026-11-28 21:30:00', NULL, NULL, 11, 8),
(23, 'MC8E6K', 'Collected', '2026-11-28 15:00:46', '2026-11-28 20:00:00', '2026-11-28 15:02:33', 'Cash', 11, 12);

-- --------------------------------------------------------

--
-- Table structure for table `reservation_items`
--

CREATE TABLE `reservation_items` (
  `reservationId` int(11) NOT NULL,
  `itemId` int(11) NOT NULL,
  `qty` int(11) NOT NULL,
  `unitPrice` decimal(8,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `reservation_items`
--

INSERT INTO `reservation_items` (`reservationId`, `itemId`, `qty`, `unitPrice`) VALUES
(1, 21, 1, 11.00),
(1, 23, 1, 9.00),
(2, 22, 1, 13.00),
(3, 23, 2, 9.00),
(4, 21, 2, 11.00),
(5, 22, 1, 13.00),
(5, 23, 1, 9.00),
(6, 21, 1, 11.00),
(7, 23, 2, 9.00),
(8, 22, 1, 13.00),
(9, 14, 2, 3.50),
(9, 15, 1, 2.00),
(10, 13, 1, 10.00),
(11, 14, 2, 3.50),
(12, 15, 3, 2.00),
(13, 13, 1, 10.00),
(13, 14, 1, 3.50),
(14, 20, 2, 3.50),
(15, 18, 1, 10.00),
(16, 19, 1, 12.00),
(17, 18, 1, 10.00),
(17, 20, 2, 3.50),
(18, 16, 1, 4.50),
(18, 17, 2, 2.00),
(19, 17, 2, 2.00),
(20, 16, 2, 4.50),
(21, 21, 1, 11.00),
(22, 15, 1, 2.00),
(23, 16, 1, 4.50),
(23, 17, 2, 2.00);

-- --------------------------------------------------------

--
-- Table structure for table `users`
--

CREATE TABLE `users` (
  `userId` int(11) NOT NULL,
  `userName` varchar(30) NOT NULL,
  `email` varchar(50) NOT NULL,
  `pwd` varchar(255) NOT NULL,
  `phoneNo` varchar(20) NOT NULL,
  `role` varchar(20) NOT NULL,
  `createdDatetime` datetime NOT NULL,
  `verify_token` varchar(100) DEFAULT NULL,
  `is_verified` tinyint(1) DEFAULT 1,
  `reset_token` varchar(100) DEFAULT NULL,
  `reset_expires` datetime DEFAULT NULL,
  `avatar` varchar(255) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `users`
--

INSERT INTO `users` (`userId`, `userName`, `email`, `pwd`, `phoneNo`, `role`, `createdDatetime`, `verify_token`, `is_verified`, `reset_token`, `reset_expires`, `avatar`) VALUES
(8, 'Spades Bakery', 'spades@gmail.com', '$2y$12$4xw/jzjqM3l.YfZHwInIKulU0s4t/yc5ft4yHSxiryKesEzReIK9a', '010-1234567', 'Vendor', '2026-11-27 23:22:34', NULL, 1, NULL, NULL, 'avatar_8_1795793567.jpg'),
(11, 'Felice Lim', 'felicelcy-wm23@student.tarc.edu.my', '$2y$12$LqwiJDmfzyeMLYAn8OluxOMofEmDeWYFmto7vtADjGIrBbyWhc1AS', '0162150073', 'Consumer', '2026-11-27 23:38:39', NULL, 1, NULL, NULL, NULL),
(12, 'BLB Bakery', 'blb@gmail.com', '$2y$12$YBw5J6sEEl.gbs2Vgpxa6uQuFO9r6LJz3mGrTAE6bxi/sdR0taqmu', '010-2345678', 'Vendor', '2026-11-27 23:42:56', NULL, 1, NULL, NULL, 'avatar_12_1795795911.jpg'),
(13, 'Jane', 'jane123@gmail.com', '$2y$12$InrUlI3Xx8DqSlOHKxyls.2AOSdYAwfoTWAGz6Ze4627rlcl9Piom', '010-2345677', 'Consumer', '2026-11-27 23:50:50', NULL, 1, NULL, NULL, NULL),
(14, 'Jack Lee', 'jacklee12@gmail.com', '$2y$12$M5TZPLoB3ANpLtKQG5Yprur.HU8uJyRm1KhbNV916fvP0qACPp.VO', '010-2345666', 'Consumer', '2026-11-27 23:51:46', NULL, 1, NULL, NULL, NULL),
(15, 'Adam Mohd', 'adam33@gmail.com', '$2y$12$lVXCKABR4B.cJBmOB.RTO.IXI./9daFjeYm8nFyPPq1NavkFgceeq', '010-2345679', 'Consumer', '2026-11-27 23:53:02', NULL, 1, NULL, NULL, NULL),
(16, 'Jia Ling', 'jialing90@gmail.com', '$2y$12$TP1iNIUpFPacbtLukm657OzMsE3eVVeliiUZ8pbAl7J689X7klW2e', '012-1234567', 'Consumer', '2026-11-27 23:54:32', NULL, 1, NULL, NULL, NULL),
(17, 'Nihon Bento', 'nihon@bt.com', '$2y$12$riXeyXKrjB8csHJpTyTnp.uIt/Q4pErNhnbr6CtmY6V2K4i/Zyb7u', '019-1234567', 'Vendor', '2026-11-27 23:57:23', NULL, 1, NULL, NULL, 'avatar_17_1795796574.jpg'),
(18, 'Raymond', 'raymond99@gmail.com', '$2y$12$v4ABLbEajvlVHH08iidmNuXV51pJoElgQFY8DEd/A/ZgTtUeFMjJi', '018-8001234', 'Consumer', '2026-11-27 23:58:06', NULL, 1, NULL, NULL, NULL),
(19, 'RT Pastry', 'rtpastry@rt.com', '$2y$12$kEqQQFxWTW236gJhrbITSu5X0qrwZk39A/RgJ7hqKYBZ9qPK1uujO', '015-5551234', 'Vendor', '2026-11-28 00:01:24', NULL, 1, NULL, NULL, 'avatar_19_1795795456.png'),
(20, 'Tea Time Bakery', 'ttbakery@gmail.com', '$2y$12$9Ax0QOotEk6k6vHrXezWKeZd9D/82rvjIe7KmNWgOVs.5Dkuve6y6', '019-2345678', 'Vendor', '2026-11-28 01:05:32', NULL, 1, NULL, NULL, NULL);

-- --------------------------------------------------------

--
-- Table structure for table `vendors`
--

CREATE TABLE `vendors` (
  `vendorId` int(11) NOT NULL,
  `storeName` varchar(50) NOT NULL,
  `storeAdd` varchar(255) NOT NULL,
  `latitude` decimal(10,8) NOT NULL,
  `longitude` decimal(11,8) NOT NULL,
  `halalStatus` varchar(30) NOT NULL,
  `openingTime` time NOT NULL,
  `closingTime` time NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

--
-- Dumping data for table `vendors`
--

INSERT INTO `vendors` (`vendorId`, `storeName`, `storeAdd`, `latitude`, `longitude`, `halalStatus`, `openingTime`, `closingTime`) VALUES
(8, 'Spades Bakery', '10, Jalan Perubatan 2, Pandan Indah, 55100 Kuala Lumpur, Selangor', 3.12868560, 101.75141990, 'Halal Certified', '09:00:00', '21:30:00'),
(12, 'BLB Bakery', 'NO.8, Jalan Bunga Tanjung 10, Taman Seraya, 68000 Ampang, Selangor', 3.21310000, 101.72260000, 'Non-Halal', '09:00:00', '20:00:00'),
(17, 'Nihon Bento', 'B-G-7 & B-G-8, Plaza Prima Setapak, Jalan Prima Setapak 1, Taman Setapak, 53100 Kuala Lumpur, Wilayah Persekutuan Kuala Lumpur', 3.21310000, 101.72260000, 'Halal Certified', '09:00:00', '22:00:00'),
(19, 'RT Patry', 'G-03, Ground Floor, Setapak Central, 67, Jln Taman Ibu Kota, Taman Danau Kota, 53300 Kuala Lumpur, Wilayah Persekutuan Kuala Lumpur', 3.21310000, 101.72260000, 'Halal Certified', '10:00:00', '22:00:00'),
(20, 'Tea Time Bakery', '22, Jalan Bunga Tanjung 8a, Taman Muda, 56100 Kuala Lumpur, Wilayah Persekutuan Kuala Lumpur', 3.12016630, 101.76051570, 'Non-Halal', '08:00:00', '21:00:00');

--
-- Indexes for dumped tables
--

--
-- Indexes for table `categories`
--
ALTER TABLE `categories`
  ADD PRIMARY KEY (`categoryId`);

--
-- Indexes for table `consumers`
--
ALTER TABLE `consumers`
  ADD PRIMARY KEY (`consumerId`);

--
-- Indexes for table `ingredients`
--
ALTER TABLE `ingredients`
  ADD PRIMARY KEY (`ingredientId`);

--
-- Indexes for table `ingredient_lists`
--
ALTER TABLE `ingredient_lists`
  ADD PRIMARY KEY (`ingredientId`,`itemId`),
  ADD KEY `itemId` (`itemId`);

--
-- Indexes for table `items`
--
ALTER TABLE `items`
  ADD PRIMARY KEY (`itemId`),
  ADD KEY `vendorId` (`vendorId`),
  ADD KEY `idx_category` (`categoryId`);

--
-- Indexes for table `reservations`
--
ALTER TABLE `reservations`
  ADD PRIMARY KEY (`reservationId`),
  ADD KEY `fk_res_consumer` (`consumerId`),
  ADD KEY `fk_res_vendor` (`vendorId`);

--
-- Indexes for table `reservation_items`
--
ALTER TABLE `reservation_items`
  ADD PRIMARY KEY (`reservationId`,`itemId`),
  ADD KEY `itemId` (`itemId`);

--
-- Indexes for table `users`
--
ALTER TABLE `users`
  ADD PRIMARY KEY (`userId`);

--
-- Indexes for table `vendors`
--
ALTER TABLE `vendors`
  ADD PRIMARY KEY (`vendorId`);

--
-- AUTO_INCREMENT for dumped tables
--

--
-- AUTO_INCREMENT for table `categories`
--
ALTER TABLE `categories`
  MODIFY `categoryId` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=4;

--
-- AUTO_INCREMENT for table `consumers`
--
ALTER TABLE `consumers`
  MODIFY `consumerId` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=19;

--
-- AUTO_INCREMENT for table `ingredients`
--
ALTER TABLE `ingredients`
  MODIFY `ingredientId` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=9;

--
-- AUTO_INCREMENT for table `items`
--
ALTER TABLE `items`
  MODIFY `itemId` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=24;

--
-- AUTO_INCREMENT for table `reservations`
--
ALTER TABLE `reservations`
  MODIFY `reservationId` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=24;

--
-- AUTO_INCREMENT for table `users`
--
ALTER TABLE `users`
  MODIFY `userId` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=21;

--
-- AUTO_INCREMENT for table `vendors`
--
ALTER TABLE `vendors`
  MODIFY `vendorId` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=21;

--
-- Constraints for dumped tables
--

--
-- Constraints for table `consumers`
--
ALTER TABLE `consumers`
  ADD CONSTRAINT `fk_consumer_user` FOREIGN KEY (`consumerId`) REFERENCES `users` (`userId`) ON DELETE CASCADE ON UPDATE CASCADE;

--
-- Constraints for table `ingredient_lists`
--
ALTER TABLE `ingredient_lists`
  ADD CONSTRAINT `ingredient_lists_ibfk_1` FOREIGN KEY (`ingredientId`) REFERENCES `ingredients` (`ingredientId`),
  ADD CONSTRAINT `ingredient_lists_ibfk_2` FOREIGN KEY (`itemId`) REFERENCES `items` (`itemId`);

--
-- Constraints for table `items`
--
ALTER TABLE `items`
  ADD CONSTRAINT `items_ibfk_1` FOREIGN KEY (`vendorId`) REFERENCES `vendors` (`vendorId`),
  ADD CONSTRAINT `items_ibfk_2` FOREIGN KEY (`categoryId`) REFERENCES `categories` (`categoryId`);

--
-- Constraints for table `reservations`
--
ALTER TABLE `reservations`
  ADD CONSTRAINT `fk_res_consumer` FOREIGN KEY (`consumerId`) REFERENCES `consumers` (`consumerId`) ON UPDATE CASCADE,
  ADD CONSTRAINT `fk_res_vendor` FOREIGN KEY (`vendorId`) REFERENCES `vendors` (`vendorId`) ON UPDATE CASCADE,
  ADD CONSTRAINT `reservations_ibfk_1` FOREIGN KEY (`consumerId`) REFERENCES `consumers` (`consumerId`),
  ADD CONSTRAINT `reservations_ibfk_2` FOREIGN KEY (`vendorId`) REFERENCES `vendors` (`vendorId`);

--
-- Constraints for table `reservation_items`
--
ALTER TABLE `reservation_items`
  ADD CONSTRAINT `reservation_items_ibfk_1` FOREIGN KEY (`itemId`) REFERENCES `items` (`itemId`),
  ADD CONSTRAINT `reservation_items_ibfk_2` FOREIGN KEY (`reservationId`) REFERENCES `reservations` (`reservationId`);

--
-- Constraints for table `vendors`
--
ALTER TABLE `vendors`
  ADD CONSTRAINT `fk_vendor_user` FOREIGN KEY (`vendorId`) REFERENCES `users` (`userId`) ON DELETE CASCADE ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
