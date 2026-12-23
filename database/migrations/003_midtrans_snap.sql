-- Jalankan satu kali setelah backup database atea_parfums.
-- Penambahan metadata Midtrans tanpa menghapus kolom pembayaran lama.
ALTER TABLE `payments`
  ADD COLUMN `midtrans_order_id` varchar(50) DEFAULT NULL AFTER `nomor_referensi`,
  ADD COLUMN `snap_token` varchar(255) DEFAULT NULL AFTER `midtrans_order_id`,
  ADD COLUMN `snap_redirect_url` varchar(500) DEFAULT NULL AFTER `snap_token`,
  ADD COLUMN `midtrans_transaction_id` varchar(100) DEFAULT NULL AFTER `snap_redirect_url`,
  ADD COLUMN `midtrans_transaction_status` varchar(30) DEFAULT NULL AFTER `midtrans_transaction_id`,
  ADD COLUMN `midtrans_payment_type` varchar(50) DEFAULT NULL AFTER `midtrans_transaction_status`,
  ADD COLUMN `midtrans_fraud_status` varchar(30) DEFAULT NULL AFTER `midtrans_payment_type`,
  ADD COLUMN `needs_manual_refund` tinyint(1) NOT NULL DEFAULT 0 AFTER `midtrans_fraud_status`,
  ADD UNIQUE KEY `uq_pay_midtrans_order` (`midtrans_order_id`);
