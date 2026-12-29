# نیل به هدف — Power BI
مدل جدید، بدون تغییر در نسخه وب یا ساختار دیتابیس وب.

## منابع
- DWH از SQL Server با همان جداول گزارش وب.
- Target.xlsx برای اهداف پایه.
- SQLite وب از مسیر `\\192.168.1.110\storage\app.sqlite` برای تخصیص فعال پرسنل، اصلاح هدف ماهانه و مسیر تصاویر.
- تصاویر پرسنل در `\\192.168.1.110\storage\staff-photos`.

## پیش‌نیاز SQLite
روی Desktop و Report Server درایور ODBC سازگار SQLite با نام پیش‌فرض `SQLite3 ODBC Driver` لازم است. پارامترهای `SQLiteDatabasePath` و `SQLiteOdbcDriver` قابل تنظیم‌اند. حساب سرویس Report Server باید دسترسی خواندن به Share داشته باشد. اتصال SQLite فقط خواندنی است.

## اتصال
در Power BI Desktop 2026 فایل PBIP را باز کنید، اعتبارنامه DWH و دسترسی Share را تنظیم کنید و Refresh بزنید. پس از اعتبارسنجی گزارش، PBIX ذخیره و روی Report Server آزمایش شود.
