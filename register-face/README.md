# Register Face

Aplikasi PHP untuk memilih member, mengambil foto wajah, menyimpan foto ke Laravel, dan mendaftarkan wajah ke perangkat FaceRec.

## Menjalankan di Windows

1. Pastikan Laravel aktif dan endpoint member bisa dibuka: `https://7zone.id/api/members`.
2. Pastikan `register-face/.env` sudah berisi `FACE_REGISTER_PIN`, IP, Device ID, username, dan password FaceRec.
3. Aktifkan public storage Laravel jika belum pernah:
   ```powershell
   php artisan storage:link
   ```
4. Jalankan dari root repository:
   ```powershell
   php -S 127.0.0.1:8081 -t register-face
   ```
5. Buka `http://127.0.0.1:8081`, masukkan PIN, pilih member, aktifkan kamera, ambil foto, lalu klik **Daftarkan**.

URL server Laravel dapat diubah dari menu **Pengaturan FaceRec**. Nilai default: `https://7zone.id`. URL ini dipakai untuk mengambil daftar member dan menyimpan foto ke server.

## Alur pendaftaran

- Foto dikirim melalui endpoint PHP yang memeriksa sesi PIN Register Face.
- PHP meneruskan foto ke API Laravel dengan token internal yang dicocokkan terhadap `FACE_REGISTER_PIN` pada `register-face/.env`.
- Laravel menyimpan foto pada `storage/app/public/member-faces` dan memperbarui `member_profiles.face_photo_path`.
- Setelah penyimpanan server berhasil, PHP meneruskan foto ke perangkat FaceRec melalui endpoint `/action/AddPersons`.
- Jika FaceRec gagal setelah foto tersimpan, halaman akan memberi tahu bahwa foto server sudah tersimpan tetapi pendaftaran perangkat belum berhasil.

## Catatan

- PHP harus memiliki ekstensi cURL aktif.
- Browser meminta izin kamera. Kamera bekerja melalui `localhost` atau HTTPS.
- Perangkat FaceRec harus dapat dijangkau dari mesin yang menjalankan PHP.
- Jangan mengekspos aplikasi Register Face ke internet tanpa perlindungan tambahan karena foto wajah termasuk data biometrik.
