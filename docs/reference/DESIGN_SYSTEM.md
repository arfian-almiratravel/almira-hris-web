# DESIGN SYSTEM

> Warm Minimalism · Quiet Confidence · Data First

Dokumen ini mendefinisikan bahasa visual untuk antarmuka aplikasi berbasis data. Gunakan sebagai panduan desain dan implementasi, bukan sebagai template halaman. Jangan menyalin susunan layar, merek, ikon spesifik, teks, angka, atau konten dari screenshot referensi.

## 1. Identity

**Product archetype:** aplikasi operasional dan analitik modern, dengan karakter visual produk fintech premium. Cocok diterapkan pada SaaS, CRM, dashboard administrasi, dan aplikasi bisnis tanpa harus membawa konten finansial.

**Personality:** tenang, hangat, presisi, profesional, approachable, dan percaya diri. Terasa seperti alat kerja sehari-hari yang dirancang dengan perhatian editorial, bukan dashboard enterprise yang kaku atau landing page yang mencolok.

**Visual principles:**

- **Quiet canvas, expressive accent.** Permukaan netral yang tenang dengan sedikit aksen jingga kemerahan.
- **Soft geometry.** Sudut membulat, bentuk kapsul, dan bidang yang lembut, tetapi tidak kekanak-kanakan.
- **Data first.** Angka, informasi, dan tindakan lebih penting daripada dekorasi.
- **Layer through tone.** Pisahkan konten menggunakan perbedaan warna permukaan, bukan bayangan tebal atau garis berlebihan.
- **Selective emphasis.** Hanya satu fokus visual dominan dalam satu kelompok informasi.

## 2. Palette

Palet light mode bernuansa putih hangat, abu-abu lembut, near-black, dan burnt orange. Nilai warna utama diambil secara aproksimasi dari screenshot; warna status dan token aksesibilitas dilengkapi sebagai keputusan desain.

### Core colors

| Token | Hex | Penggunaan |
| --- | --- | --- |
| `--canvas` | `#F3F4F1` | Latar utama aplikasi; memberi kontras lembut terhadap card. |
| `--surface` | `#FFFFFF` | Card, panel, popover, dialog, dan permukaan interaktif utama. |
| `--surface-subtle` | `#F7F7F5` | Panel bersarang, header tabel, tombol sekunder, area chart. |
| `--border` | `#E8E9E5` | Garis pemisah, outline card opsional, dan border input. |
| `--text-primary` | `#1C1C1C` | Judul, angka, isi utama, tombol primary, seri chart netral. |
| `--text-secondary` | `#62645F` | Deskripsi, label sekunder, tanggal, dan metadata. |
| `--text-muted` | `#71736E` | Informasi tersier, caption, label sumbu chart. |
| `--accent` | `#C94318` | Highlight card, tindakan aksen khusus, indikator terpilih bila perlu. |
| `--accent-bright` | `#EB5A2B` | Fill meter, seri chart aksen, ikon dekoratif, dan indikator kecil. |
| `--accent-soft` | `#FCEDE7` | Latar ikon atau indikator aksen dengan intensitas rendah. |
| `--on-dark` | `#FFFFFF` | Teks di atas near-black atau burnt orange gelap. |

### Semantic colors

| State | Foreground | Soft background | Penggunaan |
| --- | --- | --- | --- |
| Success | `#23744B` | `#E9F5ED` | Berhasil, aktif, tren positif. |
| Danger | `#B8323D` | `#FCEBED` | Gagal, error, tindakan destruktif, tren negatif bila relevan. |
| Warning | `#946000` | `#FFF3DD` | Perhatian, proses, atau kondisi mendekati batas. |
| Neutral | `#62645F` | `#F0F1EE` | Status informasional atau belum ditentukan. |

### Color rules

- Target komposisi visual: sekitar **85% permukaan netral, 10% near-black, 5% aksen**. Ini pedoman, bukan kuota piksel.
- Gunakan near-black sebagai warna primary action default. Burnt orange adalah aksen karakter, bukan warna wajib semua tombol.
- Gunakan `--accent-bright` terutama pada grafik dan elemen nonteks; jangan mengandalkan warna ini untuk teks kecil di atas putih atau teks putih di atasnya.
- Hindari warna jenuh tambahan, gradien dekoratif, dan pure black sebagai warna utama antarmuka.
- Status harus memiliki label atau ikon selain warna. Makna positif/negatif mengikuti konteks metrik, bukan sekadar arah naik/turun.
- Target WCAG AA: rasio kontras 4.5:1 untuk teks biasa, 3:1 untuk teks besar dan batas komponen bermakna. Verifikasi pasangan warna aktual, termasuk hover, selected, dan focus.

## 3. Typography

Gunakan **Inter** sebagai satu-satunya keluarga font desain; fallback `sans-serif` hanya bila font tidak tersedia. Identitas font asli tidak dapat dipastikan dari screenshot, sehingga Inter dipilih karena karakter sans-serif yang bersih dan netral.

| Role | Size | Weight | Line height | Tracking |
| --- | --- | --- | --- | --- |
| Display / hero metric | 36–40px | 400 | 1.15 | -0.035em |
| Page title | 26–28px | 600 | 1.25 | -0.025em |
| Large metric | 28–32px | 400 | 1.15 | -0.03em |
| Compact metric | 22–24px | 400 | 1.2 | -0.02em |
| Section title | 18–20px | 600 | 1.35 | -0.015em |
| Card title | 14–16px | 500–600 | 1.4 | Normal |
| Body | 14px | 400 | 1.5 | Normal |
| Button / label | 13–14px | 500 | 1.4 | Normal |
| Caption / metadata | 12px | 400 | 1.4 | Normal |

**Numeric treatment:**

- Semua angka besar menggunakan **font-weight: 400 (Regular)**, bukan bold. Hierarki dibentuk dengan ukuran, ruang, dan kontras.
- Gunakan `font-variant-numeric: tabular-nums lining-nums` untuk angka finansial, tabel, metrik, dan counter yang perlu sejajar.
- Satuan atau simbol dapat dibuat lebih kecil bila perlu, tanpa mengurangi kejelasan.
- Gunakan format angka dan satuan sesuai locale produk. Rata kanan nilai numerik dalam tabel.
- Gunakan sentence case; hindari ALL CAPS untuk label rutin.
- Jangan menggunakan font display, monospace dekoratif, atau lebih dari satu keluarga font.

## 4. Components

### 4.1 Cards & surfaces

- Card utama: putih, radius **16px**, padding **20–24px**, border 1px halus bila diperlukan, tanpa shadow secara default.
- Compact card: radius **12–14px**, padding **14–16px**; inner surface dapat memakai `--surface-subtle`.
- Highlight card: background `--accent` atau `--text-primary`, teks putih, radius konsisten; gunakan secara selektif.
- Pisahkan kelompok informasi melalui whitespace dan tonal contrast. Hindari card bersarang lebih dari dua tingkat jika tidak diperlukan.
- Judul, angka utama, dan konteks sekunder membentuk hierarki, bukan posisi yang wajib disalin.
- Shadow hanya untuk elemen mengambang (popover/dialog), misalnya `0 8px 24px rgba(28,28,28,.08)`.

### 4.2 Charts

- Tampilan chart ringan: plot netral, grid horizontal tipis atau putus-putus, sumbu dan label kecil, minim ornamen.
- Bar chart menggunakan ujung membulat (radius 6–12px, maksimum setengah lebar bar). Garis chart, bila digunakan, sekitar 2px dengan sudut halus.
- Seri utama dapat memakai `--accent-bright`, seri pembanding `--text-primary`; seri tambahan menggunakan turunan netral yang cukup berbeda.
- Pola garis diagonal tipis pada satu seri diperbolehkan sebagai ciri visual dan pembeda nonwarna, selama tetap terbaca. Jangan gunakan tekstur pada setiap elemen.
- Pertahankan baseline nol pada bar chart kuantitatif; jangan memberi jarak dekoratif yang mengubah arti stacked bar.
- Label sumbu 12px; legenda sederhana dengan marker kecil. Tooltip putih, ringkas, dan dapat diakses lewat keyboard atau alternatif data tabel.
- Pilih tipe chart sesuai data, bukan karena tipe chart tertentu terlihat pada referensi.

### 4.3 Meters & progress

- Track berbentuk kapsul, tinggi **8–12px**, warna netral lembut; fill `--accent-bright` dengan ujung membulat.
- Track sisa dapat diberi hatch diagonal berkontras rendah sebagai detail opsional.
- Tampilkan nilai dan kapasitas atau persentase sebagai teks, tidak hanya panjang bar.
- Gunakan warna status hanya ketika meter melewati ambang bermakna. Lebar fill harus proporsional dengan nilai sebenarnya.
- Untuk progress tidak diketahui, gunakan indikator indeterminate yang berbeda secara jelas dari progress terukur.

### 4.4 Buttons

| Variant | Appearance | Usage |
| --- | --- | --- |
| Primary | Near-black, teks putih, pill | Tindakan utama dalam satu konteks. |
| Secondary | Soft neutral, teks near-black, pill | Tindakan pendamping. |
| Accent | Burnt orange gelap, teks putih, pill | Tindakan khusus yang perlu aksen merek. |
| Outline | Putih/transparan, border lembut, teks gelap | Filter atau tindakan utilitas. |
| Ghost / icon | Transparan atau putih, ikon outline | Toolbar, kontrol ringkas, tindakan tersier. |

- Tinggi default **40px**, compact **32–36px**, touch **44–48px**; padding horizontal 16–20px; radius `999px`.
- Gunakan label 13–14px / weight 500 dan ikon 16–18px dengan jarak 8px bila dibutuhkan.
- Hover: perubahan tone ringan; active: perubahan tone sedikit lebih kuat. Disabled harus terlihat berbeda tanpa menghilangkan keterbacaan label.
- Focus-visible: ring near-black atau warna berkontras cukup, 2px dengan offset 2px. Jangan menghapus indikator fokus.
- Target interaksi ikon minimal 24×24px dengan jarak yang memadai; utamakan 44×44px untuk sentuhan.

### 4.5 Badges, navigation & icons

- Badge kecil berbentuk kapsul dengan latar soft semantic, label 11–12px, weight 500; titik status 6–8px bila relevan.
- Navigasi aktif dapat memakai kapsul near-black dengan teks/ikon putih. Navigasi nonaktif tetap netral.
- Ikon menggunakan satu gaya outline yang konsisten, ukuran 16–20px, stroke sekitar 1.5–1.75px.
- Hindari ikon multicolor, ilustrasi dekoratif berlebihan, dan badge pada setiap informasi.
- Bentuk kapsul adalah bahasa visual kontrol, bukan aturan bahwa navigasi harus memiliki posisi atau susunan tertentu.

### 4.6 Inputs & data tables

- Input: tinggi 36–40px, radius 10–12px, background putih, border 1px halus, focus ring jelas.
- Tabel: header bernuansa `--surface-subtle`, row separator tipis, tinggi baris **44–48px**, padding horizontal **12–16px**.
- Gunakan permukaan netral lembut untuk row hover/selected; checkbox atau radio tetap menjadi indikator pemilihan yang eksplisit.
- Hindari zebra striping kontras tinggi dan garis vertikal di setiap kolom.

## 5. Density

**Density: medium / comfortably compact (2/3).** Informasi cukup padat untuk kebutuhan operasional, tetapi setiap kelompok memiliki ruang bernapas. Permukaan terasa lapang meski isi internal efisien.

Gunakan grid spacing berbasis 4px:

| Token | Value | Usage |
| --- | --- | --- |
| `space-1` | 4px | Detail mikro, ikon status dan label. |
| `space-2` | 8px | Ikon ke teks, elemen yang sangat terkait. |
| `space-3` | 12px | Jarak internal compact, gap kontrol. |
| `space-4` | 16px | Padding compact, jarak antarkomponen. |
| `space-5` | 20px | Padding card standar. |
| `space-6` | 24px | Pemisah kelompok, card luas. |
| `space-8` | 32px | Jarak antarbagian utama. |
| `space-10` | 40px | Ruang pemisah besar bila dibutuhkan. |

- Default gap antar-card 16–20px; jarak label dengan angka 8–12px; jarak kelompok internal 16–24px.
- Jangan mengompresi semua informasi demi menghindari scroll. Jangan pula memperbesar card hanya untuk mengisi ruang kosong.
- Pada layar kecil, pertahankan keterbacaan, kurangi jumlah elemen yang berdampingan, dan prioritaskan touch target.
- Struktur halaman, jumlah kolom, posisi navigasi, dan prioritas informasi harus ditentukan berdasarkan kebutuhan produk baru, bukan screenshot.

## 6. Dials

Skala 1–3: 1 = rendah, 2 = sedang, 3 = tinggi. Dials adalah target desain, bukan hasil pengukuran empiris.

| Dial | Level | Definition |
| --- | --- | --- |
| **ENERGY** | **2/3** | Tenang dengan aksen jingga yang tegas dan sedikit kontras near-black. Bukan serba monokrom, bukan penuh warna. |
| **RHYTHM** | **2/3** | Ritme teratur dari spacing konsisten, variasi skala, dan kelompok permukaan. Tidak monoton, tidak acak. |
| **MOTION** | **1/3** | Motion minimal dan fungsional. Prioritaskan respons kontrol, bukan animasi dekoratif. |

### Motion specification

Screenshot statis tidak dapat membuktikan perilaku animasi asli; spesifikasi berikut adalah rekomendasi yang konsisten dengan karakter visualnya.

- Hover / focus / active: 100–150ms.
- Perubahan state komponen: 150–200ms.
- Popover / dialog: 180–240ms, fade atau translate 4px bila diperlukan.
- Meter / chart update: 200–300ms, hanya jika membantu memahami perubahan data.
- Easing default: `cubic-bezier(0.2, 0, 0, 1)`.
- Hindari bounce, parallax, stagger berlebihan, animasi angka berulang, dan animasi infinite dekoratif.
- Hormati `prefers-reduced-motion`; hilangkan perpindahan dan animasi nonesensial, pertahankan feedback state secara langsung.

## 7. Implementation tokens

```css
:root {
  color-scheme: light;
  --font-sans: 'Inter', sans-serif;
  --canvas: #F3F4F1;
  --surface: #FFFFFF;
  --surface-subtle: #F7F7F5;
  --border: #E8E9E5;
  --text-primary: #1C1C1C;
  --text-secondary: #62645F;
  --text-muted: #71736E;
  --accent: #C94318;
  --accent-bright: #EB5A2B;
  --accent-soft: #FCEDE7;
  --on-dark: #FFFFFF;
  --success: #23744B;
  --success-soft: #E9F5ED;
  --danger: #B8323D;
  --danger-soft: #FCEBED;
  --warning: #946000;
  --warning-soft: #FFF3DD;
  --neutral: #62645F;
  --neutral-soft: #F0F1EE;
  --radius-input: 12px;
  --radius-card-inner: 12px;
  --radius-card: 16px;
  --radius-pill: 999px;
  --space-1: 4px;
  --space-2: 8px;
  --space-3: 12px;
  --space-4: 16px;
  --space-5: 20px;
  --space-6: 24px;
  --space-8: 32px;
  --space-10: 40px;
  --shadow-overlay: 0 8px 24px rgba(28, 28, 28, 0.08);
  --duration-fast: 120ms;
  --duration-normal: 180ms;
  --duration-slow: 240ms;
  --ease-standard: cubic-bezier(0.2, 0, 0, 1);
  --metric-weight: 400;
}

.metric-value {
  font-family: var(--font-sans);
  font-weight: var(--metric-weight);
  font-variant-numeric: tabular-nums lining-nums;
  letter-spacing: -0.03em;
  line-height: 1.15;
}
```

## 8. Quality checklist

- [ ] Permukaan netral mendominasi; jingga digunakan selektif.
- [ ] Satu keluarga font, semua angka besar weight 400.
- [ ] Card lembut, pemisahan tonal, tanpa shadow berat.
- [ ] Chart akurat, ringkas, dan tidak bergantung pada warna saja.
- [ ] Tombol utama jelas, status interaksi lengkap, focus terlihat.
- [ ] Density medium, spacing konsisten, informasi tetap terbaca.
- [ ] Motion minimal, mendukung reduced motion.
- [ ] Layout dan konten dirancang dari kebutuhan produk sendiri, tidak menyalin referensi.

**Scope:** light mode. Screenshot memperlihatkan kontrol tema, tetapi tidak menyediakan tampilan dark mode yang dapat dianalisis. Palet dark mode perlu dirancang dan diuji secara terpisah bila dibutuhkan.
