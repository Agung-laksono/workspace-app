# Dokumentasi Aturan & Workflow Workspace

Dokumen ini menjelaskan aturan hak akses, alur perpindahan tugas (*workflow guard*), fitur berbagi tautan (*deep-link*), serta arsitektur teknisnya dari sisi **Pengguna (User)** maupun **Pengembang (Developer)**.

---

## Bagian 1 — Panduan Pengguna (User Guide)

### 1. Peran Pengguna (*Roles*)

Setiap workspace memiliki tingkatan peran yang menentukan apa yang bisa dilihat dan dilakukan:

| Peran | Ruang Lingkup | Hak Akses Utama |
| :--- | :--- | :--- |
| **Super Admin / Manager** | Global & semua workspace | Membuat/menghapus workspace, mengelola user & pengaturan sistem, serta memiliki akses penuh sebagai Admin di workspace. |
| **Admin / Leader** | Per workspace (termasuk Owner) | Mengelola kolom (buat, edit, grup, sembunyikan, WIP limit), membuat/menghapus tugas, mengelola anggota, OKR, KPI, analitik, serta memindahkan tugas lintas tahap. |
| **Member (Pelaksana)** | Per workspace | Hanya melihat dan berinteraksi dengan tugas yang ditugaskan kepadanya (pada kolom yang tidak disembunyikan). Tidak dapat mengubah OKR, KPI, atau pengaturan board. |
| **Pengawas (Observer)** | Per workspace | Mode lihat saja (*read-only*) untuk semua tugas di kolom publik. Tidak dapat mengedit, memindahkan, atau menghapus tugas. |

### 2. Tipe Kolom Kanban

Setiap kolom daun (*leaf column*) memiliki salah satu tipe berikut:

- **`normal`**: Tahap pengerjaan aktif (misalnya `To Do`, `Shooting`, `Editing`, `Siap Publish`). Member dapat memindahkan tugas miliknya secara bertahap di kolom ini.
- **`group`**: Kolom induk yang membungkus sub-kolom (misalnya `Produksi` berisi `Shooting` dan `Editing`). Tugas tidak dapat diletakkan langsung di kolom `group`, melainkan di sub-kolomnya.
- **`backlog`**: Tahap ide/antrean awal. Terkunci bagi Member (hanya Leader/Admin yang dapat memindahkan tugas masuk atau menarik keluar ke tahap aktif).
- **`review`**: Tahap peninjauan. Member dapat memajukan tugas ke `review` setelah checklist selesai, lalu tugas terkunci menunggu persetujuan Leader/Admin (*Approve → Done* atau *Minta Revisi*).
- **`done`**: Tahap selesai. Memindahkan tugas ke `done` otomatis mengisi `completed_at` dan memperbarui progres Key Result (OKR) terkait. Hanya Leader/Admin yang dapat memindahkan tugas ke sini.
- **`arsip`**: Kolom arsip tugas. Hanya dikelola oleh Leader/Admin.

### 3. Aturan Perpindahan Tugas (*Workflow Guard*)

Aturan ini berlaku seragam di **Drag & Drop papan Kanban**, menu **Pindah ke...** di kartu, maupun dropdown **Move to Column** di modal detail tugas:

1. **Alur Bertahap untuk Member (Anti-Loncat Kolom)**
   - Member hanya dapat memindahkan tugas miliknya ke **1 kolom bersebelahan** (`+1` tahap maju atau `-1` tahap mundur) sesuai urutan kolom di papan (kiri ke kanan, termasuk urutan sub-kolom di dalam grup).
   - Member **tidak dapat** melompati tahap (misalnya langsung dari kolom awal ke kolom akhir), tidak dapat masuk ke `backlog`, `done`, atau `arsip`, serta tidak dapat menggeser tugas yang sedang berada di `backlog`, `review`, `done`, atau `arsip`.
2. **Kolom & Grup Tersembunyi (`is_hidden`)**
   - Jika sebuah kolom atau grup induknya ditandai tersembunyi (`is_hidden = true`), maka seluruh sub-kolom di bawahnya tidak ditampilkan dan tidak dapat dijadikan tujuan pindah oleh Member.
3. **Pengaman Dependency (`Blocked`)**
   - Jika tugas masih memiliki relasi **Diblokir oleh** (*blocks*) tugas lain yang belum berstatus `Done`, Member **tidak dapat memindahkan tugas maju** ke tahap berikutnya. Pada dropdown, tahap berikutnya akan tampil nonaktif dengan label `Diblokir`.
4. **Syarat Checklist Sebelum `Review`**
   - Jika tugas memiliki subtask/checklist, Member **wajib menyelesaikan seluruh checklist** sebelum dapat memindahkan tugas ke kolom bertipe `review`. Pada dropdown, kolom `review` akan tampil nonaktif dengan label `Lengkapi checklist` hingga seluruh item selesai.
5. **Fleksibilitas & Konfirmasi untuk Leader / Admin**
   - Leader/Admin tetap dapat memindahkan tugas ke kolom mana pun secara fleksibel (termasuk *triage*, *bulk move*, atau persetujuan langsung).
   - Jika Leader/Admin memindahkan tugas ke kolom `done` lewat menu **Move to Column** atau **Pindah ke...** sementara tugas masih diblokir atau masih memiliki checklist yang belum selesai, sistem akan menampilkan dialog konfirmasi terlebih dahulu.
6. **Auto-Stop Timer & WIP Limit**
   - Ketika tugas dipindahkan ke kolom bertipe `review`, `done`, atau `arsip`, seluruh **timer yang masih berjalan** pada tugas tersebut otomatis dihentikan, dihitung durasinya (minimal 1 menit), dan dicatat di log aktivitas.
   - Jika kolom tujuan memiliki **WIP Limit** dan jumlah tugas melebihi batas, sistem menampilkan toast peringatan.

### 4. Berbagi Tautan Tugas (*Share & Deep-Link*)

Di header modal detail tugas, tombol **Share** menyediakan beberapa aksi cepat:
- **Salin Tautan Tugas**: menyalin URL langsung ke tugas terkait (`/workspaces/{workspace}?task={id}`).
- **Salin Judul & Tautan**: menyalin `[#id] Judul Tugas` beserta URL tugas (siap tempel ke chat).
- **Salin ID Tugas (`#id`)**: menyalin nomor ID tugas untuk referensi.
- **Bagikan via Perangkat...**: muncul otomatis pada browser/perangkat yang mendukung *Web Share API*.

Saat tautan `/workspaces/{workspace}?task={id}` dibuka (termasuk dari notifikasi), modal detail tugas akan langsung terbuka otomatis **hanya jika** tugas berada di workspace tersebut dan pengguna memiliki hak akses melihatnya.

---

## Bagian 2 — Panduan Pengembang (Developer Reference)

### 1. Sumber Kebenaran Tunggal (*Single Source of Truth*)

Seluruh logika urutan kolom, validasi perpindahan, opsi menu UI, dan auto-stop timer dipusatkan pada:
- **`app/Support/TaskWorkflowGuard.php`**

Konstanta kebijakan:
- `MEMBER_LOCKED_SOURCE_TYPES = ['backlog', 'review', 'done', 'arsip']`
- `MEMBER_RESTRICTED_TARGET_TYPES = ['backlog', 'done', 'arsip']`
- `TIMER_AUTO_STOP_TARGET_TYPES = ['review', 'done', 'arsip']`

### 2. Ringkasan API `TaskWorkflowGuard`

| Method | Fungsi |
| :--- | :--- |
| `orderedColumns(int $workspaceId, bool $includeHidden = false): array` | Mengambil kolom dalam urutan *depth-first* pohon papan (`position`, `id`). Jika `$includeHidden = false`, subtree dengan parent `is_hidden = true` dilewati seluruhnya. Menyertakan `has_children` dan `display_title` (mis. `Produksi / Editing`). |
| `orderedLeafColumns(int $workspaceId, bool $includeHidden = false): array` | Mengembalikan hanya kolom daun (*leaf columns*) dari `orderedColumns()`. |
| `extractLeafColumnsFromArray(array $columns, bool $includeHidden = false): array` | Mengekstrak leaf columns terurut dari array `$columns` yang sudah dimuat di komponen (menghindari query ulang saat rendering daftar kartu). |
| `hasIncompleteBlockers(Task\|array $task): bool` | Mengecek relasi `linkedFrom` dengan `relation_type === 'blocks'` yang `fromProject`-nya belum memiliki `completed_at` dan kolomnya bukan `done`. Mendukung flag `_has_incomplete_blockers` agar modal detail Member tetap menegakkan guard walau blocker berada di kolom tersembunyi. |
| `hasIncompleteSubtasks(Task\|array $task): bool` | Mengecek apakah ada subtask belum selesai (mendukung model Eloquent maupun array flat/nested `children`). |
| `evaluateMove(Task\|array $task, int $targetColumnId, User\|int $user, bool $isAdminOrLeader, bool $isObserver = false, bool $allowSameColumn = false, ?array $leafColumns = null): array` | Mengembalikan `['allowed' => bool, 'reason' => ?string, 'target_column' => ?array, 'warning_confirm' => ?string]`. Menegakkan seluruh aturan peran, bertahap (`abs($targetIndex - $currentIndex) === 1`), blocker, checklist ke `review`, dan `warning_confirm` untuk Admin/Leader. |
| `menuMoveOptions(...)` | Menghasilkan daftar opsi dropdown untuk UI berdasarkan `evaluateMove()`, sekaligus menandai langkah bersebelahan yang tertahan (`Diblokir` / `Lengkapi checklist`) agar UI tidak pernah berbeda dengan validasi server. |
| `stopActiveTimersIfEnteringLockedStage(Task $task, array $targetColumn, int $actorUserId): int` | Menghentikan semua `TaskTimeLog` dengan `end_time === null` saat masuk `review`/`done`/`arsip` dan mencatat `TaskActivity` (`action = 'update'`). |

### 3. Titik Integrasi Komponen

- **`resources/views/livewire/workspace/board-kanban.blade.php`**
  - `loadColumns()` menggunakan `TaskWorkflowGuard::orderedColumns(...)`.
  - `loadProjects()` memfilter `workspace_column_id` berdasarkan kolom yang lolos `loadColumns()` (otomatis menutup akses ke cucu dari grup tersembunyi).
  - `evaluateMoveForBoard()` / `canMoveTask()`, `reorder()`, dan `move()` menggunakan `TaskWorkflowGuard::evaluateMove()` serta `stopActiveTimersIfEnteringLockedStage()`.
  - `applyBulkMove()` (khusus Admin/Leader) memanggil `stopActiveTimersIfEnteringLockedStage()` dan menghitung ulang Key Result.
- **`resources/views/livewire/workspace/partials/kanban-column-content.blade.php`**
  - Dropdown **Pindah ke...** memakai `extractLeafColumnsFromArray()` dan `menuMoveOptions(..., includeCurrent: false)`.
- **`resources/views/livewire/workspace/task-detail-modal.blade.php`**
  - `openModal()` mengisi `$this->columns` melalui `TaskWorkflowGuard::orderedColumns(...)`.
  - `loadTask()` menyimpan `_has_incomplete_blockers` sebelum menyaring `linked_from` dari kolom tersembunyi untuk non-admin.
  - `updateProjectField('workspace_column_id', ...)` memvalidasi lewat `TaskWorkflowGuard::evaluateMove()`, menghentikan timer aktif, mengecek WIP limit, memperbarui `last_significant_update_at`, dan mencatat aktivitas.
  - `approveReviewTask()` dan `archiveTask()` memanggil `stopActiveTimersIfEnteringLockedStage()`.
  - Dropdown **Move to Column** memakai `extractLeafColumnsFromArray()` dan `menuMoveOptions(..., includeCurrent: true)`.

### 4. Arsitektur Deep-Link (`?task=<id>`)

- Pada `resources/views/livewire/workspace/task-detail-modal.blade.php`, properti `#[Url(as: 'task', except: null)] public ?int $urlTaskId = null;` disinkronkan oleh Livewire saat:
  - Komponen di-mount pada URL `/workspaces/{workspace}?task={id}` (bekerja baik pada halaman penuh maupun saat `board-kanban` di-lazy-load karena `BaseUrl` Livewire membaca `Referer` pada request lazy-mount).
  - Modal dibuka lewat `openModal()` (`$urlTaskId = $selectedProject['id']`) atau ditutup lewat `updatedShowProjectModal()` / `copyTask()` / `archiveTask()` / `softDeleteTask()` (`$urlTaskId = null`).
  - Navigasi history browser (`updatedUrlTaskId()`).
- Pada `mount()` dan `openModal()`, akses tetap divalidasi oleh `canAccessWorkspaceTask($task)` sehingga URL `?task=` lintas workspace, task terhapus, atau task yang tidak di-assign ke Member tetap ditolak dengan aman.
- Di sisi frontend, wrapper Alpine `x-init` memastikan `<dialog data-modal="task-detail">` terbuka saat `$wire.showProjectModal` bernilai `true` pada mount awal, dan wrapper menu Share di-key dengan `wire:key="task-share-{{ $shareTaskId }}"` agar metadata selalu mengikuti task aktif.

### 5. Panduan Modifikasi / Ekstensi

- **Mengubah aturan perpindahan Member (mis. mengizinkan loncat mundur > 1 kolom):**
  Ubah kondisi pada `TaskWorkflowGuard::evaluateMove()` (bagian `abs((int) $targetIndex - (int) $currentIndex) !== 1`) dan sesuaikan kondisi `isAdjacentStep` di `TaskWorkflowGuard::menuMoveOptions()`. Karena board dan modal memakai helper yang sama, perubahan otomatis berlaku di semua menu dan validasi server.
- **Menambah tipe kolom terkunci baru:**
  Perbarui konstanta `MEMBER_LOCKED_SOURCE_TYPES`, `MEMBER_RESTRICTED_TARGET_TYPES`, atau `TIMER_AUTO_STOP_TARGET_TYPES` di `TaskWorkflowGuard.php`, serta pastikan opsi tipe kolom tersebut tersedia di form edit kolom pada `board-kanban.blade.php`.
- **Catatan skema `TaskActivity`:**
  Kolom `task_activities.action` bersifat `NOT NULL` pada database. Setiap pembuatan `TaskActivity::create(...)` di service/komponen wajib menyertakan `'action'` (misalnya `'update'`).

### 6. Pengujian Terkait

Jalankan test suite untuk memverifikasi seluruh aturan workflow, izin peran, dan deep-link:

```bash
php artisan test --compact
```

Test terkait:
- `tests/Feature/TaskWorkflowGuardTest.php` — aturan bertahap Member, blokir parent tersembunyi, blocker dependency, syarat checklist sebelum `Review`, auto-stop timer, dan konfirmasi Leader.
- `tests/Feature/TaskShareDeepLinkTest.php` — pembukaan modal dari `?task=`, sinkronisasi URL buka/tutup, dan proteksi akses deep-link.
- `tests/Feature/RolePermissionSweepTest.php` — izin peran dan proteksi aksi per role.
