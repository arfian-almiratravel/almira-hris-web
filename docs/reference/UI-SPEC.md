# Katalog layar dan spesifikasi UI

## Dasar bukti
`evidence/observations.md` berisi E01–E50. `evidence/screenshot-manifest.json` menghubungkan S001–S064 ke requested route dan SHA-256 file. Route pada manifest direkonstruksi dari urutan batch, bukan hasil pembacaan URL pada setiap PNG. Redirect dan state final harus diverifikasi dari inventaris JSON atau visual. Screenshot tidak membuktikan bahwa semua kolom, isi halaman panjang, dialog dan subtab sudah tercakup.

## Kelompok tangkapan
| Screenshot | Modul | Ledger |
|---|---|---|
| S001–S006 | Directory, manpower, new joiner, onboarding, offboarding, reprimand | E02–E07 |
| S007–S015 | Time off, attendance, overtime, calendar, scheduler, time reports, on call, reimbursement, loan | E08–E16 |
| S016–S026 | Payroll dan productivity | E17–E27 |
| S027–S037 | Company, assets, announcement, activity, queue, notification, files, report builder, integrations, company info, add employee | E28–E38 |
| S038–S049 | Time off policy, overtime/attendance/cutoff/approval/role/custom field/finance/component settings, leave form, report form, asset form | E39–E50, urutan detail pada manifest |
| S050–S064 | Recapture directory/offboarding/reprimand, profile, approval/delegation/job/grade/group/holiday/payslip/taxslip/prorate/absence settings | Bukti tambahan; belum seluruhnya ditranskripsi |
| S065–S068 | Personal data bagian bawah, form cuti, report builder bagian bawah, form aset | E38,E48,E49,E50; tidak submit |

## Pola visual teramati
Campuran shell legacy aksen merah dan halaman baru aksen biru. Tabel dominan, tabs dan toolbar filter/search, tombol create/import/export, pagination, empty state, introduction screens dan overlay onboarding. Screenshot merupakan referensi internal; warna persis, font token, spacing dan breakpoint belum diukur. Tidak ada klaim pixel-perfect.

## Acuan visual aktif — 10 Desember 2026
[DESIGN_SYSTEM.md](DESIGN_SYSTEM.md) menjadi sumber token dan gaya visual untuk kedua kanal. Gunakan referensi Talenta untuk memahami alur/domain, bukan untuk menyalin merek, aset atau layout. Jika gaya visual lama bertentangan, gunakan design system; aturan bisnis dan kebutuhan aksesibilitas PRD tetap berlaku. Salinan lampiran dipertahankan utuh.

- Website: CSS variables dan komponen Blade reusable untuk button, field, badge, card, tabel, dialog dan navigasi.
- Flutter: petakan warna ke ColorScheme/ThemeExtension, Inter dan angka tabular ke TextTheme/text styles, serta spacing/radius/duration ke token Dart. Gunakan logical pixels dan dukung text scaling; jangan menyalin susunan desktop ke layar ponsel.
- Mobile memakai target sentuh minimal 48 logical pixels, safe area, pembaca layar dan reduced motion platform. Web menjaga focus-visible, keyboard navigation dan reduced motion browser.
- Light mode adalah lingkup awal. Dark mode, library CSS, paket ikon/chart, aset font dan versinya belum dipilih/dipasang.
- Verifikasi font Inter beserta lisensinya saat pengadaan aset. Uji kontras pasangan aktual, terutama input border, selected, disabled dan focus; warna token bukan jaminan lolos WCAG. Status harus memiliki label/ikon, chart memiliki alternatif data yang dapat diakses.
- Gerbang visual: checklist DESIGN_SYSTEM, halaman contoh dashboard/list/form/detail/persetujuan/slip, viewport responsif dan perangkat Android/iOS, serta state loading/empty/error/success/disabled. Semua belum diuji pada frontend baru.

## Implementasi kanal
Web memakai Laravel Blade; mobile Flutter Android/iOS. Menu/tombol mengikuti permission Spatie, tetapi Policies tetap memeriksa aksi pada backend Laravel bersama. Session/CSRF untuk web, Sanctum token untuk mobile. Navigasi mobile, offline dan uji perangkat belum dirinci; screenshot desktop bukan spesifikasi mobile. Lihat [keputusan stack](technical/10-approved-stack.md).

## Komponen rekonstruksi — PROPOSED
| Komponen | Kontrak perilaku |
|---|---|
| AppShell | Tenant/account context, grouped navigation, active route, permission-aware items |
| DataTable | Server pagination/filter/sort; stable row ID; loading skeleton; empty/error state; keyboard navigation; field masking |
| FilterBar | URL state yang tidak mengandung PII; reset; date-range/timezone; debounce search; filter count |
| FormField | Label/help/required/error terasosiasi; inline error + summary; validasi server authoritative |
| Wizard | Progress dan title; draft model; back mempertahankan state; final review sebelum commit |
| StatusBadge | Label + icon/warna; enum domain, bukan string bebas |
| AttachmentPicker | Count/size/type feedback; progress/retry; quarantine state; removal draft |
| ApprovalTimeline | Step/actor/decision/time/reason; delegated actor; scope-based visibility |
| JobStatus | Queued/running/success/failure, correlation ID, retry permission |
| ConfirmDialog | Specific action/resource/count; focus trap; safe cancellation; double-submit guard |
| MoneyField | Decimal precision/currency; tampilan lokal; nilai API tanpa separator display |

## Journey yang perlu direplikasi
**HR onboarding:** Employees → Directory → Add employee → Personal → Employment → Payroll → Invite. Bukti interaksi baru first step; tiga step selanjutnya perlu sandbox.

**Cuti ESS:** Time → Time off → Request → employee/policy/date/type/reason/attachment/delegate → submit → status → approval history. Form teramati; transisi submit belum dijalankan.

**Payroll admin:** Payroll processing → Set up period/selection → Review → Summary. Saat capture ada checklist pendahuluan; hasil review/summary belum teramati.

**Report:** Company → Report builder → form → type/category/field/filter/order/output/schedule. Save, generation dan download belum dijalankan.

## Matriks state yang harus diuji saat implementasi
Setiap list: populated, empty, filtered-empty, loading, network error, denied, pagination terakhir. Setiap form: valid, missing required, boundary length, invalid attachment, stale version, server failure, retry. Setiap approval: pending, approved, rejected, cancellation, delegate expired, no eligible approver. Setiap payroll: draft, calculating, failed, reviewed, locked, published, corrected. Ini checklist QA usulan, bukan daftar state yang semuanya terlihat pada target.

## Rencana pengambilan bukti lanjutan
Utamakan bagian bawah halaman panjang, horizontal columns directory, dialog create/edit dalam sandbox, seluruh tabs settings, profile personal/employment/payroll, approval builder, payroll review/summary dan report output. Ambil desktop serta mobile. Catat route final, viewport, scroll offset, timestamp, role dan status untuk setiap capture; hindari screenshot spinner sebagai bukti layar final.
