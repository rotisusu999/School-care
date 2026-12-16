# Laporan Audit dan Perbaikan SchoolCare

**Tanggal pemeriksaan:** 9 Desember 2026  
**Sumber:** `school-care.zip` dan `school_care_db (2).sql` yang diunggah pada percakapan ini.  
**Database target:** MariaDB 10.11.19.  
**PHP pada dump:** 8.5.13.  
**PHP CLI yang tersedia untuk audit:** 8.4.24.

## 1. Ringkasan

ZIP dan dump SQL diperiksa sebagai satu proyek. Sejumlah konflik antara kode PHP dan skema aktual diperbaiki di salinan kerja. File ZIP asli dan SQL dump asli tidak diubah.

Hasil yang benar-benar diuji pada lingkungan audit:

- 33 dari 33 file PHP pada paket rilis lolos `php -l`.
- 2 dari 2 file JavaScript eksternal lolos `node --check`.
- 6 blok JavaScript inline lolos pemeriksaan sintaks setelah ekspresi PHP server-side diganti dengan nilai netral untuk keperluan parse.
- 79 referensi include berbasis `__DIR__` menunjuk ke file yang tersedia.
- Uji fungsi terisolasi untuk CSRF, pembentukan/pemusnahan session, validasi role, dan hashing password lulus.
- Skema instalasi baru memiliki 9 tabel yang diharapkan dan tidak memuat data akun/tiket pengujian.

**Batas penting:** pengujian koneksi dan query MariaDB end-to-end belum dapat dijalankan di lingkungan audit karena PHP CLI tidak menyediakan `pdo_mysql` atau `mysqli`, dan tidak tersedia server/client MariaDB. Pengujian browser juga belum dijalankan. Karena itu, proyek ini belum boleh disebut lulus uji integrasi penuh.

## 2. Perbaikan yang diterapkan

| Area | Perbaikan |
|---|---|
| Session/authentication | Bootstrap koneksi dibuat tetap tersedia melalui global PDO ketika file config dimuat dari helper. Ditambahkan validasi ulang identitas ke database pada request terlindungi. Status aktif, soft delete, perubahan role, dan `session_version` sekarang diperiksa. Jika database tidak tersedia, akses ditolak dengan respons layanan sementara, bukan meloloskan sesi tanpa validasi. |
| Login | Query login mengambil `session_version` agar informasi versi sesi ikut disimpan ketika login. Notifikasi sesi yang sudah tidak berlaku ditambahkan. |
| Policy | Persetujuan tidak lagi mengandalkan `localStorage`. Policy ditampilkan melalui halaman khusus, checkbox wajib dicentang, persetujuan dikirim melalui POST + CSRF dan disimpan pada `users.policy_accepted_version` serta `policy_accepted_at`. Penolakan menggunakan POST ke endpoint logout sebenarnya. |
| Password recovery | Alur lama yang mengacu ke `password_resets` dan `password_reset_attempts` diganti agar menggunakan `password_reset_challenges` yang tersedia di dump. Batas tiga percobaan, masa tantangan 10 menit, penguncian 15 menit setelah tiga kegagalan, pembatasan permintaan per client, dan token reset satu kali selama 15 menit diterapkan. |
| Reset password | Setelah password diubah, `session_version` dinaikkan dan tantangan/token reset lain untuk akun tersebut dikonsumsi agar sesi lama dan token lain tidak dapat dipakai lagi. |
| Ticket detail | `tickets/show.php` sekarang membedakan akses Admin (semua tiket aktif), Technician (hanya tiket yang ditugaskan), dan User (hanya tiket miliknya). Tiket soft-deleted tidak ditampilkan. |
| Alur request | Pemanggilan `require_login()` berulang pada `tickets/show.php` dan `tickets/workflow.php` dihapus karena `require_role()` sudah menjalankan pemeriksaan login. |
| Layout | Dashboard sekarang menutup struktur layout melalui footer global. `tickets/update.php` yang sebelumnya belum memanggil footer global sekarang juga menutup wrapper, memuat script drawer sidebar, dan menutup dokumen HTML secara konsisten. |
| User listing | Daftar dan ringkasan pengguna mengecualikan akun yang sudah soft-deleted. |
| SQL/schema | Dump lama yang berisi data akun/tiket uji dikeluarkan dari paket kerja. Dibuat `database/schema.sql` berisi struktur 9 tabel dan hanya seed tabel referensi kategori/status/prioritas. Indeks rate-limit reset dimasukkan ke schema bersih. |
| Hardening | Enam halaman diagnostik/uji sementara dihapus dari paket rilis karena menampilkan detail database, CSRF token, konfigurasi session, atau menggunakan data uji tetap. Aturan `.htaccess` juga tetap menolak nama file diagnostik bila file uji kelak ditambahkan kembali. File database dilindungi dari akses HTTP langsung. `.gitignore` mencegah SQL dump privat ikut terunggah kecuali `database/schema.sql` yang sudah disanitasi. |
| Dokumentasi | Panduan password recovery diperbarui agar sesuai dengan schema aktual serta memperingatkan agar migration tidak dijalankan membabi buta pada database yang sudah mutakhir. |

## 3. File utama yang berubah

- `config/database.php`
- `includes/auth.php`
- `includes/policy_modal.php`
- `includes/footer.php`
- `auth/login.php`
- `auth/policy.php` (baru)
- `auth/accept-policy.php` (baru)
- `auth/forgot-password.php`
- `auth/reset-password.php`
- `dashboard/index.php`
- `tickets/show.php`
- `tickets/workflow.php`
- `tickets/update.php`
- `users/index.php`
- `.htaccess`
- `.gitignore`
- `database/schema.sql` (baru/disanitasi)
- `database/migrations/2026-12-09-password-reset.sql`
- `PANDUAN_LUPA_PASSWORD.md`

File SQL lama `database/school_care_db (1).sql` yang membawa data uji tidak dimasukkan dalam paket hasil. Enam halaman pengujian sementara juga dikeluarkan. Data database aktual tidak dihapus atau diubah oleh proses audit ini.

## 4. Pengujian yang dijalankan

| Pengujian | Hasil |
|---|---|
| `php -l` seluruh PHP | LULUS, 33/33 file (PHP CLI 8.4.24) |
| `node --check` JavaScript eksternal | LULUS, 2/2 file |
| JavaScript inline di PHP | LULUS, 6 blok |
| Referensi include `__DIR__` | LULUS, 79 referensi; tidak ada file target yang hilang |
| CSRF | LULUS: token benar diterima; token salah ditolak |
| Session identity | LULUS: user ID, role, dan `session_version` disimpan dan dibaca kembali |
| Role validation | LULUS: role tidak dikenal ditolak |
| Password hashing | LULUS: `password_hash()` dan `password_verify()` round-trip |
| Render Policy modal | LULUS: endpoint Setuju/Tidak Setuju POST, checkbox wajib, CSRF field, serta tidak bergantung pada `localStorage` |
| Session destruction | LULUS pada harness PHP CLI |
| Struktur schema SQL | LULUS secara pemeriksaan statis: 9/9 tabel dan kolom utama ditemukan |
| Privasi schema bersih | LULUS: tidak ada seed akun atau tiket uji dalam `database/schema.sql` |
| Referensi tabel reset lama | LULUS: tidak ditemukan referensi aplikasi ke `password_resets` atau `password_reset_attempts` |

### Pengujian yang belum dapat dijalankan

1. Query SQL aktual, transaksi, foreign key, dan migration terhadap MariaDB 10.11.19.
2. Login live untuk akun Admin, Technician, dan User.
3. Siklus Policy dari login sampai persetujuan tersimpan di database.
4. Alur mini-game, pengiriman email, pembukaan token, dan reset password terhadap database nyata.
5. Pengujian visual/responsive dan navigasi melalui browser.
6. Security/regression testing end-to-end.

Penyebab utamanya adalah lingkungan audit tidak memiliki driver PHP MySQL maupun server MariaDB. Pemeriksaan sintaks PHP dan pengujian fungsi terisolasi tidak menggantikan tes integrasi.

## 5. Evaluasi dan risiko yang masih tersisa

### 5.1 Data password akun

Dari 8 akun pada dump, 2 nilai password berbentuk hash bcrypt dan 6 nilai lainnya bukan hash bcrypt yang valid (termasuk nilai placeholder dan teks biasa). Nilai-nilai tersebut tidak diubah selama audit karena tidak mungkin menyimpulkan password yang benar atau menggantinya tanpa proses reset yang sah. `password_verify()` akan menolak nilai yang bukan hash. Akun terdampak perlu menjalani reset password melalui email yang dapat diakses atau proses reset admin yang terkontrol.

### 5.2 Kondisi tiket

Seluruh 12 dari 12 tiket pada dump yang diberikan memiliki `deleted_at` terisi. Dengan demikian, pada snapshot tersebut tidak ada tiket aktif yang akan muncul di daftar aktif/dashboard. Ini bisa merupakan hasil pengujian soft delete, tetapi harus dikonfirmasi sebelum melakukan restore massal. Tidak ada data tiket yang dipulihkan atau dihapus oleh patch.

### 5.3 Email reset

Konfigurasi SMTP belum diverifikasi dan kredensial SMTP lokal tidak disertakan. Mode development hanya menulis tautan reset ke Apache `error.log` saat request berasal dari localhost. Pengiriman email sungguhan masih perlu dikonfigurasi dan diuji di XAMPP.

### 5.4 Mini-game

Tantangan memori memberi batas percobaan di sisi server tetapi bukan bukti identitas maupun CAPTCHA kuat. Email reset tetap wajib. Jangan mengubah alur agar permainan saja dapat mengizinkan penggantian password.

### 5.5 Fitur lain

Audit/perbaikan ini berfokus pada sinkronisasi auth, policy, pemulihan password, route detail tiket, layout footer, dan sanitasi paket. Fitur manajemen akun penuh, restore tiket, penambahan komentar, dan profil belum dinyatakan selesai oleh pekerjaan ini.

## 6. Cara menerapkan hasil

1. Simpan backup folder proyek dan database yang sekarang.
2. Ekstrak ZIP hasil perbaikan, lalu bandingkan dengan folder XAMPP sebelum mengganti file.
3. Jangan import `database/schema.sql` ke database yang sudah berisi data. File tersebut hanya untuk instalasi baru.
4. Dump database yang diberikan sudah memiliki tabel/kolom utama untuk patch ini. Gunakan perintah `SHOW TABLES`, `SHOW COLUMNS`, dan `SHOW INDEX` dalam `PANDUAN_LUPA_PASSWORD.md` sebelum memutuskan menjalankan migration.
5. Setelah file diterapkan, jalankan tes lokal dengan ketiga role. Periksa `xampp/apache/logs/error.log` jika ada kegagalan.

## 7. Kesimpulan

Paket hasil lolos pemeriksaan sintaks PHP/JavaScript, pemeriksaan referensi file, dan sejumlah uji fungsi terisolasi. Konflik yang terlihat dari source dan skema telah diperbaiki pada salinan kerja. Namun, koneksi database, email, UI browser, dan seluruh workflow masih membutuhkan pengujian langsung di XAMPP. Status yang tepat adalah **lulus pemeriksaan statis dan uji fungsi terisolasi; belum terverifikasi lulus integrasi MariaDB/end-to-end**.
