# Dokumentasi pengujian — Farhan CBT 0.1.0-alpha
Status: pengembangan, belum siap produksi.

## Bukti hasil awal
- Build Vue/Vite lokal: lulus.
- PGlite: impor PostgreSQL dan 9 pemeriksaan constraint lulus (lihat tests/schema-result.txt).
- GitHub Actions run 50635332377: PostgreSQL dan Redis siap, PHP 8.3 dan Node 22 tersedia; Composer gagal memasang predis/predis ^2.3 karena PKSA-b567-hr8h-6y87. Tahapan HTTP dan audit tidak berjalan. Perbaikan: pindah ke ^3.8.2 tanpa menonaktifkan kebijakan advisory; tes ulang berhasil.
- Hasil dapat dibuka di https://github.com/farhananbiya/farhan-cbt/actions/runs/50635332377.

- Run 50635723696: sukses; Predis 3.8.2 terpasang, Vue build, 17 tabel PostgreSQL nyata, PHP lint, 30 route, HTTP /up, halaman utama, JS, guest monitor 401, dan audit Composer/npm lulus. Audit tidak membuktikan semua kode aman.
- Run berikutnya menguji API dengan data sintetis: autentikasi, token, isolasi jawaban, autosave revision, submit, skor, dan publikasi. Hasil masih menunggu.

## Matriks pengujian lanjutan (belum dinyatakan lulus)
| ID | Skenario | Hasil yang diharapkan |
| --- | --- | --- |
| T01 | Login admin/guru/siswa | Peran benar, sesi lama tidak berlaku |
| T02 | Akses API tanpa login/CSRF | HTTP 401/419 |
| T03 | Guru mencoba kontrol admin | HTTP 403 |
| T04 | Siswa meminta attempt siswa lain | HTTP 404 |
| T05 | Token salah / luar sesi | Ditolak |
| T06 | Start dua kali | Satu attempt dan snapshot tetap |
| T07 | Simpan revisi baru lalu retry lama | Jawaban terbaru tetap |
| T08 | Durasi habis / akhir sesi | Tolak perubahan; submit sesuai aturan |
| T09 | Submit ganda | Tidak menggandakan hasil |
| T10 | Offline terlambat | Pending review; tidak langsung menimpa jawaban |
| T11 | Pindah perangkat | Sesi lama batal; jawaban tersinkron dipulihkan |
| T12 | Penilaian essay dan publish | Nilai sesuai bobot, akses siswa terbatas |
| T13 | Status monitor dan filter | Data aktual DB sesuai kelas/jadwal/NIS |
| T14 | Beban 2.000 siswa | Ukur error rate, p95, autosave, DB, CPU, RAM; uji di target |
| T15 | Uji backup dan restore | Data peserta, jawaban, nilai dapat dipulihkan |
| T16 | Audit dependensi dan keamanan | Periksa temuan, perbaiki, uji ulang |
Tidak ada jaminan bebas bug atau celah absolut. Catat timestamp, commit, run, fixture, output aktual, dan status setiap tes. Hindari data siswa asli dalam CI.

- Run 50636018963: login tiga peran, autentikasi dan CSRF lulus; token valid ditolak karena waktu fixture tersimpan dengan asumsi zona waktu database berbeda. Perbaikan: zona waktu internal UTC pada Laravel dan PostgreSQL; UI tetap WITA. Pengujian lanjutan harus diverifikasi ulang.

## Simulasi lima siswa
Fixture sintetis tests/fixtures/siswa.xlsx, guru.xlsx, soal.xlsx, soal.docx dipakai dalam CI. Matematika, lima siswa, dua ruang, dua jadwal sesi, soal pilihan tunggal/ganda, benar-salah, essay. Tes menguji pratinjau dan duplikat, impor, penomoran, token, pengerjaan, autosave, lock/unlock dengan toleransi satu hanya untuk fixture, submit, koreksi essay, dan publikasi. Hasil run baru masih menunggu. Toleransi fixture bukan keputusan kebijakan sekolah.

Run 50637075127 — LULUS: lima siswa sintetis mengerjakan soal Matematika, seluruh skenario API termasuk impor Excel siswa/guru, Excel/Word soal, preview duplikat, dua ruang, dua sesi, token, lock/unlock, autosave, submit, koreksi essay, publikasi dan sesi tunggal lulus. Composer/npm audit lulus. Bukti: https://github.com/farhananbiya/farhan-cbt/actions/runs/50637075127. Uji browser visual, Android/SEB, fitur belum dibuat, load test dan audit keamanan independen masih diperlukan.
