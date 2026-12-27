PRAGMA foreign_keys = ON;
CREATE TABLE IF NOT EXISTS users (
 id INTEGER PRIMARY KEY AUTOINCREMENT,
 username TEXT NOT NULL UNIQUE,
 password_hash TEXT NOT NULL,
 full_name TEXT NOT NULL,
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
 can_view INTEGER NOT NULL DEFAULT 0,
 can_manage INTEGER NOT NULL DEFAULT 0,
 PRIMARY KEY(user_id,page_key)
);
CREATE TABLE IF NOT EXISTS report_staff (
 report_key TEXT NOT NULL,
 seller_id INTEGER NOT NULL,
 seller_name TEXT NOT NULL,
 sort_order INTEGER NOT NULL DEFAULT 0,
 active INTEGER NOT NULL DEFAULT 1,
 PRIMARY KEY(report_key,seller_id)
);
CREATE TABLE IF NOT EXISTS report_targets (
 report_key TEXT NOT NULL,
 seller_id INTEGER NOT NULL,
 year INTEGER NOT NULL,
 month TEXT NOT NULL,
 target_amount REAL NOT NULL DEFAULT 0,
 PRIMARY KEY(report_key,seller_id,year,month)
);
INSERT OR IGNORE INTO pages(page_key,title) VALUES
 ('store_report','گزارش فروش فروشگاهی'),
 ('project_report','گزارش فروش پروژه‌ای'),
 ('store_settings','تنظیمات فروشگاهی'),
 ('project_settings','تنظیمات پروژه‌ای'),
 ('users','مدیریت کاربران');
