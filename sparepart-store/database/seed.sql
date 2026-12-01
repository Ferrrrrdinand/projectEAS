-- ============================================================================
-- Sparepart Store Management System — Initial Seed Data
-- Tahap 2: Data Awal Kategori, Brand, dan Pengaturan Sistem
-- ============================================================================

SET NAMES utf8mb4;

-- ----------------------------------------------------------------------------
-- 1. Kategori Sparepart Komputer (Sesuai Spesifikasi Sistem)
-- ----------------------------------------------------------------------------
INSERT IGNORE INTO `categories` (`name`, `slug`, `description`, `is_active`) VALUES
('Processor', 'processor', 'CPU / Prosesor desktop dan server', 1),
('Motherboard', 'motherboard', 'Mainboard Intel dan AMD', 1),
('RAM', 'ram', 'Memori DDR3, DDR4, DDR5 untuk PC dan Laptop', 1),
('SSD', 'ssd', 'Solid State Drive SATA dan NVMe M.2', 1),
('HDD', 'hdd', 'Hard Disk Drive internal dan eksternal', 1),
('VGA', 'vga', 'Kartu grafis / GPU NVIDIA dan AMD', 1),
('Power Supply', 'power-supply', 'PSU modular, semi-modular, dan non-modular', 1),
('Casing', 'casing', 'Casing PC ATX, mATX, dan ITX', 1),
('Cooling System', 'cooling-system', 'Air cooler, liquid cooler, thermal paste, dan fan casing', 1),
('Monitor', 'monitor', 'Monitor LED, IPS, VA, dan Gaming', 1),
('Keyboard', 'keyboard', 'Keyboard mekanikal, membran, dan wireless', 1),
('Mouse', 'mouse', 'Mouse gaming, office, dan wireless', 1),
('Kabel dan Aksesori', 'kabel-dan-aksesori', 'Kabel SATA, HDMI, DisplayPort, konverter, dan aksesori lainnya', 1);

-- ----------------------------------------------------------------------------
-- 2. Brand / Merek Umum Sparepart Komputer
-- ----------------------------------------------------------------------------
INSERT IGNORE INTO `brands` (`name`, `slug`, `description`, `is_active`) VALUES
('Intel', 'intel', 'Prosesor dan komponen Intel', 1),
('AMD', 'amd', 'Prosesor Ryzen dan GPU Radeon', 1),
('ASUS', 'asus', 'Motherboard, VGA, Monitor, dan periferal ASUS', 1),
('MSI', 'msi', 'Motherboard, VGA, Monitor, dan PSU MSI', 1),
('Gigabyte', 'gigabyte', 'Motherboard, VGA, PSU, dan SSD Gigabyte', 1),
('ASRock', 'asrock', 'Motherboard dan VGA ASRock', 1),
('Corsair', 'corsair', 'RAM, PSU, Casing, dan Cooling Corsair', 1),
('Kingston', 'kingston', 'RAM dan SSD Kingston', 1),
('Samsung', 'samsung', 'SSD NVMe/SATA dan Monitor Samsung', 1),
('Western Digital', 'western-digital', 'HDD dan SSD WD', 1),
('Seagate', 'seagate', 'HDD Seagate Barracuda & IronWolf', 1),
('NVIDIA', 'nvidia', 'GPU GeForce NVIDIA', 1),
('Cooler Master', 'cooler-master', 'Casing, PSU, dan Cooling System', 1),
('DeepCool', 'deepcool', 'Cooling System, Casing, dan PSU', 1),
('Logitech', 'logitech', 'Keyboard, Mouse, dan aksesori Logitech', 1),
('Generic / OEM', 'generic-oem', 'Kabel, konverter, dan aksesori umum', 1);

-- ----------------------------------------------------------------------------
-- 3. Pengaturan Dasar Sistem (settings)
-- ----------------------------------------------------------------------------
INSERT IGNORE INTO `settings` (`setting_key`, `setting_value`, `setting_group`) VALUES
('store_name', 'Sparepart Computer Store', 'store'),
('store_address', 'Belum diatur', 'store'),
('store_phone', '-', 'store'),
('currency', 'IDR', 'general'),
('currency_symbol', 'Rp', 'general'),
('timezone', 'Asia/Jakarta', 'general'),
('tax_enabled', '0', 'tax'),
('tax_rate', '11', 'tax'),
('invoice_prefix', 'INV', 'pos'),
('purchase_prefix', 'PO', 'pos'),
('return_prefix', 'RET', 'pos'),
('opname_prefix', 'OPN', 'pos'),
('expense_prefix', 'EXP', 'pos'),
('receipt_footer', 'Terima kasih telah berbelanja! Garansi sesuai ketentuan nota.', 'pos'),
('telegram_bot_username', '', 'telegram'),
('telegram_low_stock_alert', '1', 'telegram');
