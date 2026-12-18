<?php
// Hanya boleh dimuat lewat dashboard.php / portal.php / search.php
if (!defined('FS_APP')) { http_response_code(403); exit('Akses langsung tidak diizinkan.'); }
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/meter.php';

$dbError = false;
if ($pdo) {
    try {
        meter_ensure_schema($pdo);
        meter_pastikan_id($pdo); // unit yang belum punya ID meteran langsung dibuatkan
    } catch (PDOException $e) {
        $dbError = true;
        error_log('[scan_meter] ' . $e->getMessage());
    }
} else {
    $dbError = true;
}
$namaBulan = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
?>

<!-- Header -->
<div class="mb-8">
  <div class="flex items-center gap-2 mb-1">
    <a href="dashboard.php" class="text-white/30 hover:text-white/60 text-xs font-semibold">Dashboard</a>
    <span class="text-white/20 text-xs">›</span>
    <span class="text-white/60 text-xs font-semibold">Scan Meteran</span>
  </div>
  <h1 class="text-2xl font-extrabold text-white">Scan QR Meteran</h1>
  <p class="text-white/35 text-sm mt-0.5">Pindai QR meteran listrik/air di unit, catat angka yang tertera, lalu buat tagihan dengan pemakaian yang terisi otomatis.</p>
</div>

<?php if ($dbError): ?>
  <div class="mb-6 bg-red-500/10 border border-red-500/30 rounded-2xl px-5 py-4 text-sm text-red-400 font-semibold">
    Koneksi database gagal. Pastikan MySQL aktif.
  </div>
<?php endif; ?>

<div class="grid grid-cols-1 lg:grid-cols-2 gap-6">

  <!-- ============ Kolom kiri: pemindai ============ -->
  <div class="glass rounded-3xl p-6 space-y-5">
    <div class="grid grid-cols-2 gap-3">
      <div>
        <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5">Periode Bulan</label>
        <select id="sm_bulan" class="login-input" style="font-size:13px">
          <?php foreach ($namaBulan as $i => $bln): ?>
            <option value="<?= $i + 1 ?>" <?= ($i + 1) === (int)date('n') ? 'selected' : '' ?>><?= $bln ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5">Tahun</label>
        <input type="number" id="sm_tahun" value="<?= date('Y') ?>" class="login-input" style="font-size:13px"/>
      </div>
    </div>

    <div>
      <div id="sm_reader" class="rounded-2xl overflow-hidden bg-black/40 border border-white/10" style="min-height:260px;display:flex;align-items:center;justify-content:center;">
        <p class="text-xs text-white/30 px-6 text-center" id="sm_reader_hint">Kamera belum aktif. Klik <b>Mulai kamera</b> lalu arahkan ke QR meteran, atau pindai dari foto / galeri di bawah.</p>
      </div>
      <div class="flex gap-3 mt-3">
        <button type="button" id="sm_btn_start" onclick="mulaiKamera()" class="flex-1 login-btn py-2.5" style="font-size:12px;">Mulai kamera</button>
        <button type="button" id="sm_btn_stop" onclick="hentikanKamera()" class="hidden flex-1 bg-white/5 border border-white/10 hover:bg-white/10 text-white/60 font-bold text-xs py-2.5 rounded-xl transition-all">Hentikan</button>
      </div>
      <div class="grid grid-cols-2 gap-3 mt-3">
        <label class="flex items-center justify-center gap-2 cursor-pointer text-center bg-white/5 border border-white/10 hover:bg-white/10 text-white/70 font-bold text-xs py-2.5 rounded-xl transition-all" title="Buka kamera HP untuk memotret QR">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 9a2 2 0 012-2h.93a2 2 0 001.66-.9l.82-1.2A2 2 0 0110.07 4h3.86a2 2 0 011.66.9l.82 1.2a2 2 0 001.66.9H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><circle cx="12" cy="13" r="3"/></svg> Foto pakai kamera
          <input type="file" accept="image/*" capture="environment" class="hidden" onchange="pindaiFoto(this)"/>
        </label>
        <label class="flex items-center justify-center gap-2 cursor-pointer text-center bg-white/5 border border-white/10 hover:bg-white/10 text-white/70 font-bold text-xs py-2.5 rounded-xl transition-all" title="Pilih foto QR yang sudah tersimpan">
          <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2"/><circle cx="8.5" cy="9.5" r="1.5"/><path stroke-linecap="round" stroke-linejoin="round" d="M21 16l-5-5L5 20"/></svg> Pilih dari galeri
          <input type="file" accept="image/*" class="hidden" onchange="pindaiFoto(this)"/>
        </label>
      </div>
    </div>

    <div>
      <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5">Atau ketik ID meteran</label>
      <div class="flex gap-2">
        <input type="text" id="sm_kode_manual" placeholder="FS-LST-G101-XXXX" class="login-input font-mono" style="font-size:13px;text-transform:uppercase"
               onkeydown="if(event.key==='Enter'){event.preventDefault();cariMeter(this.value);}"/>
        <button type="button" onclick="cariMeter(document.getElementById('sm_kode_manual').value)" class="flex-shrink-0 bg-indigo-600/20 hover:bg-indigo-600/30 border border-indigo-500/30 text-indigo-300 font-bold text-xs px-4 rounded-xl transition-all">Cari</button>
      </div>
    </div>
    <p class="text-[10px] text-white/30 leading-relaxed">Kamera browser hanya bisa dipakai di alamat <b>https://</b> atau localhost. Jika kamera tidak muncul, gunakan <b>Foto pakai kamera</b>, <b>Pilih dari galeri</b> (foto QR yang sudah tersimpan), atau ketik ID meteran.</p>
  </div>

  <!-- ============ Kolom kanan: hasil & pencatatan ============ -->
  <div class="glass rounded-3xl p-6">
    <div id="sm_kosong" class="h-full flex flex-col items-center justify-center text-center py-16">
      <div class="w-14 h-14 rounded-2xl bg-indigo-500/15 border border-indigo-500/25 flex items-center justify-center mb-4 text-2xl">⌁</div>
      <p class="text-sm font-bold text-white/60">Belum ada meteran dipindai</p>
      <p class="text-xs text-white/30 mt-1">Hasil scan akan muncul di sini.</p>
    </div>

    <div id="sm_hasil" class="hidden space-y-5">
      <div class="flex items-start justify-between gap-3">
        <div>
          <span id="sm_jenis_badge" class="badge">—</span>
          <h2 class="text-xl font-extrabold text-white mt-2" id="sm_unit">—</h2>
          <p class="text-xs font-mono text-white/40 mt-0.5" id="sm_kode">—</p>
        </div>
        <button type="button" onclick="resetHasil()" class="text-xs text-white/40 hover:text-white/70 font-bold">Scan lagi</button>
      </div>

      <div class="bg-white/5 border border-white/10 rounded-2xl p-4">
        <p class="text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1">Penyewa saat ini</p>
        <p class="text-sm font-bold text-white" id="sm_penyewa">—</p>
        <p class="text-[10px] text-white/40" id="sm_kontrak"></p>
      </div>

      <form id="sm_form" onsubmit="simpanAngka(event)" class="space-y-4">
        <div>
          <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5" id="sm_label_awal">Angka bulan lalu</label>
          <input type="text" inputmode="decimal" id="sm_angka_awal" class="login-input" style="font-size:13px" oninput="pratinjauPemakaian()"/>
          <p class="text-[10px] text-white/40 mt-1.5" id="sm_awal_info"></p>
        </div>

        <div>
          <label class="block text-[10px] font-bold uppercase tracking-widest text-white/35 mb-1.5" id="sm_label_angka">Angka meteran saat ini</label>
          <input type="number" id="sm_angka" step="0.01" min="0" required class="login-input" style="font-size:16px;font-weight:700" oninput="pratinjauPemakaian()"/>
          <p class="text-xs font-semibold text-white/60 mt-1.5" id="sm_pratinjau"></p>
        </div>

        <button type="submit" id="sm_btn_simpan" class="w-full login-btn py-3" style="font-size:12px;">Simpan Angka Meteran</button>
      </form>

      <div>
        <p class="text-[10px] font-bold uppercase tracking-widest text-white/35 mb-2">Status pencatatan periode <span id="sm_periode_label"></span></p>
        <div class="grid grid-cols-2 gap-3">
          <div class="bg-white/5 border border-white/10 rounded-2xl p-3">
            <p class="text-[10px] text-white/40 font-bold uppercase">Listrik</p>
            <p class="text-sm font-bold text-white mt-0.5" id="sm_status_listrik">Belum dicatat</p>
          </div>
          <div class="bg-white/5 border border-white/10 rounded-2xl p-3">
            <p class="text-[10px] text-white/40 font-bold uppercase">Air</p>
            <p class="text-sm font-bold text-white mt-0.5" id="sm_status_air">Belum dicatat</p>
          </div>
        </div>
        <a id="sm_btn_tagih" href="#" class="hidden mt-4 w-full text-center block login-btn py-3">Buat Tagihan dengan Pemakaian Ini →</a>
        <p id="sm_tagih_info" class="text-[10px] text-white/30 mt-2"></p>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script src="assets/js/meter-qr.js?v=<?= substr((string) @md5_file(__DIR__ . '/../assets/js/meter-qr.js'), 0, 10) ?>"></script>
<script>
const NAMA_BULAN = <?= json_encode($namaBulan) ?>;
let scanner = null, sedangMencari = false, dataMeter = null;

function fmtAngka(n) { return Number(n).toLocaleString('id-ID', { maximumFractionDigits: 2 }); }
function periodeDipilih() {
  return { bulan: parseInt(document.getElementById('sm_bulan').value, 10), tahun: parseInt(document.getElementById('sm_tahun').value, 10) };
}

/* ---------- Kamera ---------- */
function mulaiKamera() {
  if (typeof Html5Qrcode === 'undefined') { showToast('Library pemindai gagal dimuat. Periksa koneksi internet.', 'error'); return; }
  document.getElementById('sm_reader_hint')?.remove();
  scanner = scanner || new Html5Qrcode('sm_reader');
  scanner.start({ facingMode: 'environment' }, { fps: 10, qrbox: { width: 230, height: 230 } },
    function (teks) { hentikanKamera(); cariMeter(teks); },
    function () {}
  ).then(function () {
    document.getElementById('sm_btn_start').classList.add('hidden');
    document.getElementById('sm_btn_stop').classList.remove('hidden');
  }).catch(function (err) {
    showToast('Kamera tidak bisa dibuka: ' + (err && err.message ? err.message : err) + '. Gunakan Foto pakai kamera / Pilih dari galeri, atau ketik ID.', 'error');
  });
}
function hentikanKamera() {
  if (scanner && scanner.isScanning) scanner.stop().catch(function () {});
  document.getElementById('sm_btn_start').classList.remove('hidden');
  document.getElementById('sm_btn_stop').classList.add('hidden');
}
function pindaiFoto(input) {
  if (!input.files || !input.files[0]) return;
  if (typeof Html5Qrcode === 'undefined') { showToast('Library pemindai gagal dimuat.', 'error'); return; }
  hentikanKamera();
  scanner = scanner || new Html5Qrcode('sm_reader');
  scanner.scanFile(input.files[0], false)
    .then(function (teks) { cariMeter(teks); })
    .catch(function () { showToast('QR tidak terbaca dari foto. Coba foto lebih dekat dan terang.', 'error'); })
    .finally(function () { input.value = ''; });
}

/* ---------- Cari & tampilkan ---------- */
function cariMeter(kode) {
  kode = String(kode || '').trim().toUpperCase();
  if (!kode || sedangMencari) return;
  sedangMencari = true;
  const p = periodeDipilih();
  fetch('meter_lookup.php?kode=' + encodeURIComponent(kode) + '&bulan=' + p.bulan + '&tahun=' + p.tahun, { credentials: 'same-origin' })
    .then(function (r) { return r.json(); })
    .then(function (d) {
      if (!d.ok) { showToast(d.pesan, 'error'); return; }
      dataMeter = d;
      tampilkanHasil(d);
    })
    .catch(function () { showToast('Gagal menghubungi server.', 'error'); })
    .finally(function () { sedangMencari = false; });
}

function tampilkanHasil(d) {
  const listrik = d.jenis === 'listrik', satuan = listrik ? 'kWh' : 'm³';
  document.getElementById('sm_kosong').classList.add('hidden');
  document.getElementById('sm_hasil').classList.remove('hidden');
  const badge = document.getElementById('sm_jenis_badge');
  badge.textContent = listrik ? 'Meteran listrik' : 'Meteran air';
  badge.className = 'badge ' + (listrik ? 'badge-yellow' : 'badge-sky');
  document.getElementById('sm_unit').textContent = d.unit.kode + ' – ' + d.unit.nama + ' (' + d.unit.kategori + ')';
  document.getElementById('sm_kode').textContent = d.kode;
  document.getElementById('sm_penyewa').textContent = d.penyewa ? d.penyewa.penyewa_nama : 'Unit kosong (tidak ada kontrak aktif)';
  document.getElementById('sm_kontrak').textContent = d.penyewa ? 'Kontrak ' + d.penyewa.kontrak_nomor : '';
  document.getElementById('sm_label_angka').textContent = 'Angka meteran ' + (listrik ? 'listrik' : 'air') + ' saat ini (' + satuan + ')';
  const sudah = d.periode[d.jenis];
  const awal = siapkanAngkaAwal(d, sudah, satuan, NAMA_BULAN);
  const awalEl = document.getElementById('sm_angka_awal');
  document.getElementById('sm_label_awal').textContent = awal.label;
  document.getElementById('sm_awal_info').textContent = awal.info;
  awalEl.value = awal.nilai;
  awalEl.readOnly = awal.kunci;
  awalEl.placeholder = awal.kunci ? '' : 'mis. 100';
  awalEl.style.opacity = awal.kunci ? '0.75' : '';
  // Isi angka sekarang hanya jika periode ini sudah punya bacaan sungguhan (bukan sekadar angka awal)
  const adaBacaan = sudah && sudah.pemakaian !== null;
  document.getElementById('sm_angka').value = adaBacaan ? sudah.angka : '';
  pratinjauPemakaian();
  if (adaBacaan) document.getElementById('sm_btn_simpan').textContent = 'Perbarui Angka Meteran';
  tampilkanStatus(d.periode);
  setTimeout(function () { document.getElementById('sm_angka').focus(); }, 50);
}

function pratinjauPemakaian() {
  if (!dataMeter) return;
  const satuan = dataMeter.jenis === 'listrik' ? 'kWh' : 'm³';
  const tarif = dataMeter.jenis === 'listrik' ? dataMeter.tarif.tarif_listrik_kwh : dataMeter.tarif.tarif_air_m3;
  const beban = dataMeter.jenis === 'listrik' ? dataMeter.tarif.beban_listrik : dataMeter.tarif.beban_air;
  const el = document.getElementById('sm_pratinjau');
  const angka = parseFloat(document.getElementById('sm_angka').value);
  const awalStr = String(document.getElementById('sm_angka_awal').value).trim().replace(',', '.');
  const pembanding = dataMeter.sebelum ? dataMeter.sebelum.angka : (awalStr !== '' ? parseFloat(awalStr) : null);
  const adaPembanding = pembanding !== null && !isNaN(pembanding);
  document.getElementById('sm_btn_simpan').textContent = adaPembanding ? 'Simpan Angka Meteran' : 'Simpan sebagai Angka Awal';
  el.classList.remove('text-red-400');
  if (isNaN(angka)) { el.textContent = adaPembanding ? 'Isi angka yang tertera di meteran sekarang.' : ''; return; }
  if (!adaPembanding) { el.textContent = 'Belum ada angka bulan lalu, jadi angka ini disimpan sebagai angka awal (pemakaian dihitung mulai bulan depan).'; return; }
  const pakai = Math.round((angka - pembanding) * 100) / 100;
  if (pakai < 0) { el.classList.add('text-red-400'); el.textContent = 'Angka lebih kecil dari bacaan sebelumnya — periksa lagi.'; return; }
  const biaya = pakai > 0 ? Math.round(pakai * 100 * tarif / 100) + beban : 0;
  el.textContent = 'Pemakaian: ' + fmtAngka(pakai) + ' ' + satuan + ' ≈ Rp ' + biaya.toLocaleString('id-ID');
}

function tampilkanStatus(periode) {
  const p = periodeDipilih();
  document.getElementById('sm_periode_label').textContent = NAMA_BULAN[p.bulan - 1] + ' ' + p.tahun;
  [['listrik', 'kWh'], ['air', 'm³']].forEach(function (x) {
    const b = periode[x[0]], el = document.getElementById('sm_status_' + x[0]);
    el.textContent = !b ? 'Belum dicatat'
      : (b.pemakaian === null ? 'Bacaan awal ' + fmtAngka(b.angka) + ' ' + x[1] : 'Pakai ' + fmtAngka(b.pemakaian) + ' ' + x[1]);
  });
  const btn = document.getElementById('sm_btn_tagih'), info = document.getElementById('sm_tagih_info');
  const adaPemakaian = (periode.listrik && periode.listrik.pemakaian !== null) || (periode.air && periode.air.pemakaian !== null);
  if (dataMeter && dataMeter.penyewa && adaPemakaian) {
    btn.href = 'dashboard.php?page=penyewa&tagih=' + dataMeter.penyewa.kontrak_id + '&bulan=' + p.bulan + '&tahun=' + p.tahun;
    btn.classList.remove('hidden');
    info.textContent = 'Tip: scan juga meteran ' + (periode.listrik && periode.air ? 'lain bila perlu' : (periode.listrik ? 'air' : 'listrik')) + ' unit ini sebelum membuat tagihan.';
  } else {
    btn.classList.add('hidden');
    info.textContent = dataMeter && !dataMeter.penyewa ? 'Unit kosong — tidak ada penyewa untuk ditagih.' : '';
  }
}

/* ---------- Simpan ---------- */
function simpanAngka(e) {
  e.preventDefault();
  if (!dataMeter) return;
  const p = periodeDipilih();
  const body = new URLSearchParams({
    kode: dataMeter.kode, periode_bulan: p.bulan, periode_tahun: p.tahun,
    angka: document.getElementById('sm_angka').value,
    angka_awal: document.getElementById('sm_angka_awal').value
  });
  const btn = document.getElementById('sm_btn_simpan');
  btn.disabled = true;
  fetch('meter_catat.php', { method: 'POST', body: body, credentials: 'same-origin' })
    .then(function (r) { return r.json(); })
    .then(function (d) {
      showToast(d.pesan, d.ok ? 'success' : 'error');
      if (d.ok) cariMeter(dataMeter.kode); // muat ulang agar bacaan & status terbaru tampil
    })
    .catch(function () { showToast('Gagal menghubungi server.', 'error'); })
    .finally(function () { btn.disabled = false; });
}

function resetHasil() {
  dataMeter = null;
  document.getElementById('sm_hasil').classList.add('hidden');
  document.getElementById('sm_kosong').classList.remove('hidden');
  document.getElementById('sm_kode_manual').value = '';
}

// Ganti periode → muat ulang data meteran yang sedang tampil
['sm_bulan', 'sm_tahun'].forEach(function (id) {
  document.getElementById(id).addEventListener('change', function () { if (dataMeter) cariMeter(dataMeter.kode); });
});
window.addEventListener('beforeunload', hentikanKamera);
</script>
