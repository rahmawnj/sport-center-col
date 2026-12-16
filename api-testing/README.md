# API Testing Lab (Standalone PHP)

Tool testing API lokal. Jalankan tanpa menambah Laravel routes, migration, atau tabel.

## Menjalankan
Dari root repository:

```powershell
php -S 127.0.0.1:8082 -t api-testing
```

Buka http://127.0.0.1:8082. Laravel tetap berjalan terpisah di http://127.0.0.1:8000. PHP extension cURL harus aktif.

## Device access
Satu endpoint untuk dua jenis akses:

### Member Gym · Face ID
POST `{LARAVEL_URL}/api/device/access`

```json
{
  "device_code": "GYM-FACE-01",
  "device_type": "member",
  "member_code": "MBR-0001"
}
```

### Tiket · QR Code
POST `{LARAVEL_URL}/api/device/access`

```json
{
  "device_code": "GATE-QR-01",
  "device_type": "qrcode",
  "scan_code": "BOOKING-CODE"
}
```

`device_code` harus sama dengan `devices.device_code`, bukan ID database. Perangkat harus aktif, memakai `connection_type=api`, dan jenisnya harus sesuai: `faceid` untuk member atau `qrcode` untuk tiket. Kode member berasal dari `member_profiles.member_code`. QR tiket harus valid, lunas/disetujui, masih dalam jadwal, dan sesuai perangkat bila perangkat ditentukan.

## Response
Akses diterima:
```json
{"status": true, "message": "Akses diberikan."}
```

Akses ditolak:
```json
{"status": false, "message": "Alasan penolakan."}
```

Payload tidak valid mengembalikan HTTP 422 dengan `status: false`.

## FaceRec AddPersons
POST `{FACEREC_URL}/action/AddPersons`, Basic Auth, JSON UTF-8. Pilih foto JPEG di form, tool mengubahnya menjadi data URL base64. Kredensial Basic Auth hanya dikirim ke PHP proxy saat request, tidak disimpan ke localStorage atau database.

## Keamanan
Tool ini untuk localhost/dev saja. Base URL Laravel dibatasi ke localhost/127.0.0.1. FaceRec URL hanya isi dengan perangkat yang dipercaya. Jangan expose folder ini ke internet.
