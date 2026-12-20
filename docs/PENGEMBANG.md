# Panduan pengembang
## Arsitektur
Vue 3/Vite di browser -> Laravel (routes/web.php, controller) -> PostgreSQL sebagai sumber data otoritatif. Redis menyimpan sesi dan cache. Waktu internal Laravel dan PostgreSQL menggunakan UTC, API jadwal menerima ISO 8601 dengan offset, dan antarmuka menampilkan Asia/Makassar. Nginx/PHP-FPM di VPS. Semua operasi sensitif divalidasi di server; UI bukan batas keamanan.
## Struktur repo
- app/Http/Controllers/CbtController.php: autentikasi, otorisasi, master, bank, ujian, autosave, monitoring dan penilaian.
- resources/js/App.vue: tampilan tiga peran; main.css untuk layout responsif.
- config/: konfigurasi Laravel; .env.example adalah template tanpa kredensial nyata.
- database/cbt.sql: definisi tabel. deploy/nginx.conf: template konfigurasi.
- .github/workflows/ci.yml: build, lint, impor SQL, smoke test, audit.
## Kamus tabel
| Tabel | Fungsi |
| --- | --- |
| school_settings | Identitas dan kebijakan sekolah |
| departments/classes/rooms/subjects | Master akademik |
| users/students | Akun dan profil akademik |
| banks/questions | Bank soal, kunci dan bobot |
| exams/exam_students | Jadwal, sesi, peserta |
| attempts/attempt_questions | Waktu individual dan snapshot soal |
| answers | Jawaban, revisi, ragu dan penilaian manual |
| offline_submissions | Paket terlambat untuk verifikasi |
| activity_logs | Audit login, pelanggaran, aksi admin |
| proctors | Relasi pengawas/ruang/jadwal (UI belum tersedia) |
## API
Semua rute /api menggunakan cookie sesi web. Mutasi membutuhkan CSRF token. 401 = sesi tidak valid, 403 = peran ditolak, 422 = validasi, 409 = status konflik.
| Metode/rute | Fungsi dan akses |
| --- | --- |
| POST /login | Masuk, rotasi sesi; username,password,device_id |
| GET /me; POST /logout | Identitas/logout pengguna aktif |
| GET /dashboard | Agregasi peran; exam_id opsional |
| GET /master; POST /master | Baca admin/guru; tulis admin |
| POST /users; POST /numbers | Admin membuat akun/generate nomor |
| GET/POST /banks | Admin/guru; guru hanya bank sendiri |
| GET/POST /banks/{id}/questions | Admin/pemilik bank; kunci tidak dikirim ke siswa |
| GET/POST /exams | Jadwal sesuai peran; pembuatan admin |
| POST /exams/{id}/verify | Siswa, token dan kelayakan |
| POST /exams/{id}/start | Siswa, token valid, snapshot |
| GET /attempts/{id} | Siswa, attempt sendiri |
| POST /attempts/{id}/save; /submit | Payload answers berisi id,revision,doubt,answer |
| POST /attempts/{id}/event | Siswa; event tab_hidden/fullscreen_exit |
| POST /attempts/{id}/control | Admin; action,reason |
| GET /monitor; /logs | Admin/guru; paginasi |
| GET /results | Sesuai peran dan publikasi |
| POST /attempts/{id}/grade; /publish | Admin/guru pemilik bank |
## Perawatan
Jangan commit .env, log sensitif, vendor, node_modules, backup atau data murid. Gunakan branch pengembangan, review perubahan SQL, uji integritas dan rollback. Jangan menonaktifkan audit untuk meloloskan CI.
