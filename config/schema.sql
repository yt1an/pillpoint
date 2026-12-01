-- AI-Powered Pharmacy Batch Management and Expiration Risk Analysis System
-- Minimal Database Schema & Seed Data

CREATE DATABASE IF NOT EXISTS pillpoint_management CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE pillpoint_management;

-- 1. Users Table
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    full_name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NULL DEFAULT NULL,
    profile_picture VARCHAR(255) NULL DEFAULT NULL,
    role ENUM('owner', 'admin', 'pharmacist', 'cashier') NOT NULL DEFAULT 'pharmacist',
    receive_expiry_alerts TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 2. Products Table
CREATE TABLE IF NOT EXISTS products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sku VARCHAR(50) NOT NULL UNIQUE,
    name VARCHAR(150) NOT NULL,
    generic_name VARCHAR(150) NULL,
    category VARCHAR(80) NOT NULL,
    dosage_form VARCHAR(50) NOT NULL DEFAULT 'Tablet',
    unit_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    reorder_level INT NOT NULL DEFAULT 15,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- 3. Batches Table
CREATE TABLE IF NOT EXISTS batches (
    id INT AUTO_INCREMENT PRIMARY KEY,
    product_id INT NOT NULL,
    batch_number VARCHAR(80) NOT NULL,
    quantity INT NOT NULL DEFAULT 0,
    initial_quantity INT NOT NULL DEFAULT 0,
    cost_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    selling_price DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    manufacture_date DATE NOT NULL,
    expiry_date DATE NOT NULL,
    status ENUM('active', 'expired', 'depleted') NOT NULL DEFAULT 'active',
    last_notified_at DATETIME NULL DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    INDEX idx_batch_expiry (expiry_date),
    INDEX idx_batch_status (status)
) ENGINE=InnoDB;

-- 4. Sales Table
CREATE TABLE IF NOT EXISTS sales (
    id INT AUTO_INCREMENT PRIMARY KEY,
    invoice_number VARCHAR(50) NOT NULL UNIQUE,
    user_id INT NULL,
    subtotal DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    discount_type ENUM('none', 'senior_pwd') NOT NULL DEFAULT 'none',
    id_number VARCHAR(80) NULL DEFAULT NULL,
    vat_exempt_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    total_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    amount_paid DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    change_due DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    payment_method ENUM('cash', 'card', 'qr') NOT NULL DEFAULT 'cash',
    customer_name VARCHAR(100) NOT NULL DEFAULT 'Walk-in Customer',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_sale_created (created_at)
) ENGINE=InnoDB;

-- 5. Sale Items Table
CREATE TABLE IF NOT EXISTS sale_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sale_id INT NOT NULL,
    batch_id INT NOT NULL,
    product_id INT NOT NULL,
    quantity INT NOT NULL,
    unit_price DECIMAL(10,2) NOT NULL,
    subtotal DECIMAL(10,2) NOT NULL,
    FOREIGN KEY (sale_id) REFERENCES sales(id) ON DELETE CASCADE,
    FOREIGN KEY (batch_id) REFERENCES batches(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 6. Audit Logs Table
CREATE TABLE IF NOT EXISTS audit_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    action VARCHAR(80) NOT NULL,
    entity VARCHAR(50) NOT NULL,
    entity_id INT NULL,
    details TEXT NULL,
    ip_address VARCHAR(45) NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_audit_created (created_at)
) ENGINE=InnoDB;

-- 7. Sale Exchanges Table
CREATE TABLE IF NOT EXISTS sale_exchanges (
    id INT AUTO_INCREMENT PRIMARY KEY,
    original_sale_id INT NOT NULL,
    user_id INT NULL,
    returned_total DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    replacement_total DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    net_difference DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    amount_paid DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    change_due DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    payment_method ENUM('cash', 'card', 'qr') NOT NULL DEFAULT 'cash',
    notes VARCHAR(255) NULL DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (original_sale_id) REFERENCES sales(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    INDEX idx_exchange_created (created_at)
) ENGINE=InnoDB;

-- 8. Sale Exchange Items Table
CREATE TABLE IF NOT EXISTS sale_exchange_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    exchange_id INT NOT NULL,
    direction ENUM('returned', 'replacement') NOT NULL,
    batch_id INT NOT NULL,
    product_id INT NOT NULL,
    quantity INT NOT NULL,
    unit_price DECIMAL(10,2) NOT NULL,
    subtotal DECIMAL(10,2) NOT NULL,
    item_condition ENUM('restockable', 'damaged', 'new') NOT NULL DEFAULT 'new',
    FOREIGN KEY (exchange_id) REFERENCES sale_exchanges(id) ON DELETE CASCADE,
    FOREIGN KEY (batch_id) REFERENCES batches(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 9. Daily AI Sales Report Cache Table
CREATE TABLE IF NOT EXISTS ai_report_cache (
    id INT AUTO_INCREMENT PRIMARY KEY,
    report_date DATE NOT NULL UNIQUE,
    source VARCHAR(50) NOT NULL DEFAULT 'Standard Summary',
    bullets_json TEXT NOT NULL,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- -------------------------------------------------------------
-- SEED DATA
-- -------------------------------------------------------------

-- Clear previous test data if existing
SET FOREIGN_KEY_CHECKS = 0;
TRUNCATE TABLE sale_items;
TRUNCATE TABLE sales;
TRUNCATE TABLE batches;
TRUNCATE TABLE products;
TRUNCATE TABLE users;
TRUNCATE TABLE audit_logs;
SET FOREIGN_KEY_CHECKS = 1;

-- Users (passwords are 'admin123', 'pharm123', 'cash123')
INSERT INTO users (username, password_hash, full_name, email, role, receive_expiry_alerts) VALUES
('admin', '$2y$10$./S0rkpGnC5dBJKUcuz1.emSvOX3jP0de5G07JBpcgEi15LWt6tXy', 'Chief Pharmacist Admin', NULL, 'admin', 1),
('pharmacist', '$2y$10$CgavCyR1w1hVcHh0bEKeo.MNc/EwzmF6Nfb0bcf/7BOMVyD82YLrq', 'Sarah Jenkins, RPh', NULL, 'pharmacist', 0),
('cashier', '$2y$10$Swn7LNnn93qaQkLX3vXYS.0CPsUo5llf7vv4DSe2h5z3ws62ShEu6', 'John Doe', NULL, 'cashier', 0);

-- Products
INSERT INTO products (sku, name, generic_name, category, dosage_form, unit_price, reorder_level) VALUES
('SKU-AMX500', 'Amoxicillin 500mg', 'Amoxicillin Trihydrate', 'Antibiotics', 'Capsule', 12.50, 50),
('SKU-PCM500', 'Biogesic Paracetamol 500mg', 'Paracetamol', 'Analgesics', 'Tablet', 7.00, 100),
('SKU-CTZ010', 'Cetirizine 10mg', 'Cetirizine Dihydrochloride', 'Antihistamines', 'Tablet', 15.00, 40),
('SKU-MTF500', 'Metformin 500mg', 'Metformin Hydrochloride', 'Antidiabetic', 'Tablet', 8.50, 60),
('SKU-OMP020', 'Omeprazole 20mg', 'Omeprazole', 'Gastrointestinal', 'Capsule', 22.00, 30),
('SKU-AZM250', 'Azithromycin 250mg', 'Azithromycin Dihydrate', 'Antibiotics', 'Tablet', 45.00, 20),
('SKU-LOS050', 'Losartan Potassium 50mg', 'Losartan Potassium', 'Cardiovascular', 'Tablet', 14.00, 50),
('SKU-IBU400', 'Ibuprofen 400mg', 'Ibuprofen', 'NSAID', 'Tablet', 9.50, 40);

-- Batches with varying expiration horizons relative to CURRENT_DATE:
-- Batch 1: High Risk (Expires in 25 days, high quantity 180, low velocity)
-- Batch 2: Moderate Risk (Expires in 55 days, quantity 120)
-- Batch 3: Healthy (Expires in 280 days, fast mover)
-- Batch 4: Healthy (Expires in 400 days)
-- Batch 5: Already Expired (Expired 5 days ago)
-- Batch 6-10: Assorted active stock
INSERT INTO batches (product_id, batch_number, quantity, initial_quantity, cost_price, selling_price, manufacture_date, expiry_date, status) VALUES
(6, 'AZM-2026-X1', 140, 150, 30.00, 45.00, DATE_SUB(CURRENT_DATE, INTERVAL 300 DAY), DATE_ADD(CURRENT_DATE, INTERVAL 22 DAY), 'active'),
(1, 'AMX-2026-B4', 190, 200, 8.00, 12.50, DATE_SUB(CURRENT_DATE, INTERVAL 280 DAY), DATE_ADD(CURRENT_DATE, INTERVAL 45 DAY), 'active'),
(2, 'PCM-2026-A1', 450, 600, 4.00, 7.00, DATE_SUB(CURRENT_DATE, INTERVAL 120 DAY), DATE_ADD(CURRENT_DATE, INTERVAL 240 DAY), 'active'),
(3, 'CTZ-2026-C2', 85, 100, 9.00, 15.00, DATE_SUB(CURRENT_DATE, INTERVAL 180 DAY), DATE_ADD(CURRENT_DATE, INTERVAL 90 DAY), 'active'),
(4, 'MTF-2026-D5', 210, 300, 5.00, 8.50, DATE_SUB(CURRENT_DATE, INTERVAL 150 DAY), DATE_ADD(CURRENT_DATE, INTERVAL 180 DAY), 'active'),
(5, 'OMP-2025-Z9', 18, 100, 14.00, 22.00, DATE_SUB(CURRENT_DATE, INTERVAL 370 DAY), DATE_SUB(CURRENT_DATE, INTERVAL 5 DAY), 'expired'),
(7, 'LOS-2026-E3', 320, 400, 8.50, 14.00, DATE_SUB(CURRENT_DATE, INTERVAL 90 DAY), DATE_ADD(CURRENT_DATE, INTERVAL 330 DAY), 'active'),
(8, 'IBU-2026-F1', 130, 150, 6.00, 9.50, DATE_SUB(CURRENT_DATE, INTERVAL 100 DAY), DATE_ADD(CURRENT_DATE, INTERVAL 65 DAY), 'active');

-- Seed Sales History over past 30 days to generate historical sales velocity
INSERT INTO sales (invoice_number, user_id, subtotal, total_amount, amount_paid, change_due, payment_method, customer_name, created_at) VALUES
('INV-2026-0001', 3, 140.00, 140.00, 150.00, 10.00, 'cash', 'Maria Santos', DATE_SUB(CURRENT_DATE, INTERVAL 25 DAY)),
('INV-2026-0002', 2, 210.00, 210.00, 210.00, 0.00, 'card', 'Carlos Mendoza', DATE_SUB(CURRENT_DATE, INTERVAL 20 DAY)),
('INV-2026-0003', 3, 70.00, 70.00, 100.00, 30.00, 'cash', 'Elena Cruz', DATE_SUB(CURRENT_DATE, INTERVAL 15 DAY)),
('INV-2026-0004', 3, 350.00, 350.00, 350.00, 0.00, 'qr', 'Roberto Gomez', DATE_SUB(CURRENT_DATE, INTERVAL 10 DAY)),
('INV-2026-0005', 2, 85.00, 85.00, 100.00, 15.00, 'cash', 'Anita Flores', DATE_SUB(CURRENT_DATE, INTERVAL 5 DAY)),
('INV-2026-0006', 3, 175.00, 175.00, 200.00, 25.00, 'cash', 'David Kim', DATE_SUB(CURRENT_DATE, INTERVAL 2 DAY)),
('INV-2026-0007', 3, 90.00, 90.00, 100.00, 10.00, 'cash', 'Patricia Reyes', CURRENT_DATE);

-- Sale items linked to batches
INSERT INTO sale_items (sale_id, batch_id, product_id, quantity, unit_price, subtotal) VALUES
(1, 3, 2, 20, 7.00, 140.00),
(2, 2, 1, 10, 12.50, 125.00),
(2, 4, 4, 10, 8.50, 85.00),
(3, 3, 2, 10, 7.00, 70.00),
(4, 3, 2, 50, 7.00, 350.00),
(5, 4, 4, 10, 8.50, 85.00),
(6, 3, 2, 25, 7.00, 175.00),
(7, 1, 6, 2, 45.00, 90.00);

-- Initial Audit Logs
INSERT INTO audit_logs (user_id, action, entity, entity_id, details) VALUES
(1, 'SYSTEM_INIT', 'system', 1, 'Database schema initialized with standard inventory and seed batches.'),
(1, 'BATCH_CREATED', 'batches', 1, 'Created batch AZM-2026-X1 for Azithromycin 250mg.'),
(3, 'SALE_COMPLETED', 'sales', 7, 'Completed checkout for invoice INV-2026-0007 total 90.00.');
