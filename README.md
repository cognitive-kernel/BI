# سامانه PHP گزارش نیل به هدف
## منابع داده مطابق Power BI
- تارگت و پرسنل: فایل Excel در مسیر `\\192.168.1.76\Share\Target.xlsx`، شیت `Target` و ستون‌های Seller_ID_BK, Seller_Name, Target, Year, Month.
- فروش: SQL Server، دیتابیس DWH، جداول sale.Fact_Invoice, sale.Dim_Seller, sale.Dim_Date.
- منطق فروش: جمع Total_price به تفکیک Seller_ID و سال/ماه شمسی، حذف Invoice_Statusهای 1 و 6. تطبیق پرسنل با Seller_ID_BK و تاریخ با Gr_Date/MiladiDateKey.
- تصاویر: مسیر اشتراکی Target_pic در تنظیمات محیطی.
## نصب
PHP 8.1+، PDO_SQLITE، PDO_SQLSRV، SQLSRV و mbstring لازم است. اجرا: composer install، کپی .env.example به .env، تنظیم دسترسی Share و SQL Server، قراردادن document root روی public، سپس اجرای یک‌باره install.php برای ساخت مدیر. بعد از نصب install.php را از دسترس وب خارج کنید.
## امنیت و کارایی
SQL Server فقط خواندنی استفاده می‌شود؛ کوئری‌ها پارامتری و محدود به فروشندگان فعال‌اند. خروجی فروش با TTL قابل تنظیم cache می‌شود. حساب DWH باید مجوز SELECT محدود داشته باشد. کاربران، مجوز صفحات و override تارگت در SQLite محلی ذخیره می‌شوند. اتصال مستقیم Rahkaran برای نسخه بعد در لایه Data Provider جایگزین خواهد شد.
