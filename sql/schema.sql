CREATE DATABASE IF NOT EXISTS rab_management CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE rab_management;
CREATE TABLE IF NOT EXISTS users (
 id VARCHAR(80) PRIMARY KEY,
 username VARCHAR(80) NOT NULL UNIQUE,
 name VARCHAR(160) NOT NULL,
 role ENUM('administrator','user') NOT NULL DEFAULT 'user',
 password_hash VARCHAR(255) NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS app_state (
 id TINYINT PRIMARY KEY,
 revision BIGINT UNSIGNED NOT NULL DEFAULT 0,
 updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;
INSERT INTO app_state(id,revision) VALUES(1,0) ON DUPLICATE KEY UPDATE id=id;
CREATE TABLE IF NOT EXISTS rab (
 id VARCHAR(100) PRIMARY KEY,
 no VARCHAR(160) NOT NULL,
 hal TEXT NOT NULL,
 tanggal DATE NOT NULL,
 total DECIMAL(18,2) NOT NULL DEFAULT 0,
 ppn DECIMAL(18,2) NOT NULL DEFAULT 0,
 grand_total DECIMAL(18,2) NOT NULL DEFAULT 0,
 status VARCHAR(30) NOT NULL DEFAULT 'done',
 created_by VARCHAR(160) NOT NULL DEFAULT '',
 created_at DATETIME NOT NULL,
 updated_at DATETIME NOT NULL,
 INDEX idx_rab_tanggal(tanggal), INDEX idx_rab_no(no)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS rab_items (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 rab_id VARCHAR(100) NOT NULL,
 detail TEXT NOT NULL,
 qty DECIMAL(18,3) NOT NULL DEFAULT 0,
 uom VARCHAR(40) NOT NULL DEFAULT 'unit',
 price DECIMAL(18,2) NOT NULL DEFAULT 0,
 subtotal DECIMAL(18,2) NOT NULL DEFAULT 0,
 sort_order INT NOT NULL DEFAULT 0,
 CONSTRAINT fk_items_rab FOREIGN KEY(rab_id) REFERENCES rab(id) ON DELETE CASCADE,
 INDEX idx_items_rab(rab_id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS rab_approvals (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 rab_id VARCHAR(100) NOT NULL,
 position_name VARCHAR(255) NOT NULL DEFAULT '',
 person_name VARCHAR(255) NOT NULL DEFAULT '',
 approval_type VARCHAR(20) NOT NULL DEFAULT 'auto',
 sort_order INT NOT NULL DEFAULT 0,
 CONSTRAINT fk_approvals_rab FOREIGN KEY(rab_id) REFERENCES rab(id) ON DELETE CASCADE,
 INDEX idx_approvals_rab(rab_id)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS positions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 position_name VARCHAR(255) NOT NULL,
 person_name VARCHAR(255) NOT NULL DEFAULT '',
 sort_order INT NOT NULL DEFAULT 0
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS login_logs (
 id VARCHAR(100) PRIMARY KEY,
 username VARCHAR(80) NOT NULL,
 name VARCHAR(160) NOT NULL,
 role VARCHAR(30) NOT NULL,
 login_at DATETIME NOT NULL,
 INDEX idx_login_at(login_at)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS audit_logs (
 id VARCHAR(100) PRIMARY KEY,
 user_id VARCHAR(80) NOT NULL DEFAULT '',
 username VARCHAR(80) NOT NULL,
 name VARCHAR(160) NOT NULL,
 role VARCHAR(30) NOT NULL,
 action VARCHAR(80) NOT NULL,
 description TEXT NOT NULL,
 entity_type VARCHAR(60) NOT NULL DEFAULT '',
 entity_id VARCHAR(120) NOT NULL DEFAULT '',
 ip_address VARCHAR(45) NOT NULL DEFAULT '',
 user_agent VARCHAR(500) NOT NULL DEFAULT '',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 INDEX idx_audit_created(created_at),
 INDEX idx_audit_user(user_id),
 INDEX idx_audit_action(action)
) ENGINE=InnoDB;
INSERT INTO positions(position_name,person_name,sort_order)
SELECT 'IT Asst. Manager','Juni Hartono',0 WHERE NOT EXISTS (SELECT 1 FROM positions);
INSERT INTO positions(position_name,person_name,sort_order)
SELECT 'YES Manager Pusat','Steven Ongkowidjojo',1 WHERE (SELECT COUNT(*) FROM positions)=1;
INSERT INTO positions(position_name,person_name,sort_order)
SELECT 'HCCA Jakarta Manager','Juanda Hadinata',2 WHERE (SELECT COUNT(*) FROM positions)=2;
INSERT INTO positions(position_name,person_name,sort_order)
SELECT 'Ka. Cab Jakarta','Markus Marsidi',3 WHERE (SELECT COUNT(*) FROM positions)=3;
INSERT INTO positions(position_name,person_name,sort_order)
SELECT 'PBM Manager','Deddy Prayudha',4 WHERE (SELECT COUNT(*) FROM positions)=4;
INSERT INTO positions(position_name,person_name,sort_order)
SELECT 'Deputy General Manager Corporate Affairs','Yessy Agustine Tanu M',5 WHERE (SELECT COUNT(*) FROM positions)=5;
INSERT INTO positions(position_name,person_name,sort_order)
SELECT 'Director of Human Capital & Corporate Affair','Ang Harry Tjahjono',6 WHERE (SELECT COUNT(*) FROM positions)=6;
