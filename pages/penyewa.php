<?php
// Hanya boleh dimuat lewat dashboard.php / portal.php / search.php
if (!defined('FS_APP')) { http_response_code(403); exit('Akses langsung tidak diizinkan.'); }
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/flash.php';
require_once __DIR__ . '/../includes/tarif.php';

$today = date('Y-m-d');
$rows  = [];
$tarif = array_fill_keys(TARIF_UTILITAS_KUNCI, 0);
$dbError = false;

if ($pdo) {
    // Siapkan kolom & tarif awal bila migrasi tarif belum dijalankan (mis. di server live).
    // Dipisah agar kegagalan di sini tidak menghalangi daftar penyewa tampil.
    try {
        tarif_ensure_schema($pdo);
        $tarif = get_tarif_utilitas($pdo);
    } catch (PDOException $e) {
        error_log('[penyewa] tarif: ' . $e->getMessage());
    }
    try {
        $stmt = $pdo->query("
            SELECT p.*,
                   k.id AS kontrak_id, k.nomor AS kontrak_nomor, k.harga_sewa, k.tanggal_selesai, k.status AS status_kontrak,
                   u.kode AS kode_unit, u.nama AS nama_unit, ku.nama AS kategori,
                   t.status AS status_tagihan, t.tanggal_jatuh_tempo, t.nominal
            FROM penyewa p
            LEFT JOIN kontrak k       ON k.penyewa_id = p.id AND k.status = 'Aktif'
            LEFT JOIN units u         ON u.id = k.unit_id
            LEFT JOIN kategori_unit ku ON ku.id = u.kategori_id
            LEFT JOIN tagihan t       ON t.kontrak_id = k.id
                                      AND t.periode_bulan = MONTH(CURDATE())
                                      AND t.periode_tahun  = YEAR(CURDATE())
            ORDER BY p.nama ASC
        ");
        $rows = $stmt->fetchAll();
    } catch (PDOException $e) {
        $dbError = true;
    }
} else {
    $dbError = true;
}

$lunas     = array_filter($rows, fn($p) => $p['status_tagihan'] === 'Lunas');
$menunggu  = array_filter($rows, fn($p) => $p['status_tagihan'] === 'Menunggu');
$terlambat = array_filter($rows, fn($p) => $p['status_tagihan'] === 'Terlambat' || (!empty($p['tanggal_jatuh_tempo']) && $p['tanggal_jatuh_tempo'] < $today && $p['status_tagihan'] !== 'Lunas'));
?>

<!-- Header -->
<div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-8">
  <div>
    <div class="flex items-center gap-2 mb-1">
      <a href="dashboard.php" class="text-white/30 hover:text-white/60 text-xs font-semibold">Dashboard</a>
      <span class="text-white/20 text-xs">›</span>
      <span class="text-white/60 text-xs font-semibold">Data Penyewa</span>
    </div>
    <h1 class="text-2xl font-extrabold text-white">Direktori Penyewa</h1>
    <p class="text-white/35 text-sm mt-0.5"><?= count($rows) ?> penyewa terdaftar</p>
  </div>
  <div class="flex items-center gap-3">
    <button onclick="openPenyewaModal()" class="flex items-center gap-2 bg-emerald-600/15 hover:bg-emerald-600/25 border border-emerald-500/25 text-emerald-400 px-4 py-2.5 rounded-xl text-xs font-bold transition-all">
      <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
      Tambah Penyewa
    </button>
    <!-- Export Dropdown -->
    <div class="relative" id="exportDropdown">
      <button onclick="toggleExportMenu()" class="flex items-center gap-2 bg-indigo-600/15 hover:bg-indigo-600/25 border border-indigo-500/25 text-indigo-400 px-4 py-2.5 rounded-xl text-xs font-bold transition-all">
        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
        Export Data
        <svg class="w-3 h-3 ml-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
      </button>
      <div id="exportMenu" class="hidden absolute right-0 mt-2 w-52 notif-dropdown z-50">
        <p class="text-[9px] font-black uppercase tracking-widest text-white/30 mb-3">Pilih Format Export</p>
        <div class="space-y-1.5">
          <a href="export/penyewa.php?format=excel" target="_blank" class="flex items-center gap-3 px-3 py-2.5 rounded-xl hover:bg-white/8 transition-colors text-sm font-semibold text-white/70 hover:text-white">
            <div class="w-8 h-8 rounded-lg bg-emerald-500/15 flex items-center justify-center flex-shrink-0">
              <svg class="w-4 h-4 text-emerald-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 17v-2m3 2v-4m3 4v-6m2 10H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
            </div>
            <div><p class="text-xs font-bold">Export Excel</p><p class="text-[10px] text-white/30">Format .xls (Microsoft Excel)</p></div>
          </a>
          <a href="export/penyewa.php?format=csv" target="_blank" class="flex items-center gap-3 px-3 py-2.5 rounded-xl hover:bg-white/8 transition-colors text-sm font-semibold text-white/70 hover:text-white">
            <div class="w-8 h-8 rounded-lg bg-sky-500/15 flex items-center justify-center flex-shrink-0">
              <svg class="w-4 h-4 text-sky-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
            </div>
            <div><p class="text-xs font-bold">Export CSV</p><p class="text-[10px] text-white/30">Format .csv (universal)</p></div>
          </a>
          <div class="my-2 border-t border-white/8"></div>
          <a href="export/penyewa.php?format=print" target="_blank" class="flex items-center gap-3 px-3 py-2.5 rounded-xl hover:bg-white/8 transition-colors text-sm font-semibold text-white/70 hover:text-white">
            <div class="w-8 h-8 rounded-lg bg-violet-500/15 flex items-center justify-center flex-shrink-0">
              <svg class="w-4 h-4 text-violet-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
            </div>
            <div><p class="text-xs font-bold">Cetak / PDF</p><p class="text-[10px] text-white/30">Buka halaman cetak</p></div>
          </a>
        </div>
      </div>
    </div>
  </div>

  <script>
  function toggleExportMenu() {
    document.getElementById('exportMenu').classList.toggle('hidden');
  }
  document.addEventListener('click', function(e) {
    if (!e.target.closest('#exportDropdown')) {
      document.getElementById('exportMenu').classList.add('hidden');
    }
  });
  </script>
</div>

<?php if ($dbError): ?>
  <div class="mb-6 bg-red-500/10 border border-red-500/30 rounded-2xl px-5 py-4 text-sm text-red-400 font-semibold">
    Koneksi database gagal. Pastikan MySQL aktif di XAMPP untuk mengelola data penyewa.
  </div>
<?php endif; ?>

<!-- Ringkasan tagihan bulan ini -->
<section class="kpi-grid kpi-3 panel mb-6" aria-label="Ringkasan tagihan penyewa">
  <div class="kpi">
    <p class="kpi-label">Lunas</p>
    <p class="kpi-value <?= count($lunas) > 0 ? 'is-ok' : '' ?>"><?= count($lunas) ?></p>
    <p class="kpi-note">Tagihan bulan ini sudah dibayar</p>
  </div>
  <div class="kpi">
    <p class="kpi-label">Menunggu</p>
    <p class="kpi-value <?= count($menunggu) > 0 ? 'is-warn' : '' ?>"><?= count($menunggu) ?></p>
    <p class="kpi-note">Belum dibayar, belum jatuh tempo</p>
  </div>
  <div class="kpi">
    <p class="kpi-label">Terlambat</p>
    <p class="kpi-value <?= count($terlambat) > 0 ? 'is-danger' : '' ?>"><?= count($terlambat) ?></p>
    <p class="kpi-note"><?= count($terlambat) > 0 ? 'Lewat jatuh tempo' : 'Semua tepat waktu' ?></p>
  </div>
</section>

<!-- Search & Filter -->
<div class="flex flex-col sm:flex-row gap-3 mb-5">
  <div class="flex-1 flex items-center gap-2 glass border border-white/10 rounded-xl px-4 py-2.5">
    <svg class="w-4 h-4 text-white/30 flex-shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
    <input type="text" id="searchInput" placeholder="Cari nama, unit, atau status…"
           class="bg-transparent text-sm text-white placeholder-white/25 outline-none flex-1"/>
  </div>
  <div class="flex flex-wrap gap-2">
    <button onclick="filterTable('all')"       data-filter="all"       class="filter-btn active px-4 py-2 rounded-xl text-xs font-bold transition-all">Semua</button>
    <button onclick="filterTable('Lunas')"     data-filter="Lunas"     class="filter-btn px-4 py-2 rounded-xl text-xs font-bold transition-all">Lunas</button>
    <button onclick="filterTable('Menunggu')"  data-filter="Menunggu"  class="filter-btn px-4 py-2 rounded-xl text-xs font-bold transition-all">Menunggu</button>
    <button onclick="filterTable('Terlambat')" data-filter="Terlambat" class="filter-btn px-4 py-2 rounded-xl text-xs font-bold transition-all">Terlambat</button>
  </div>
</div>

<!-- Table -->
<div class="glass rounded-3xl overflow-hidden">
  <div class="overflow-x-auto">
  <table class="data-table">
    <thead>
      <tr>
        <th class="text-left">Nama Penyewa</th>
        <th class="text-left">Kontak</th>
        <th class="text-left">Unit</th>
        <th class="text-center">Status Tagihan</th>
        <th class="text-left">Jatuh Tempo</th>
        <th class="text-center">Aksi</th>
      </tr>
    </thead>
    <tbody>
      <?php if (empty($rows)): ?>
        <tr><td colspan="6" class="text-center text-white/30 py-8 text-sm">Belum ada data penyewa. Klik "Tambah Penyewa" untuk mulai mengisi.</td></tr>
      <?php endif; ?>
      <?php foreach ($rows as $p):
        $isOverdue = (!empty($p['tanggal_jatuh_tempo']) && $p['tanggal_jatuh_tempo'] < $today && $p['status_tagihan'] !== 'Lunas');
        $displayStatus = $isOverdue ? 'Terlambat' : ($p['status_tagihan'] ?? 'Belum Ada Tagihan');
        $badgeClass = match($displayStatus) {
          'Lunas'     => 'badge-green',
          'Menunggu'  => 'badge-yellow',
          'Terlambat' => 'badge-red',
          default     => 'badge-indigo',
        };
      ?>
        <tr class="table-row" data-status="<?= htmlspecialchars($displayStatus) ?>">
          <td>
            <div class="flex items-center gap-3">
              <div class="w-8 h-8 rounded-xl bg-indigo-500/20 flex items-center justify-center text-xs font-black text-indigo-400 flex-shrink-0">
                <?= strtoupper(substr($p['nama'], 0, 1)) ?>
              </div>
              <div>
                <span class="font-bold text-white block"><?= htmlspecialchars($p['nama']) ?></span>
                <span class="text-[10px] text-white/30"><?= htmlspecialchars($p['jenis']) ?></span>
              </div>
            </div>
          </td>
          <td class="text-xs text-white/60">
            <?= htmlspecialchars($p['telepon']) ?><br>
            <span class="text-white/30"><?= htmlspecialchars($p['email'] ?: '-') ?></span>
          </td>
          <td class="font-mono text-xs text-white/60">
            <?= $p['kode_unit'] ? htmlspecialchars($p['kode_unit'] . ' – ' . $p['nama_unit']) : '<span class="text-white/25 font-sans">Belum ada unit</span>' ?>
          </td>
          <td class="text-center">
            <span class="badge <?= $badgeClass ?>"><?= htmlspecialchars($displayStatus) ?></span>
          </td>
          <td class="<?= $isOverdue ? 'text-red-400 font-bold' : 'text-white/50' ?> text-xs">
            <?= htmlspecialchars($p['tanggal_jatuh_tempo'] ?? '-') ?>
          </td>
          <td class="text-center">
            <div class="flex items-center justify-center gap-2">
              <a href="penyewa_detail.php?id=<?= (int)$p['id'] ?>" target="_blank" class="text-sky-400 hover:text-sky-300 text-xs font-bold transition-colors">Detail</a>
              <?php if ($p['kontrak_id']): ?>
                <button onclick='openTagihanModal(<?= json_encode([
                  "kontrak_id" => $p["kontrak_id"], "nama" => $p["nama"], "kode_unit" => $p["kode_unit"],
                  "nama_unit" => $p["nama_unit"], "kategori" => $p["kategori"], "harga_sewa" => $p["harga_sewa"],
                ], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'
                        class="text-amber-400 hover:text-amber-300 text-xs font-bold transition-colors">Kirim Tagihan</button>
              <?php endif; ?>
              <button onclick="openPenyewaModal(<?= (int)$p['id'] ?>)" class="text-indigo-400 hover:text-indigo-300 text-xs font-bold transition-colors">Edit</button>
              <form method="POST" action="penyewa_delete.php" onsubmit="return confirm('Hapus data penyewa &quot;<?= htmlspecialchars(addslashes($p['nama'])) ?>&quot;? Kontrak, tagihan, dan pembayaran terkait juga akan terhapus.');" class="inline">
                <input type="hidden" name="id" value="<?= (int)$p['id'] ?>"/>
                <button type="submit" class="text-red-400 hover:text-red-300 text-xs font-bold transition-colors">Hapus</button>
              </form>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</div>

<!-- Modal Tambah / Edit Penyewa -->
<div id="penyewaModal" class="hidden fixed inset-0 z-50 items-center justify-center p-4" style="background:rgba(0,0,0,0.7);backdrop-filter:blur(6px);">
  <div class="glass-strong rounded-3xl p-8 w-full max-w-2xl fade-up" style="max-height:90vh;overflow-y:auto;">
    <div class="flex items-center justify-between mb-6">
      <h3 class="text-lg font-extrabold text-white" id="penyewaModalTitle">Tambah Penyewa</h3>
      <button type="button" onclick="closePenyewaModal()" class="w-8 h-8 rounded-xl bg-white/10 hover:bg-white/20 flex items-center justify-center text-white/60 transition-all">✕</button>
    </div>

    <form method="POST" action="penyewa_save.php" class="space-y-4">
      <input type="hidden" name="id" id="f_id" value=""/>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5">Nama / Badan Usaha <span class="text-red-400">*</span></label>
          <input type="text" name="nama" id="f_nama" required class="login-input" style="font-size:13px"/>
        </div>
        <div>
          <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5">Jenis</label>
          <select name="jenis" id="f_jenis" class="login-input" style="font-size:13px">
            <option value="Perorangan">Perorangan</option>
            <option value="CV">CV</option>
            <option value="PT">PT</option>
            <option value="UD">UD</option>
            <option value="Lainnya">Lainnya</option>
          </select>
        </div>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5">NIK / NIB</label>
          <input type="text" name="nik_nib" id="f_nik_nib" class="login-input" style="font-size:13px"/>
        </div>
        <div>
          <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5">NPWP</label>
          <input type="text" name="npwp" id="f_npwp" class="login-input" style="font-size:13px"/>
        </div>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5">Nama Penanggung Jawab</label>
          <input type="text" name="nama_penanggung_jawab" id="f_pj_nama" class="login-input" style="font-size:13px"/>
        </div>
        <div>
          <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5">Jabatan Penanggung Jawab</label>
          <input type="text" name="jabatan_penanggung_jawab" id="f_pj_jabatan" class="login-input" style="font-size:13px"/>
        </div>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5">Telepon <span class="text-red-400">*</span></label>
          <input type="tel" name="telepon" id="f_telepon" required class="login-input" style="font-size:13px"/>
        </div>
        <div>
          <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5">Email</label>
          <input type="email" name="email" id="f_email" class="login-input" style="font-size:13px"/>
        </div>
      </div>

      <div>
        <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5">Alamat</label>
        <textarea name="alamat" id="f_alamat" rows="2" class="login-input resize-none" style="height:auto;font-size:13px"></textarea>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div>
          <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5">Kota</label>
          <input type="text" name="kota" id="f_kota" class="login-input" style="font-size:13px"/>
        </div>
        <div>
          <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5">Provinsi</label>
          <input type="text" name="provinsi" id="f_provinsi" class="login-input" style="font-size:13px"/>
        </div>
        <div>
          <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5">Kode Pos</label>
          <input type="text" name="kode_pos" id="f_kode_pos" class="login-input" style="font-size:13px"/>
        </div>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <div>
          <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5">Kontak Darurat — Nama</label>
          <input type="text" name="kontak_darurat_nama" id="f_kd_nama" class="login-input" style="font-size:13px"/>
        </div>
        <div>
          <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5">Kontak Darurat — Telepon</label>
          <input type="tel" name="kontak_darurat_telepon" id="f_kd_telepon" class="login-input" style="font-size:13px"/>
        </div>
      </div>

      <div>
        <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5">Catatan</label>
        <textarea name="catatan" id="f_catatan" rows="2" class="login-input resize-none" style="height:auto;font-size:13px"></textarea>
      </div>

      <div class="flex gap-3 pt-2">
        <button type="button" onclick="closePenyewaModal()" class="flex-1 bg-white/5 border border-white/10 hover:bg-white/10 text-white/60 font-bold text-sm py-3 rounded-xl transition-all">Batal</button>
        <button type="submit" class="flex-1 login-btn py-3" style="font-size:12px;">Simpan</button>
      </div>
    </form>
  </div>
</div>

<style>
.filter-btn { background:rgba(255,255,255,0.05); color:rgba(255,255,255,0.4); border:1px solid rgba(255,255,255,0.08); }
.filter-btn:hover { background:rgba(255,255,255,0.09); color:rgba(255,255,255,0.7); }
.filter-btn.active { background:rgba(99,102,241,0.2); color:#a5b4fc; border-color:rgba(99,102,241,0.35); }
</style>

<script>
const penyewaData = <?= json_encode(array_reduce($rows, function ($carry, $p) {
    $carry[$p['id']] = [
        'nama' => $p['nama'], 'jenis' => $p['jenis'], 'nik_nib' => $p['nik_nib'], 'npwp' => $p['npwp'],
        'nama_penanggung_jawab' => $p['nama_penanggung_jawab'], 'jabatan_penanggung_jawab' => $p['jabatan_penanggung_jawab'],
        'telepon' => $p['telepon'], 'email' => $p['email'], 'alamat' => $p['alamat'],
        'kota' => $p['kota'], 'provinsi' => $p['provinsi'], 'kode_pos' => $p['kode_pos'],
        'kontak_darurat_nama' => $p['kontak_darurat_nama'], 'kontak_darurat_telepon' => $p['kontak_darurat_telepon'],
        'catatan' => $p['catatan'],
    ];
    return $carry;
}, []), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS) ?>;

function openPenyewaModal(id) {
  const modal = document.getElementById('penyewaModal');
  const form  = modal.querySelector('form');
  form.reset();
  if (id && penyewaData[id]) {
    document.getElementById('penyewaModalTitle').textContent = 'Edit Penyewa';
    document.getElementById('f_id').value = id;
    const d = penyewaData[id];
    document.getElementById('f_nama').value        = d.nama || '';
    document.getElementById('f_jenis').value       = d.jenis || 'Perorangan';
    document.getElementById('f_nik_nib').value     = d.nik_nib || '';
    document.getElementById('f_npwp').value        = d.npwp || '';
    document.getElementById('f_pj_nama').value     = d.nama_penanggung_jawab || '';
    document.getElementById('f_pj_jabatan').value  = d.jabatan_penanggung_jawab || '';
    document.getElementById('f_telepon').value     = d.telepon || '';
    document.getElementById('f_email').value       = d.email || '';
    document.getElementById('f_alamat').value      = d.alamat || '';
    document.getElementById('f_kota').value        = d.kota || '';
    document.getElementById('f_provinsi').value    = d.provinsi || '';
    document.getElementById('f_kode_pos').value    = d.kode_pos || '';
    document.getElementById('f_kd_nama').value     = d.kontak_darurat_nama || '';
    document.getElementById('f_kd_telepon').value  = d.kontak_darurat_telepon || '';
    document.getElementById('f_catatan').value     = d.catatan || '';
  } else {
    document.getElementById('penyewaModalTitle').textContent = 'Tambah Penyewa';
    document.getElementById('f_id').value = '';
  }
  modal.classList.remove('hidden');
  modal.classList.add('flex');
}
function closePenyewaModal() {
  const modal = document.getElementById('penyewaModal');
  modal.classList.add('hidden');
  modal.classList.remove('flex');
}

/* ===== Modal Kirim Tagihan ===== */
function formatRupiah(n) {
  return 'Rp ' + (n || 0).toLocaleString('id-ID');
}
// Tarif utilitas yang berlaku (dari tabel pengaturan). Server menghitung ulang saat menyimpan.
const TARIF = <?= json_encode($tarif) ?>;

// Pemakaian → seperseratus satuan (sama dengan parse_pemakaian() di includes/tarif.php).
// null = tidak valid, 0 = kosong/nol.
function parsePemakaian(str) {
  const v = String(str || '').trim().replace(',', '.');
  if (v === '') return 0;
  if (!/^\d{1,8}(\.\d{1,2})?$/.test(v)) return null;
  const [bulat, desimal = ''] = v.split('.');
  return parseInt(bulat, 10) * 100 + parseInt((desimal + '00').slice(0, 2), 10);
}
// Rumus sama dengan hitung_biaya_utilitas(): pemakaian × tarif + beban (beban hanya jika pemakaian > 0)
function hitungBiaya(pemakaianSeratus, tarif, beban) {
  if (!pemakaianSeratus || pemakaianSeratus <= 0) return 0;
  return Math.round(pemakaianSeratus * tarif / 100) + beban;
}
function formatPemakaian(pemakaianSeratus) {
  return (pemakaianSeratus / 100).toLocaleString('id-ID', { maximumFractionDigits: 2 });
}
function rincianUtilitas(elId, pemakaian, satuan, tarif, beban) {
  const el = document.getElementById(elId);
  el.classList.remove('text-red-400');
  if (pemakaian === null) {
    el.classList.add('text-red-400');
    el.textContent = 'Isi angka ≥ 0, maksimal 2 desimal.';
    return 0;
  }
  const biaya = hitungBiaya(pemakaian, tarif, beban);
  if (pemakaian <= 0) {
    el.textContent = 'Tidak ada pemakaian = Rp 0';
  } else {
    el.textContent = formatPemakaian(pemakaian) + ' ' + satuan + ' × ' + formatRupiah(tarif)
      + ' + beban ' + formatRupiah(beban) + ' = ' + formatRupiah(biaya);
  }
  return biaya;
}
function recalcGrandTotal() {
  const sewa    = parseInt(document.getElementById('tg_biaya_sewa').value.replace(/\D/g,'')) || 0;
  const pListrik = parsePemakaian(document.getElementById('tg_pemakaian_listrik').value);
  const pAir     = parsePemakaian(document.getElementById('tg_pemakaian_air').value);
  const listrik = rincianUtilitas('tg_rincian_listrik', pListrik, 'kWh', TARIF.tarif_listrik_kwh, TARIF.beban_listrik);
  const air     = rincianUtilitas('tg_rincian_air', pAir, 'm³', TARIF.tarif_air_m3, TARIF.beban_air);
  document.getElementById('tg_grand_total').textContent = formatRupiah(sewa + listrik + air);
}
function openTagihanModal(data) {
  document.getElementById('tg_kontrak_id').value = data.kontrak_id;
  document.getElementById('tg_info').textContent = data.nama + ' — ' + data.kode_unit + ' – ' + data.nama_unit + ' (' + data.kategori + ')';
  document.getElementById('tg_biaya_sewa').value = data.harga_sewa;
  document.getElementById('tg_pemakaian_listrik').value = '';
  document.getElementById('tg_pemakaian_air').value = '';
  document.getElementById('tg_catatan').value = '';
  const now = new Date();
  document.getElementById('tg_periode_bulan').value = now.getMonth() + 1;
  document.getElementById('tg_periode_tahun').value = now.getFullYear();
  const jatuhTempo = new Date(now.getFullYear(), now.getMonth(), now.getDate() + 10);
  document.getElementById('tg_jatuh_tempo').value = jatuhTempo.toISOString().slice(0,10);
  recalcGrandTotal();
  const modal = document.getElementById('tagihanModal');
  modal.classList.remove('hidden');
  modal.classList.add('flex');
}
function closeTagihanModal() {
  const modal = document.getElementById('tagihanModal');
  modal.classList.add('hidden');
  modal.classList.remove('flex');
}
</script>

<!-- Modal Kirim Tagihan -->
<div id="tagihanModal" class="hidden fixed inset-0 z-50 items-center justify-center p-4" style="background:rgba(0,0,0,0.7);backdrop-filter:blur(6px);">
  <div class="glass-strong rounded-3xl p-6 w-full max-w-5xl fade-up overflow-y-auto" style="max-height:calc(100vh - 2rem);">
    <div class="flex items-start justify-between gap-4 mb-5">
      <div>
        <h3 class="text-lg font-extrabold text-white">Kirim Tagihan</h3>
        <p class="text-xs text-white/40 mt-0.5" id="tg_info">—</p>
      </div>
      <button type="button" onclick="closeTagihanModal()" class="w-8 h-8 flex-shrink-0 rounded-xl bg-white/10 hover:bg-white/20 flex items-center justify-center text-white/60 transition-all">✕</button>
    </div>

    <?php $fmtRp = fn($n) => 'Rp ' . number_format($n, 0, ',', '.'); ?>
    <form method="POST" action="tagihan_kirim.php" onsubmit="return true;">
      <input type="hidden" name="kontrak_id" id="tg_kontrak_id" value=""/>

      <!-- Baris 1: Periode & Sewa | Listrik | Air -->
      <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
        <div class="space-y-4">
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5">Periode Bulan</label>
              <select name="periode_bulan" id="tg_periode_bulan" class="login-input" style="font-size:13px">
                <?php foreach (['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'] as $i => $bln): ?>
                  <option value="<?= $i+1 ?>"><?= $bln ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div>
              <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5">Tahun</label>
              <input type="number" name="periode_tahun" id="tg_periode_tahun" class="login-input" style="font-size:13px"/>
            </div>
          </div>
          <div>
            <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5">Sewa Properti (Rp)</label>
            <input type="text" name="biaya_sewa" id="tg_biaya_sewa" oninput="recalcGrandTotal()" required class="login-input" style="font-size:13px"/>
          </div>
          <div>
            <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5">Jatuh Tempo</label>
            <input type="date" name="tanggal_jatuh_tempo" id="tg_jatuh_tempo" required class="login-input" style="font-size:13px"/>
          </div>
        </div>

        <div class="glass rounded-2xl p-4">
          <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5">Pemakaian Listrik (kWh)</label>
          <div class="relative">
            <input type="number" name="pemakaian_listrik_kwh" id="tg_pemakaian_listrik" step="0.01" min="0" placeholder="0" oninput="recalcGrandTotal()" class="login-input" style="font-size:13px;padding-right:92px"/>
            <button type="button" onclick="bukaScanTagihan('listrik')" title="Scan QR meteran listrik" class="tg-scan-btn absolute right-2 top-1/2 -translate-y-1/2">Scan</button>
          </div>
          <p class="text-[10px] text-white/30 mt-2">Tarif <?= $fmtRp($tarif['tarif_listrik_kwh']) ?>/kWh · beban <?= $fmtRp($tarif['beban_listrik']) ?></p>
          <p class="text-xs font-semibold text-white/60 mt-1" id="tg_rincian_listrik">Tidak ada pemakaian = Rp 0</p>
          <?php if ($tarif['tarif_listrik_kwh'] <= 0): ?>
            <p class="text-[10px] font-bold text-amber-400 mt-2">Tarif belum diatur, hubungi Superadmin.</p>
          <?php endif; ?>
        </div>

        <div class="glass rounded-2xl p-4">
          <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5">Pemakaian Air (m³)</label>
          <div class="relative">
            <input type="number" name="pemakaian_air_m3" id="tg_pemakaian_air" step="0.01" min="0" placeholder="0" oninput="recalcGrandTotal()" class="login-input" style="font-size:13px;padding-right:92px"/>
            <button type="button" onclick="bukaScanTagihan('air')" title="Scan QR meteran air" class="tg-scan-btn absolute right-2 top-1/2 -translate-y-1/2">Scan</button>
          </div>
          <p class="text-[10px] text-white/30 mt-2">Tarif <?= $fmtRp($tarif['tarif_air_m3']) ?>/m³ · beban <?= $fmtRp($tarif['beban_air']) ?></p>
          <p class="text-xs font-semibold text-white/60 mt-1" id="tg_rincian_air">Tidak ada pemakaian = Rp 0</p>
          <?php if ($tarif['tarif_air_m3'] <= 0): ?>
            <p class="text-[10px] font-bold text-amber-400 mt-2">Tarif belum diatur, hubungi Superadmin.</p>
          <?php endif; ?>
        </div>
      </div>

      <!-- Baris 2: Catatan | Grand Total & Tombol -->
      <div class="grid grid-cols-1 md:grid-cols-3 gap-5 mt-5">
        <div class="md:col-span-2">
          <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5">Catatan (opsional)</label>
          <textarea name="catatan" id="tg_catatan" rows="3" class="login-input resize-none" style="height:auto;font-size:13px"></textarea>
        </div>
        <div class="flex flex-col justify-end gap-3">
          <div class="glass rounded-2xl p-4 flex items-center justify-between">
            <span class="text-xs font-bold text-white/50 uppercase tracking-widest">Grand Total</span>
            <span class="text-xl font-black text-amber-400" id="tg_grand_total">Rp 0</span>
          </div>
          <div class="flex gap-3">
            <button type="button" onclick="closeTagihanModal()" class="flex-1 bg-white/5 border border-white/10 hover:bg-white/10 text-white/60 font-bold text-sm py-3 rounded-xl transition-all">Batal</button>
            <button type="submit" class="flex-1 login-btn py-3">Kirim Tagihan</button>
          </div>
        </div>
      </div>
    </form>
  </div>
</div>

<!-- Modal Scan Meteran (dibuka dari tombol Scan di form Kirim Tagihan) -->
<div id="scanTagihanModal" class="hidden fixed inset-0 items-center justify-center p-4" style="z-index:60;background:rgba(0,0,0,0.75);backdrop-filter:blur(6px);">
  <div class="glass-strong rounded-3xl p-5 w-full max-w-md fade-up overflow-y-auto" style="max-height:calc(100vh - 2rem);">
    <div class="flex items-start justify-between gap-4 mb-4">
      <div>
        <h3 class="text-base font-extrabold text-white" id="st_judul">Scan Meteran</h3>
        <p class="text-xs text-white/40 mt-0.5" id="st_sub">—</p>
      </div>
      <button type="button" onclick="tutupScanTagihan()" class="w-8 h-8 flex-shrink-0 rounded-xl bg-white/10 hover:bg-white/20 flex items-center justify-center text-white/60 transition-all">✕</button>
    </div>

    <!-- Tahap 1: pindai -->
    <div id="st_tahap_scan">
      <div id="st_reader" class="rounded-2xl overflow-hidden bg-black/40 mb-3" style="min-height:220px;"></div>
      <button type="button" id="st_btn_kamera" onclick="stMulaiKamera()" class="w-full mb-2 bg-white/5 border border-white/10 hover:bg-white/10 text-white/70 font-bold text-xs py-2.5 rounded-xl transition-all">Mulai kamera</button>
      <div class="grid grid-cols-2 gap-2 mb-3">
        <label class="flex items-center justify-center gap-2 cursor-pointer text-center bg-white/5 border border-white/10 hover:bg-white/10 text-white/70 font-bold text-xs py-2.5 rounded-xl transition-all" title="Buka kamera HP untuk memotret QR">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 9a2 2 0 012-2h.93a2 2 0 001.66-.9l.82-1.2A2 2 0 0110.07 4h3.86a2 2 0 011.66.9l.82 1.2a2 2 0 001.66.9H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><circle cx="12" cy="13" r="3"/></svg> Foto pakai kamera
          <input type="file" accept="image/*" capture="environment" class="hidden" onchange="stPindaiFoto(this)"/>
        </label>
        <label class="flex items-center justify-center gap-2 cursor-pointer text-center bg-white/5 border border-white/10 hover:bg-white/10 text-white/70 font-bold text-xs py-2.5 rounded-xl transition-all" title="Pilih foto QR yang sudah tersimpan">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="8.5" cy="9.5" r="1.5"/><path stroke-linecap="round" stroke-linejoin="round" d="M21 16l-5-5L5 20"/></svg> Pilih dari galeri
          <input type="file" accept="image/*" class="hidden" onchange="stPindaiFoto(this)"/>
        </label>
      </div>
      <form onsubmit="event.preventDefault(); stCari(document.getElementById('st_kode_manual').value);" class="flex gap-2">
        <input type="text" id="st_kode_manual" placeholder="atau ketik ID, mis. FS-AIR-G101-XXXX" class="login-input flex-1" style="font-size:12px;text-transform:uppercase"/>
        <button type="submit" class="login-btn px-4" style="font-size:12px;width:auto">Cari</button>
      </form>
    </div>

    <!-- Tahap 2: catat angka -->
    <form id="st_tahap_catat" class="hidden space-y-3" onsubmit="stSimpan(event)">
      <div class="bg-white/5 border border-white/10 rounded-2xl p-3 text-xs">
        <p class="text-white/40">ID: <span class="font-mono text-white/70" id="st_kode">—</span></p>
      </div>
      <div>
        <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5" id="st_label_awal">Angka bulan lalu</label>
        <input type="text" inputmode="decimal" id="st_angka_awal" oninput="stPratinjau()" class="login-input" style="font-size:13px"/>
        <p class="text-[10px] text-white/40 mt-1.5" id="st_awal_info"></p>
      </div>
      <div>
        <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5" id="st_label_angka">Angka meteran saat ini</label>
        <input type="text" inputmode="decimal" id="st_angka" oninput="stPratinjau()" required class="login-input" style="font-size:15px;font-weight:700"/>
        <p class="text-xs font-semibold text-white/60 mt-2" id="st_pratinjau"></p>
      </div>
      <div class="flex gap-2">
        <button type="button" onclick="stUlangi()" class="flex-1 bg-white/5 border border-white/10 hover:bg-white/10 text-white/60 font-bold text-xs py-3 rounded-xl transition-all">Scan ulang</button>
        <button type="submit" id="st_btn_simpan" class="flex-1 login-btn py-3" style="font-size:12px;">Simpan &amp; Isi ke Tagihan</button>
      </div>
    </form>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script src="assets/js/meter-qr.js?v=<?= substr((string) @md5_file(__DIR__ . '/../assets/js/meter-qr.js'), 0, 10) ?>"></script>
<script>
// Scan meteran langsung dari form Kirim Tagihan: hasil pemakaian otomatis masuk ke kolomnya.
let stJenis = null, stScanner = null, stData = null, stSibuk = false;
const ST_NAMA_BULAN = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];

function stFmt(n) { return Number(n).toLocaleString('id-ID', { maximumFractionDigits: 2 }); }
function stPeriode() {
  return { bulan: parseInt(document.getElementById('tg_periode_bulan').value, 10), tahun: parseInt(document.getElementById('tg_periode_tahun').value, 10) };
}
function stSatuan() { return stJenis === 'listrik' ? 'kWh' : 'm³'; }

function bukaScanTagihan(jenis) {
  stJenis = jenis; stData = null;
  const p = stPeriode();
  document.getElementById('st_judul').textContent = jenis === 'listrik' ? 'Scan meteran listrik' : 'Scan meteran air';
  document.getElementById('st_sub').textContent = document.getElementById('tg_info').textContent + ' · periode ' + ST_NAMA_BULAN[p.bulan - 1] + ' ' + p.tahun;
  document.getElementById('st_kode_manual').value = '';
  stTahap('scan');
  const m = document.getElementById('scanTagihanModal');
  m.classList.remove('hidden'); m.classList.add('flex');
  stMulaiKamera();
}
function tutupScanTagihan() {
  stHentikanKamera();
  const m = document.getElementById('scanTagihanModal');
  m.classList.add('hidden'); m.classList.remove('flex');
}
function stTahap(t) {
  document.getElementById('st_tahap_scan').classList.toggle('hidden', t !== 'scan');
  document.getElementById('st_tahap_catat').classList.toggle('hidden', t !== 'catat');
}

function stMulaiKamera() {
  if (typeof Html5Qrcode === 'undefined') { showToast('Library pemindai gagal dimuat. Periksa koneksi internet.', 'error'); return; }
  stScanner = stScanner || new Html5Qrcode('st_reader');
  if (stScanner.isScanning) return;
  stScanner.start({ facingMode: 'environment' }, { fps: 10, qrbox: { width: 210, height: 210 } },
    function (teks) { stHentikanKamera(); stCari(teks); }, function () {}
  ).then(function () {
    document.getElementById('st_btn_kamera').classList.add('hidden');
  }).catch(function (err) {
    document.getElementById('st_btn_kamera').classList.remove('hidden');
    showToast('Kamera tidak bisa dibuka (' + (err && err.message ? err.message : err) + '). Pakai Foto pakai kamera / Pilih dari galeri, atau ketik ID.', 'error');
  });
}
function stHentikanKamera() {
  if (stScanner && stScanner.isScanning) stScanner.stop().catch(function () {});
  document.getElementById('st_btn_kamera').classList.remove('hidden');
}
function stPindaiFoto(input) {
  if (!input.files || !input.files[0]) return;
  if (typeof Html5Qrcode === 'undefined') { showToast('Library pemindai gagal dimuat.', 'error'); return; }
  stHentikanKamera();
  stScanner = stScanner || new Html5Qrcode('st_reader');
  setTimeout(function () {
    stScanner.scanFile(input.files[0], false)
      .then(function (teks) { stCari(teks); })
      .catch(function () { showToast('QR tidak terbaca dari foto. Coba foto lebih dekat dan terang.', 'error'); })
      .finally(function () { input.value = ''; });
  }, 150);
}

function stCari(kode) {
  kode = String(kode || '').trim().toUpperCase();
  if (!kode || stSibuk) return;
  stSibuk = true;
  const p = stPeriode();
  fetch('meter_lookup.php?kode=' + encodeURIComponent(kode) + '&bulan=' + p.bulan + '&tahun=' + p.tahun, { credentials: 'same-origin' })
    .then(function (r) { return r.json(); })
    .then(function (d) {
      if (!d.ok) { showToast(d.pesan, 'error'); stMulaiKamera(); return; }
      const kontrakId = parseInt(document.getElementById('tg_kontrak_id').value, 10);
      if (!d.penyewa || parseInt(d.penyewa.kontrak_id, 10) !== kontrakId) {
        showToast('QR ini milik unit ' + d.unit.kode + ', bukan unit yang sedang ditagih.', 'error'); stMulaiKamera(); return;
      }
      if (d.jenis !== stJenis) {
        showToast('Ini QR meteran ' + d.jenis + '. Silakan scan QR meteran ' + stJenis + '.', 'error'); stMulaiKamera(); return;
      }
      stData = d;
      stTampilkan(d);
    })
    .catch(function () { showToast('Gagal menghubungi server.', 'error'); })
    .finally(function () { stSibuk = false; });
}

function stTampilkan(d) {
  const sat = stSatuan();
  document.getElementById('st_kode').textContent = d.kode;
  const sudah = d.periode[stJenis];
  const awal = siapkanAngkaAwal(d, sudah, sat, ST_NAMA_BULAN);
  const awalEl = document.getElementById('st_angka_awal');
  document.getElementById('st_label_awal').textContent = awal.label;
  document.getElementById('st_awal_info').textContent = awal.info;
  awalEl.value = awal.nilai;
  awalEl.readOnly = awal.kunci;
  awalEl.placeholder = awal.kunci ? '' : 'mis. 100';
  awalEl.style.opacity = awal.kunci ? '0.75' : '';
  document.getElementById('st_label_angka').textContent = 'Angka meteran ' + stJenis + ' saat ini (' + sat + ')';
  // Isi angka sekarang hanya jika bulan ini sudah ada bacaan sungguhan (bukan sekadar angka awal)
  document.getElementById('st_angka').value = sudah && sudah.pemakaian !== null ? sudah.angka : '';
  stPratinjau();
  stTahap('catat');
  setTimeout(function () { document.getElementById('st_angka').focus(); }, 50);
}

function stPratinjau() {
  const el = document.getElementById('st_pratinjau');
  if (!stData) return;
  const angka = parseFloat(String(document.getElementById('st_angka').value).replace(',', '.'));
  const awal = String(document.getElementById('st_angka_awal').value).trim().replace(',', '.');
  const pembanding = stData.sebelum ? stData.sebelum.angka : (awal !== '' ? parseFloat(awal) : null);
  const adaPembanding = pembanding !== null && !isNaN(pembanding);
  document.getElementById('st_btn_simpan').textContent = adaPembanding ? 'Simpan & Isi ke Tagihan' : 'Simpan sebagai Angka Awal';
  el.classList.remove('text-red-400');
  if (isNaN(angka)) { el.textContent = adaPembanding ? 'Isi angka yang tertera di meteran sekarang.' : ''; return; }
  if (!adaPembanding) { el.textContent = 'Belum ada angka bulan lalu, jadi angka ini disimpan sebagai angka awal (pemakaian dihitung mulai bulan depan).'; return; }
  const pakai = Math.round((angka - pembanding) * 100) / 100;
  if (pakai < 0) { el.classList.add('text-red-400'); el.textContent = 'Angka lebih kecil dari bacaan sebelumnya, periksa lagi.'; return; }
  el.textContent = 'Pemakaian: ' + stFmt(pakai) + ' ' + stSatuan();
}

function stSimpan(e) {
  e.preventDefault();
  if (!stData) return;
  const p = stPeriode();
  const btn = document.getElementById('st_btn_simpan');
  btn.disabled = true;
  fetch('meter_catat.php', {
    method: 'POST', credentials: 'same-origin',
    body: new URLSearchParams({
      kode: stData.kode, periode_bulan: p.bulan, periode_tahun: p.tahun,
      angka: document.getElementById('st_angka').value,
      angka_awal: document.getElementById('st_angka_awal').value
    })
  })
    .then(function (r) { return r.json(); })
    .then(function (d) {
      if (!d.ok) { showToast(d.pesan, 'error'); return; }
      const b = d.periode && d.periode[stJenis];
      if (b && b.pemakaian !== null) {
        document.getElementById('tg_pemakaian_' + stJenis).value = b.pemakaian;
        recalcGrandTotal();
        showToast('Pemakaian ' + stJenis + ' ' + stFmt(b.pemakaian) + ' ' + stSatuan() + ' sudah diisi ke tagihan.', 'success');
      } else {
        showToast(d.pesan, 'info');
      }
      tutupScanTagihan();
    })
    .catch(function () { showToast('Gagal menghubungi server.', 'error'); })
    .finally(function () { btn.disabled = false; });
}

function stUlangi() { stData = null; document.getElementById('st_kode_manual').value = ''; stTahap('scan'); stMulaiKamera(); }

// Tutup form tagihan → pastikan kamera juga mati
const _closeTagihanAsli = closeTagihanModal;
closeTagihanModal = function () { tutupScanTagihan(); _closeTagihanAsli(); };
window.addEventListener('beforeunload', stHentikanKamera);
</script>

<?php
// Dibuka dari halaman Scan Meteran (?tagih=<kontrak_id>&bulan=&tahun=): buka form Kirim Tagihan
// otomatis dengan pemakaian listrik/air dari angka meteran yang sudah dicatat.
$tagihKontrak = (int)($_GET['tagih'] ?? 0);
if ($tagihKontrak > 0 && $pdo):
    require_once __DIR__ . '/../includes/meter.php';
    $tagihBulan = (int)($_GET['bulan'] ?? date('n'));
    $tagihTahun = (int)($_GET['tahun'] ?? date('Y'));
    if ($tagihBulan < 1 || $tagihBulan > 12 || $tagihTahun < 2000 || $tagihTahun > 2100) {
        $tagihBulan = (int)date('n'); $tagihTahun = (int)date('Y');
    }
    $tagihRow = null;
    foreach ($rows as $r) {
        if ((int)($r['kontrak_id'] ?? 0) === $tagihKontrak) { $tagihRow = $r; break; }
    }
    $prefill = ['listrik' => '', 'air' => ''];
    if ($tagihRow) {
        try {
            meter_ensure_schema($pdo);
            $u = $pdo->prepare("SELECT unit_id FROM kontrak WHERE id = ?");
            $u->execute([$tagihKontrak]);
            $bacaan = meter_bacaan_periode($pdo, (int)$u->fetchColumn(), $tagihBulan, $tagihTahun);
            foreach (['listrik', 'air'] as $j) {
                if ($bacaan[$j] && $bacaan[$j]['pemakaian'] !== null) $prefill[$j] = (string)(float)$bacaan[$j]['pemakaian'];
            }
        } catch (PDOException $e) {
            error_log('[penyewa] prefill meter: ' . $e->getMessage());
        }
    }
?>
<script>
document.addEventListener('DOMContentLoaded', function () {
  <?php if ($tagihRow): ?>
    openTagihanModal(<?= json_encode([
      'kontrak_id' => $tagihRow['kontrak_id'], 'nama' => $tagihRow['nama'], 'kode_unit' => $tagihRow['kode_unit'],
      'nama_unit' => $tagihRow['nama_unit'], 'kategori' => $tagihRow['kategori'], 'harga_sewa' => $tagihRow['harga_sewa'],
    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>);
    document.getElementById('tg_periode_bulan').value = <?= $tagihBulan ?>;
    document.getElementById('tg_periode_tahun').value = <?= $tagihTahun ?>;
    document.getElementById('tg_pemakaian_listrik').value = <?= json_encode($prefill['listrik']) ?>;
    document.getElementById('tg_pemakaian_air').value = <?= json_encode($prefill['air']) ?>;
    recalcGrandTotal();
    showToast('Pemakaian dari hasil scan meteran sudah terisi. Periksa lalu klik Kirim Tagihan.', 'info');
  <?php else: ?>
    showToast('Kontrak aktif untuk tagihan ini tidak ditemukan.', 'error');
  <?php endif; ?>
});
</script>
<?php endif; ?>
