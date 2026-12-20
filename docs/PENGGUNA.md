# Panduan penggunaan versi alpha
## Super Admin
Setelah instalasi dan pembuatan akun, masuk, atur jurusan/kelas/ruang/mapel, buat akun guru dan siswa. Generate nomor peserta berdasarkan tahun, kode jurusan, kelas dan urut global. Buat jadwal berdasarkan bank soal, sesi, batas akhir dan peserta. Monitor progres semua siswa; unlock, logout atau force submit hanya admin dengan alasan.
## Guru
Buat bank soal dan pertanyaan; tentukan durasi, KKM, mode submit dan kebijakan remedial. Guru memantau semua peserta, tetapi tidak melakukan aksi pengendalian siswa. Koreksi dan publikasi nilai bank milik guru.
## Siswa
Masuk dengan kredensial sekolah; pilih ujian, masukkan token, baca informasi ujian, tekan Mulai Ujian. Timer dimulai saat tombol ditekan. Siswa terlambat tetap dibatasi akhir sesi. Pilih jawaban atau ragu-ragu, periksa status penyimpanan, dan submit saat diizinkan. Bila offline, jangan hapus data browser; versi alpha menempatkan paket terlambat dalam peninjauan admin.
## Batasan
Fitur versi alpha belum mencakup semua spesifikasi. Lihat README, pengujian, dan catatan rilis. Jangan dipakai pada penilaian resmi sampai uji fungsional, keamanan dan beban selesai.

## Impor Office (template terbatas)
Di Master data, unggah XLSX siswa atau guru. Header siswa: name, username, password, nis, class, room. Nama kelas harus tidak ambigu dan ruang harus sudah tersedia. Header guru: name, username, password. Di bank soal pilih XLSX atau DOCX dengan tabel: kind, prompt, options, correct, weight. Gunakan pemisah | untuk opsi/kunci (indeks 0-based); essay/short boleh kosong. Pilih Pratinjau dahulu, koreksi nomor baris yang gagal, lalu Impor. File template sintetis ada di tests/fixtures. Tidak mendukung formula, format Word bebas, gambar, atau workbook multi-sheet. Jaga kerahasiaan file yang memuat password, gunakan password awal unik dan ubah sebelum penggunaan nyata.

Tombol unduh template Excel tersedia di impor siswa/guru. Pada bank soal tersedia tombol unduh template Excel dan Word. Isi sheet pertama atau tabel pertama sesuai header. Template guru/siswa kosong; contoh soal perlu diganti/hapus sebelum impor nyata.
