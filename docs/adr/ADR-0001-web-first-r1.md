# ADR-0001 — Web first, scope R1

- Status: accepted
- Tanggal: 2026-12-11
- Konteks: Paket analisis menyediakan R0–R3. Pengguna ingin mengerjakan web
  terlebih dahulu dan menyetujui R1 (fondasi + karyawan + absensi + cuti +
  approval), tanpa payroll/mobile.
- Keputusan: Bangun aplikasi Laravel Blade/MySQL untuk R1. Tunda payroll,
  mobile Flutter, reimbursement, pinjaman, aset, lifecycle, produktivitas,
  report builder, dan integrasi.
- Konsekuensi: Fokus test pada tenant/authorization/idempotency/approval/absensi.
  API `/api/v1` dan Sanctum ditunda; application service tetap dirancang agar
  bisa dipakai bersama nanti. Payroll tidak boleh diklaim tersedia.
- Alternatif: seluruh web termasuk payroll (ditolak: A05 dan formula legal
  belum disahkan); mobile first (ditolak: pengguna memilih web).
