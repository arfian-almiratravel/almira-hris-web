---
description: Ambil task R1 berikutnya dari STATUS.md dan delegasikan
agent: orchestrator
---

Baca `STATUS.md`, `HANDOFF.md`, dan task di `tasks/`. Pilih satu task `ready`
yang dependensinya sudah accepted. Jika tidak ada, pilih task `planned` paling
awal yang dependensinya terpenuhi dan naikkan statusnya menjadi `ready`.

Sebelum delegasi:
1. Periksa blocker A03/A04/A06/A07/A08/A10 di `docs/01-decisions.md`.
2. Jika ada blocker, tulis pertanyaan spesifik di `HANDOFF.md` dan berhenti.
3. Jika tidak ada, tulis spec worker self-contained dan delegasikan ke agent
   yang tepat (`backend`, `blade-ui`, `qa`, atau `reviewer`).

Jangan mengerjakan kode sendiri. Laporkan task, worker, acceptance, dan bukti
yang diminta.
