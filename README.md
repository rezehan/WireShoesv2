<div align="center">

# 👟 WireShoes v2

**Platform Kustomisasi & E-Commerce Sepatu Modern dengan Fitur *SwapSole***

[![Laravel](https://img.shields.io/badge/Laravel-FF2D20?style=for-the-badge&logo=laravel&logoColor=white)](https://laravel.com)
[![Inertia.js](https://img.shields.io/badge/Inertia.js-9553E9?style=for-the-badge&logo=inertia&logoColor=white)](https://inertiajs.com)
[![Vue.js](https://img.shields.io/badge/Vue.js-4FC08D?style=for-the-badge&logo=vuedotjs&logoColor=white)](https://vuejs.org)
[![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-06B6D4?style=for-the-badge&logo=tailwindcss&logoColor=white)](https://tailwindcss.com)
[![Vite](https://img.shields.io/badge/Vite-646CFF?style=for-the-badge&logo=vite&logoColor=white)](https://vitejs.dev)

[Tentang Proyek](#-tentang-proyek) •
[Fitur Utama](#-fitur-utama) •
[Tech Stack](#-tech-stack) •
[Instalasi](#-instalasi) •
[Testing](#-testing) •
[Kontribusi](#-kontribusi)

</div>

---

## 📖 Tentang Proyek

**WireShoes v2** adalah aplikasi web modern yang dibangun menggunakan arsitektur **Laravel + Inertia.js (Vue)**. Proyek ini dirancang untuk memberikan pengalaman eksplorasi dan kustomisasi sepatu yang interaktif, cepat, dan responsif—termasuk fitur unggulan **SwapSole** yang memungkinkan pengguna mempratinjau pergantian sol sepatu secara langsung.

---

## ✨ Fitur Utama

- **🔄 SwapSole Preview** — Pratinjau interaktif untuk memadupadankan *upper* dan sol sepatu secara *real-time*.
- **⚡ Single-Page App Experience** — Navigasi mulus tanpa *reload* halaman penuh berkat integrasi Inertia.js dan Vue.
- **🎨 Antarmuka Modern & Responsif** — Desain bersih yang dioptimalkan untuk perangkat *desktop* maupun *mobile* menggunakan Tailwind CSS.
- **🔒 Arsitektur Andal** — Mengikuti praktik terbaik (*best practices*) Laravel untuk keamanan, performa *database*, dan struktur kode yang mudah dipelihara.
- **🧪 Pengujian Terotomasi** — Dilengkapi dengan *test suite* PHPUnit untuk menjaga stabilitas fitur.

---

## 🛠️ Tech Stack

| Kategori | Teknologi |
| :--- | :--- |
| **Backend** | Laravel (PHP) |
| **Frontend** | Vue.js, Inertia.js |
| **Styling** | Tailwind CSS |
| **Build Tool** | Vite |
| **Testing** | PHPUnit |

---

## 🚀 Instalasi

Ikuti langkah-langkah berikut untuk menjalankan **WireShoes v2** di lingkungan lokal Anda.

### Prasyarat
Pastikan perangkat Anda telah terpasang:
- **PHP** `>= 8.2` & **Composer**
- **Node.js** `>= 18.x` & **NPM**
- **Database** (MySQL / PostgreSQL / SQLite)

### Langkah-langkah

1. **Clone repositori**
   ```bash
   git clone https://github.com/username/WireShoesv2.git
   cd WireShoesv2
   ```

2. **Instal dependensi Backend & Frontend**
   ```bash
   composer install
   npm install
   ```

3. **Konfigurasi Environment**
   Salin berkas `.env.example` menjadi `.env` dan sesuaikan pengaturan *database* Anda:
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```

4. **Migrasi Database**
   ```bash
   php artisan migrate --seed
   ```

5. **Jalankan Server Pengembangan**
   Buka dua terminal terpisah untuk menjalankan Laravel dan Vite:
   ```bash
   # Terminal 1 - Backend
   php artisan serve

   # Terminal 2 - Frontend (Vite)
   npm run dev
   ```

Aplikasi kini dapat diakses melalui `http://localhost:8000`.

---

## 🧪 Testing

Untuk menjalankan pengujian terotomasi, gunakan perintah berikut:

```bash
php artisan test
```

Atau langsung menggunakan PHPUnit:

```bash
./vendor/bin/phpunit
```

---

## 📁 Struktur Proyek Singkat

```text
WireShoesv2/
├── app/                # Logika bisnis, Model, Controller
├── database/           # Migrasi, Factory, dan Seeder
├── resources/
│   ├── js/             # Komponen Vue & halaman Inertia
│   └── css/            # Konfigurasi Tailwind CSS
├── routes/             # Definisi rute web & API
├── tests/              # Feature & Unit tests
├── composer.json       # Dependensi PHP
├── package.json        # Dependensi JavaScript
└── vite.config.js      # Konfigurasi Vite
```

---

## 🤝 Kontribusi

Kontribusi selalu terbuka! Jika Anda ingin menambahkan fitur atau memperbaiki *bug*:

1. *Fork* repositori ini.
2. Buat *branch* fitur baru (`git checkout -b fitur/nama-fitur`).
3. *Commit* perubahan Anda (`git commit -m 'Menambahkan fitur X'`).
4. *Push* ke *branch* tersebut (`git push origin fitur/nama-fitur`).
5. Ajukan *Pull Request*.

---

## 📄 Lisensi

Didistribusikan di bawah lisensi MIT. Lihat berkas `LICENSE` untuk informasi lebih lanjut.

---

<div align="center">
  Dibuat dengan ❤️ oleh Tim <strong>WireShoes v2</strong>
</div>
