# Laporan Pengembangan dan Pengujian Fitur Lupa Password

Tanggal pemeriksaan: 9 Desember 2026  
Basis proyek: `SchoolCare_Project_Perbaikan_2026-12-08.zip`

## 1. Ringkasan perubahan

- Tautan **Lupa password?** pada `auth/login.php` sekarang menuju `auth/forgot-password.php`.
- Halaman identifikasi menerima username atau email.
- Memory Grid memakai papan 3 × 3 dan lima posisi unik dalam urutan acak.
- Jawaban diperiksa oleh PHP terhadap pola yang tersimpan di database.
- Satu tantangan memberi tiga kesempatan. Tiga kegagalan mengunci kombinasi akun dan fingerprint jaringan/perangkat selama 30 menit.
- Tantangan berlaku 10 menit dan maksimal lima permintaan dalam 30 menit untuk kombinasi yang sama.
- Jawaban benar menerbitkan token reset acak, yang disimpan di database hanya sebagai SHA-256 dan berlaku 5 menit.
- `auth/reset-password.php` memvalidasi token sekali pakai, mencocokkan konfirmasi password, lalu menyimpan hash dengan `password_hash()`.
- Setelah reset berhasil, token pemulihan lain yang belum terpakai untuk akun itu dibatalkan.
- Halaman pemulihan memakai font Playfair Display untuk heading, Inter untuk body, serta palet blueprint Violet `#7C3AED` dan Cyan `#22D3EE`, dengan Light/Dark Mode.

## 2. File yang ditambah atau diubah

**Diubah:**

- `auth/login.php`

**Ditambah:**

- `auth/forgot-password.php`
- `auth/reset-password.php`
- `includes/auth-recovery-layout.php`
- `assets/css/password-recovery.css`
- `assets/js/password-recovery.js`
- `database/migrations/2026-12-09-password-recovery.sql`
- `PANDUAN_LUPA_PASSWORD.md`

## 3. Hasil pemeriksaan otomatis

| Pemeriksaan | Hasil |
|---|---|
| PHP lint seluruh 28 file PHP proyek | Lulus |
| Pemeriksaan sintaks JavaScript dengan `node --check` | Lulus |
| Smoke test 100 pola acak, masing-masing lima posisi unik | Lulus |
| Smoke test `password_hash()` / `password_verify()` untuk password benar dan salah | Lulus |
| Pemeriksaan format token 256-bit dan hash token | Lulus |
| Pemeriksaan rute login → forgot → reset | Lulus |
| Pemeriksaan kolom migrasi yang dipakai kode | Lulus |
| Render shell layout PHP dan pemeriksaan struktur HTML | Lulus |
| Pemeriksaan CSRF pada form pemulihan dan reset | Lulus |

## 4. Batas pengujian lingkungan

Pengujian transaksi dan query langsung terhadap MariaDB **belum dapat dijalankan di lingkungan pemeriksaan ini**. PHP CLI yang tersedia hanya memuat ekstensi PDO dasar, tanpa driver `pdo_mysql`, dan tidak tersedia executable/server MySQL atau MariaDB. Karena itu, hasil di atas adalah pemeriksaan sintaks, smoke test kriptografi, render layout, serta pemeriksaan integrasi statis. Ini bukan klaim bahwa alur database sudah berhasil diuji langsung di komputer XAMPP.

Pengujian akhir di XAMPP tetap wajib dilakukan setelah migrasi dijalankan. Langkahnya tersedia pada `PANDUAN_LUPA_PASSWORD.md`.

## 5. Checklist uji manual XAMPP

1. Backup folder proyek dan database terlebih dahulu.
2. Jalankan migrasi `2026-12-09-password-recovery.sql` pada database `school_care_db`.
3. Buka login, klik **Lupa password?**, dan mulai dengan username akun uji yang aktif.
4. Selesaikan pola Memory Grid dengan urutan yang tepat. Pastikan halaman Password Baru terbuka.
5. Masukkan password baru dan konfirmasi yang sama. Pastikan diarahkan ke login dan password baru dapat dipakai.
6. Ulangi dengan akun uji terpisah dan sengaja salah tiga kali. Pastikan pemulihan ditolak selama lock 30 menit.
7. Uji token yang sudah dipakai atau sudah kedaluwarsa. Pastikan token tidak dapat dipakai lagi.
8. Uji password kurang dari 8 karakter dan konfirmasi yang berbeda. Pastikan validasi menolak keduanya.

Jangan gunakan akun Admin utama untuk uji lockout tiga kali; gunakan akun uji agar tidak mengunci akses administrasi saat demonstrasi.

## 6. Catatan keamanan dan batas penggunaan

Memory Grid adalah tantangan anti-bot sederhana, bukan bukti identitas pemilik akun. Orang yang mengetahui username/email akun tetap dapat mencoba memulihkannya. Rancangan ini mengikuti keputusan bahwa proyek sekolah tidak memakai email atau Recovery Key. Jangan gunakan sebagai satu-satunya pemulihan pada layanan publik atau sistem yang menyimpan data sensitif.
