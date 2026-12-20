# Instalasi lokal dan VPS (internal alpha)
Paket adalah untuk internal testing, bukan ujian resmi. Unduh artifact dari run GitHub Actions yang hijau. Ekstrak ZIP luar GitHub, lalu Farhan-CBT-0.1.0-alpha-internal.zip. Verifikasi checksum SHA256SUMS.txt. File CBT_PostgreSQL.sql identik dengan database/cbt.sql. Jangan mengimpor fixture CI ke database sekolah.

## Laragon / Windows
1. Gunakan PHP 8.3+ dengan pdo_pgsql, openssl, mbstring, xml, zip, curl; Composer dan Node 22. Pasang PostgreSQL 16+ dan Redis terpisah. Pastikan layanan berjalan.
2. Buat database kosong cbt dan user non-superuser cbt dengan password kuat. Impor database/cbt.sql menggunakan psql atau pgAdmin. SQL PostgreSQL tidak bisa diimpor MySQL.
3. Salin .env.example menjadi .env. Isi DB_PASSWORD, DB_HOST, DB_DATABASE dan DB_USERNAME. Untuk HTTP lokal saja: APP_URL=http://127.0.0.1:8000 dan SESSION_SECURE_COOKIE=false; APP_TIMEZONE=UTC (tampilan WITA).
4. Jalankan composer install --no-interaction --prefer-dist, php artisan key:generate, npm ci && npm run build bila perlu rebuild asset.
5. Jalankan php artisan cbt:admin admin, ikuti prompt password. Jangan gunakan kredensial fixture CI.
6. Jalankan php artisan serve --host=127.0.0.1 --port=8000. Buka URL tersebut. Buat data fiktif dulu, uji ketiga peran dan seluruh fungsi yang tersedia.
7. Jika memakai virtual host Laragon, arahkan document root ke public/ dan pastikan routing Laravel berfungsi.
## VPS
Gunakan HTTPS, APP_DEBUG=false, SESSION_SECURE_COOKIE=true, Nginx/PHP-FPM; root web ke public/. Batasi akses PostgreSQL/Redis pada jaringan privat. Siapkan backup dan restore, monitoring, log rotation, uji beban, serta rollback. Jangan menggunakan data asli sampai semua pengujian, persyaratan fitur dan keamanan diterima.
## Troubleshooting
- Error koneksi database: cek layanan, kredensial, pdo_pgsql, port 5432.
- Error sesi/login: cek APP_KEY, Redis port, URL dan cookie secure lokal.
- Build gagal: cek Node, npm ci, versi PHP, composer audit. Jangan bypass advisori.
- Uji simulasi CI memakai fixture fiktif. Cek Actions untuk catatan PASS/FAIL.
