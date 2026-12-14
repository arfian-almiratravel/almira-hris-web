# Keterlacakan kebutuhan → bukti → desain → QA

Referensi E adalah `evidence/observations.md`; QA adalah `technical/07-quality-acceptance.md`. Seluruh QA aplikasi masih NOT RUN. Kesesuaian tabel ini berarti ada hubungan rancangan, bukan fitur sudah diimplementasikan.

| BRD | PRD | Bukti UI | Desain utama | QA |
|---|---|---|---|---|
| B01 master karyawan | P02–P04 | E02,E38,E49 | data-model employee/org; domain-extension personal/employment | QA04–QA06 |
| B02 time management | P05–P07,P09 | E08–E14,E39–E41,E48 | attendance_event, leave_policy/account/request/ledger | QA07–QA11,QA13–QA14 |
| B03 approval | P08 | E43 | approval_step, security scope, transaction flow | QA11–QA12 |
| B04 payroll | P12–P14 | E17–E24,E42,E47 | payroll_run/item/component, snapshots, DFD L2 | QA15–QA19 |
| B05 finance | P10–P11 | E15–E16,E46 | domain-extension reimbursement/loan; SQL/API tambahan pending | QA33 |
| B06 reporting | P14,P18–P19 | E24,E31–E35,E49 | report_job/outbox/audit; report builder extension | QA20–QA24 |
| B07 access | P01,P08,P18 | E43–E44 | Sanctum/session, Spatie/Policies, tenant scope MySQL | QA01–QA03,QA28,QA32; S03–S04 |
| B08 lifecycle/assets | P15–P17 | E03–E07,E25–E30,E34,E50 | domain-extension lifecycle/assets/productivity | QA33 |
| Operasional lintas kebutuhan | NFR | Tidak terukur dari UI | deploy-runbook, backup, observability | QA25–QA31 |

## Kriteria kelengkapan paket berikutnya
Setiap P-ID harus mempunyai owner, keputusan bisnis, UI states, schema/migration, API operation, authorization rule, event/audit, happy-path dan negative test, serta bukti UAT. Saat ini hanya domain inti mempunyai DDL dan sebagian API. Katalog ekstensi tidak menggantikan spesifikasi implementasi detail.

## Perbedaan ambang performa
PRD mengusulkan end-to-end list p95 ≤2 detik. QA31/runbook teknis mengusulkan API interactive p95 <500 ms. Ukur keduanya terpisah dengan jaringan/client/DB fixture yang dinyatakan; target belum dibenchmark.
