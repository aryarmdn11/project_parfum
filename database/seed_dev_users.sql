
-- ==========================================
-- ATEA PARFUMS - DEVELOPMENT USERS
-- ==========================================

USE atea_parfums;

-- GANTI HASH DI BAWAH DENGAN HASIL
-- password_hash() DARI PHP.

START TRANSACTION;

-- 1. AKUN ADMIN
INSERT INTO `user`
    (nama, email, password, role)
VALUES
    (
        'Admin Developer',
        'admin.dev@atea.test',
        '$2y$12$JZ385g5TtQb3936ktbKDzuEdABygu0Ybe2PZql9Uu4bqQwU3sMJdm',
        'admin'
    )
ON DUPLICATE KEY UPDATE
    nama = VALUES(nama),
    password = VALUES(password),
    role = 'admin';

-- 2. AKUN CUSTOMER
INSERT INTO `user`
    (nama, email, password, role)
VALUES
    (
        'Customer Developer',
        'customer.dev@atea.test',
        '$2y$12$EqLm8Kp/hsl5KTvP4ayB5uOEVkDVqRuV9VLMlFPAJJfGHfFTdZGPy',
        'customer'
    )
ON DUPLICATE KEY UPDATE
    nama = VALUES(nama),
    password = VALUES(password),
    role = 'customer';

COMMIT;