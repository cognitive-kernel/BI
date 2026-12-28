PRAGMA foreign_keys = ON;
CREATE TABLE IF NOT EXISTS users (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 username TEXT NOT NULL UNIQUE,
 password_hash TEXT NOT NULL,
 full_name TEXT NOT NULL,
 is_admin INTEGER NOT NULL DEFAULT 0,
 is_active INTEGER NOT NULL DEFAULT 1,
 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS pages (
 page_key TEXT PRIMARY KEY,
 title TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS user_page_permissions (
 user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
 page_key TEXT NOT NULL REFERENCES pages(page_key) ON DELETE CASCADE,
 can_view INTEGER NOT NULL DEFAULT 0 CHECK(can_view IN (0,1)),
 can_manage INTEGER NOT NULL DEFAULT 0 CHECK(can_manage IN (0,1)),
 PRIMARY KEY(user_id,page_key)
);
CREATE TABLE IF NOT EXISTS report_config (
 report_key TEXT PRIMARY KEY CHECK(report_key IN ('store','project')),
 defaults_seeded INTEGER NOT NULL DEFAULT 0 CHECK(defaults_seeded IN (0,1))
);
CREATE TABLE IF NOT EXISTS report_staff (
 report_key TEXT NOT NULL CHECK(report_key IN ('store','project')),
 seller_id INTEGER NOT NULL,
 seller_name TEXT NOT NULL,
 sort_order INTEGER NOT NULL DEFAULT 0,
 active INTEGER NOT NULL DEFAULT 1 CHECK(active IN (0,1)),
 PRIMARY KEY(report_key,seller_id)
);
CREATE TABLE IF NOT EXISTS report_targets (
 report_key TEXT NOT NULL CHECK(report_key IN ('store','project')),
 seller_id INTEGER NOT NULL,
 year INTEGER NOT NULL,
 month TEXT NOT NULL CHECK(length(month)=2 AND month BETWEEN '01' AND '12'),
 target_amount REAL NOT NULL DEFAULT 0 CHECK(target_amount>=0),
 updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(report_key,seller_id,year,month)
);
CREATE TABLE IF NOT EXISTS staff_photos (
 seller_id INTEGER PRIMARY KEY,
 photo_path TEXT NOT NULL,
 updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_report_staff_active ON report_staff(report_key,active,sort_order);
CREATE INDEX IF NOT EXISTS idx_report_targets_period ON report_targets(report_key,year,month);
INSERT OR IGNORE INTO pages(page_key,title) VALUES
 ('store_report','گزارش فروش فروشگاهی'),
 ('project_report','گزارش فروش پروژه‌ای'),
 ('store_settings','تنظیمات فروشگاهی'),
 ('project_settings','تنظیمات پروژه‌ای'),
 ('users','مدیریت کاربران'),
 ('diagnostics','بررسی اتصال و منابع داده');
