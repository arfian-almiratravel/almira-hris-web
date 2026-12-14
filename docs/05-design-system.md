# 05 — Design System untuk R1

Sumber: `docs/reference/DESIGN_SYSTEM.md` dan `docs/reference/UI-SPEC.md`.
Dokumen ini merangkum penerapan; jika konflik, design system asli menang.

## 1. Prinsip

Warm minimalism, quiet confidence, data first. Permukaan netral dominan, aksen
burnt orange selektif, near-black untuk aksi utama, soft geometry, motion minimal.

## 2. Token wajib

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
```

- Inter satu-satunya font; angka besar weight 400; `tabular-nums lining-nums`
  untuk angka finansial/tabel.
- Light mode saja. Dark mode belum dirancang.
- Kontras target WCAG AA: 4.5:1 teks normal, 3:1 teks besar/border bermakna.
- Status memakai label/ikon, bukan warna saja.

## 3. Komponen R1

| Komponen | Perilaku |
|---|---|
| AppShell | Tenant/account context, grouped nav, active route, permission-aware item |
| DataTable | Server pagination/filter/sort, stable row ID, loading/empty/error, keyboard |
| FilterBar | URL state tanpa PII, reset, date range/timezone, debounce, filter count |
| FormField | Label/help/required/error terasosiasi; inline + summary; server authoritative |
| Wizard | Progress, draft, back mempertahankan state, review sebelum commit |
| StatusBadge | Label + ikon/warna; enum domain, bukan string bebas |
| AttachmentPicker | Count/size/type feedback, progress/retry, quarantine, removal draft |
| ApprovalTimeline | Step/actor/decision/time/reason; delegated actor; scope visibility |
| JobStatus | Queued/running/success/failure, correlation ID, retry permission |
| ConfirmDialog | Aksi/resource/count spesifik, focus trap, cancel aman, double-submit guard |
| EmptyState / ErrorState | Pesan jelas, aksi pemulihan, tidak menyembunyikan error server |

## 4. Aturan halaman

- Card putih radius 16, padding 20–24, border halus, tanpa shadow default.
- Button primary near-black pill; secondary soft neutral; accent selektif.
- Input tinggi 36–40, radius 10–12, focus ring jelas.
- Tabel header `--surface-subtle`, row 44–48, separator tipis, tanpa zebra
  kontras tinggi.
- Form: label terasosiasi, error inline, ringkasan error, fokus kembali setelah
  modal, pertahankan input saat validasi gagal.
- Loading skeleton untuk tabel; empty state dengan aksi; error state dengan retry.
- Responsive desktop/tablet; browser ponsel tetap kanal web, bukan mobile app.

## 5. Aksesibilitas

- Keyboard navigation untuk tabel, filter, dialog; focus-visible 2px offset 2px.
- `aria-describedby` untuk help/error; `aria-live` untuk status submit.
- Target sentuh minimal 44–48px; text scaling; reduced motion.
- Jangan menghapus outline; jangan mengandalkan warna untuk status.
- Uji kontras pasangan aktual, termasuk hover/selected/disabled/focus.

## 6. Larangan

- Menyalin layout, logo, ikon, teks, atau angka dari screenshot Talenta.
- Menambah dark mode, gradien dekoratif, shadow tebal, atau font kedua.
- Menghitung saldo/eligibility di UI.
- Menyembunyikan tombol sebagai pengganti Policy server.
