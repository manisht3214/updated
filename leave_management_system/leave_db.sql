-- --------------------------------------------------------
-- Host:                         127.0.0.1
-- Server version:               10.11.16-MariaDB - MariaDB Server
-- Server OS:                    Win64
-- HeidiSQL Version:             12.20.0.7320
-- --------------------------------------------------------

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET NAMES utf8 */;
/*!50503 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;


-- Dumping database structure for leave_db
CREATE DATABASE IF NOT EXISTS `leave_db` /*!40100 DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci */;
USE `leave_db`;

-- Dumping structure for table leave_db.tbl_employee
CREATE TABLE IF NOT EXISTS `tbl_employee` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `sn` int(11) NOT NULL DEFAULT 0,
  `full_name` varchar(50) DEFAULT NULL,
  `rank_id` int(11) DEFAULT NULL,
  `computer_no` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_tbl_employee_computer_no` (`computer_no`)
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Dumping data for table leave_db.tbl_employee: ~3 rows (approximately)
INSERT INTO `tbl_employee` (`id`, `sn`, `full_name`, `rank_id`, `computer_no`) VALUES
	(11, 1, 'Manish Tamang', 47, '314940'),
	(12, 2, 'Sushant Shrestha', 47, '314950'),
	(14, 4, 'Manish Moktan', 12, '494040');

-- Dumping structure for table leave_db.tbl_leave
CREATE TABLE IF NOT EXISTS `tbl_leave` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `name` int(11) NOT NULL DEFAULT 0,
  `leave_from` varchar(50) NOT NULL DEFAULT '',
  `leave_to` varchar(50) NOT NULL DEFAULT '',
  `leave_type` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_tbl_leave_employee_dates` (`name`,`leave_from`,`leave_to`)
) ENGINE=InnoDB AUTO_INCREMENT=15 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Dumping data for table leave_db.tbl_leave: ~1 rows (approximately)

-- Dumping structure for table leave_db.tbl_leave_type
CREATE TABLE IF NOT EXISTS `tbl_leave_type` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(60) NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_leave_type_name` (`name`)
) ENGINE=InnoDB AUTO_INCREMENT=16 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Dumping data for table leave_db.tbl_leave_type: ~5 rows (approximately)
INSERT INTO `tbl_leave_type` (`id`, `name`) VALUES
	(1, 'Annual Leave'),
	(2, 'Sick Leave'),
	(3, 'Casual Leave'),
	(4, 'Unpaid Leave'),
	(5, 'Other');

-- Dumping structure for table leave_db.tbl_rank
CREATE TABLE IF NOT EXISTS `tbl_rank` (
  `rank_id` int(11) NOT NULL AUTO_INCREMENT,
  `full_name` varchar(50) DEFAULT NULL,
  `short_name` varchar(50) DEFAULT NULL,
  PRIMARY KEY (`rank_id`)
) ENGINE=InnoDB AUTO_INCREMENT=49 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Dumping data for table leave_db.tbl_rank: ~13 rows (approximately)
INSERT INTO `tbl_rank` (`rank_id`, `full_name`, `short_name`) VALUES
	(1, 'Technical General', 'T/GEN'),
	(2, 'Technical Lieutenant General', 'T/LT GEN'),
	(3, 'Technical Major General', 'T/MAJ GEN'),
	(4, 'Technical Brigadier General', 'T/BRIG GEN'),
	(5, 'Technical Colonel', 'T/COL'),
	(6, 'Technical Lieutenant Colonel', 'T/LT COL'),
	(7, 'Technical Major', 'T/MAJ'),
	(8, 'Technical Captain', 'T/CAPT'),
	(9, 'Technical Lieutenant', 'T/LT'),
	(10, 'Technical Subedar', 'T/Wo1'),
	(11, 'Technical Jamadar', 'T/Wo2'),
	(12, 'Technical Sergeant', 'T/SGT'),
	(13, 'Technical Corporal', 'T/CPL');

-- Dumping structure for table leave_db.tbl_user
CREATE TABLE IF NOT EXISTS `tbl_user` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(200) NOT NULL DEFAULT '0',
  `password` varchar(200) NOT NULL DEFAULT '',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB AUTO_INCREMENT=2 DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Dumping data for table leave_db.tbl_user: ~0 rows (approximately)
INSERT INTO `tbl_user` (`id`, `username`, `password`) VALUES
	(1, 'admin', 'admin');

/*!40103 SET TIME_ZONE=IFNULL(@OLD_TIME_ZONE, 'system') */;
/*!40101 SET SQL_MODE=IFNULL(@OLD_SQL_MODE, '') */;
/*!40014 SET FOREIGN_KEY_CHECKS=IFNULL(@OLD_FOREIGN_KEY_CHECKS, 1) */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40111 SET SQL_NOTES=IFNULL(@OLD_SQL_NOTES, 1) */;
