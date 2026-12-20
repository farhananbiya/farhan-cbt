# CBT Sekolah — 0.1.0-alpha
**Status:** build pengembangan; belum layak ujian nyata. Tidak ada data siswa asli atau password bawaan.
## Stack
PHP 8.3+, Laravel 12, Vue 3, PostgreSQL 16+, Redis, Nginx/PHP-FPM. PostgreSQL SQL bukan MySQL.
## Uji lokal (Laragon)
1. Pasang PHP 8.3+, Composer, Node 22, PostgreSQL, Redis. Aktifkan pdo_pgsql, mbstring, openssl, xml, curl, zip. Laragon bukan pengganti PostgreSQL; jalankan keduanya secara lokal.
2. Buat database kosong dan akun non-superuser PostgreSQL bernama cbt (sesuaikan kredensial).
3. Import: `psql -h 127.0.0.1 -U cbt -d cbt -v ON_ERROR_STOP=1 -f database/cbt.sql`.
4. Salin .env.example ke .env; isi DB_PASSWORD. Untuk HTTP lokal saja set APP_URL=http://127.0.0.1:8000 serta SESSION_SECURE_COOKIE=false. Redis harus aktif; alternatif lokal sementara SESSION_DRIVER=file dan CACHE_STORE=file.
5. `composer install`, `php artisan key:generate`, `npm ci`, `npm run build`.
6. `php artisan cbt:admin admin` lalu isi password kuat secara interaktif.
7. `php artisan serve --host=127.0.0.1 --port=8000`; buka localhost:8000. Atau arahkan document root Laragon ke folder public.
8. Isi master data, buat akun guru dan siswa, bank soal, soal, dan jadwal. Waktu ditampilkan WITA.
## VPS (belum tervalidasi)
Ubuntu LTS, PHP-FPM 8.3, Nginx, PostgreSQL, Redis pada jaringan privat. Unggah kode ke /var/www/cbt; document root public. Jangan publikasikan .env, storage, atau database. Jalankan dependensi, impor SQL, generate APP_KEY, buat admin. Gunakan HTTPS dan SESSION_SECURE_COOKIE=true; firewall port 5432/6379, backup terenkripsi, akun PostgreSQL non-superuser. Salin template deploy/nginx.conf lalu konfigurasi sertifikat TLS, uji nginx -t. Lakukan audit, uji rollback/backup, serta load test sebelum produksi. Jangan mengasumsikan 2.000 pengguna dapat dilayani tanpa pengujian.
## Implementasi awal
Login satu sesi aktif, RBAC tiga peran, master data, nomor peserta global, CRUD dasar bank soal, token huruf kapital, sesi tetap, snapshot soal, countdown individual, autosave lokal/server, log, pemantauan, kontrol admin, publikasi hasil, penjadwalan ulang dengan eligibility dasar.
## Batasan / pekerjaan yang belum selesai
- CI Laravel dan PostgreSQL nyata serta API lima siswa sudah lulus; PHP-FPM/Nginx VPS dan uji browser masih belum tervalidasi.
- Mode offline setelah deadline masuk pending_review agar data client yang tidak tepercaya tidak langsung menggantikan jawaban server. Ini penyimpangan keamanan dari otomatisasi yang diminta; perlu keputusan dan uji.
- Belum implementasi Android native/SEB verification, impor Office format bebas (template XLSX/DOCX sudah lulus), PDF A4, analisis kemiripan/butir soal, dashboard grafik lengkap, log ekspor, backup UI, penjadwalan pengawas, notifikasi suara, skor remedial agregat, penilaian manual lengkap pada UI, simulasi fleksibel dan pengarsipan penuh. Fitur frontend/backend yang ada masih tahap alpha.
- Ambang lockout belum ditentukan oleh riwayat yang bisa diakses, default NULL; jangan gunakan pada ujian nyata.
- Web biasa tidak menjamin blokir aplikasi lain, tidak menangkap OS secara sempurna.
- Wajib uji autentikasi, CSRF, race condition, autosave, deadline, akses lintas peran, data bocor, pemulihan, dan 2.000 siswa pada VPS target.
## Pengujian lokal yang telah berhasil
- Vite build frontend berhasil.
- Engine PostgreSQL WASM (PGlite) berhasil mengimpor skema dan menjalankan pengujian constraint. Lihat tests/schema-result.txt.
## CI
.github/workflows/ci.yml memuat PostgreSQL dan Redis service, build, PHP lint, impor SQL, smoke check HTTP, dan dependency audit. Gunakan repositori privat; jangan unggah .env atau data sekolah. CI API end-to-end lima siswa lulus; cakupan browser dan fitur lanjutan tetap harus diuji dan tidak membuktikan keamanan absolut.

## Dokumentasi
- [Panduan pengguna](docs/PENGGUNA.md)
- [Panduan pengembang dan API](docs/PENGEMBANG.md)
- [Dokumentasi hasil dan rencana pengujian](docs/PENGUJIAN.md)
- [Catatan versi](docs/CHANGELOG.md)
- [Panduan instalasi internal alpha](docs/INSTALASI.md)

## Paket internal testing
Setelah tahapan CI lulus, artifact privat Farhan-CBT-internal-alpha berisi ZIP kode/build, SQL terpisah dan checksum. Ini bukan release produksi. Jangan pasang pada ujian resmi sebelum semua fitur dan uji beban tervalidasi.
