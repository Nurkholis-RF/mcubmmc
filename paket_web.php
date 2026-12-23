<?php
// paket_web.php - MENAMPILKAN PAKET 1 SAMPAI 6 DENGAN GAMBAR DI MODAL

require __DIR__ . '/conf/koneksi.php';

// Ambil paket dengan nama PAKET 1 sampai PAKET 6
$query = "SELECT p.*, 
         GROUP_CONCAT(DISTINCT CONCAT(t.kategori, '::', t.nama_tindakan) ORDER BY t.kategori, t.nama_tindakan SEPARATOR '||') as tindakan_data
         FROM paket p
         LEFT JOIN paket_detail pd ON p.id = pd.paket_id
         LEFT JOIN tindakan t ON pd.tindakan_id = t.id
         WHERE p.status = 'Aktif' 
         AND p.nama_paket IN ('PAKET 1', 'PAKET 2', 'PAKET 3', 'PAKET 4', 'PAKET 5', 'PAKET 6')
         GROUP BY p.id
         ORDER BY FIELD(p.nama_paket, 'PAKET 1', 'PAKET 2', 'PAKET 3', 'PAKET 4', 'PAKET 5', 'PAKET 6')";

$result = $koneksi->query($query);

if (!$result) {
    echo "<div class='alert alert-warning'>Data paket sedang tidak tersedia</div>";
    return;
}
?>

<!-- Packages Section -->
<section id="paket" class="section bg-light">
  <div class="container">
    <div class="text-center mb-5">
      <h2 class="section-title center" data-aos="fade-up" data-aos-duration="800">Paket Medical Check Up</h2>
      <p class="section-subtitle" data-aos="fade-up" data-aos-duration="800" data-aos-delay="100">
        Kami menyediakan berbagai pilihan paket pemeriksaan, mulai dari skrining dasar hingga evaluasi kesehatan menyeluruh.<br>
        Paket MCU dirancang sesuai kebutuhan individu maupun perusahaan/instansi.
      </p>
    </div>
    
    <div class="row g-4">
      <?php
      if ($result->num_rows > 0) {
          $count = 0;
          while($row = $result->fetch_assoc()):
              $count++;
              $popular = $count == 3;
              
              $tindakan_data = !empty($row['tindakan_data']) ? explode('||', $row['tindakan_data']) : [];
              
              $display_items = [];
              foreach($tindakan_data as $data) {
                  if (empty($data)) continue;
                  list($kategori, $nama) = explode('::', $data, 2);
                  if (!in_array($nama, $display_items) && count($display_items) < 5) {
                      $display_items[] = $nama;
                  }
              }
              
              $total_items = count($tindakan_data);
      ?>
      <div class="col-md-4" data-aos="fade-up" data-aos-duration="800" data-aos-delay="<?php echo $count * 100; ?>">
        <div class="package-card <?= $popular ? 'popular' : '' ?>">
          <?php if($popular): ?>
            <div class="popular-badge">POPULAR</div>
          <?php endif; ?>
          
          <div class="package-header">
            <h4 class="text-white mb-0"><?= htmlspecialchars($row['nama_paket']) ?></h4>
          </div>
          
          <div class="card-body text-center">
            <div class="package-price">Rp <?= number_format($row['harga'], 0, ',', '.') ?> <span>/orang</span></div>
            
            <ul class="package-features text-start">
              <?php 
              if (!empty($display_items)) {
                  foreach($display_items as $item):
              ?>
              <li><?= htmlspecialchars($item) ?></li>
              <?php 
                  endforeach;
                  
                  if ($total_items > 5): 
              ?>
              <li class="text-muted small"><em>+<?= $total_items - 5 ?> pemeriksaan lainnya</em></li>
              <?php 
                  endif;
                  
              } else {
                  echo '<li><i class="fas fa-user-md text-primary me-2"></i>Pemeriksaan fisik lengkap</li>';
                  echo '<li><i class="fas fa-heartbeat text-primary me-2"></i>Konsultasi dokter</li>';
                  echo '<li><i class="fas fa-flask text-primary me-2"></i>Laboratorium dasar</li>';
              }
              ?>
            </ul>
            
            <button type="button" class="btn btn-package" data-bs-toggle="modal" data-bs-target="#detailModal<?= $row['id'] ?>">
              <i class="fas fa-eye me-2"></i> Lihat Detail
            </button>
          </div>
        </div>
      </div>
      <?php 
          endwhile;
      } else {
          echo '<div class="col-12 text-center"><p>Tidak ada paket tersedia</p></div>';
      }
      ?>
    </div>
    
    <div class="text-center mt-5">
      <div class="alert alert-light border-primary py-3 px-4" style="border-left: 4px solid var(--primary); max-width: 800px; margin: 0 auto;">
        <div class="d-flex align-items-center">
          <div class="flex-shrink-0 me-3">
            <i class="fas fa-info-circle text-primary fa-2x"></i>
          </div>
          <div class="flex-grow-1 text-start">
            <h6 class="text-primary mb-2">Informasi Penting</h6>
            <p class="mb-1 text-muted"><strong>• Harga dapat berubah:</strong> Harga paket dapat berubah sewaktu-waktu.</p>
            <p class="mb-0 text-muted"><strong>• Paket perusahaan:</strong> Untuk kebutuhan corporate, tersedia skema kerja sama dan tarif khusus.</p>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- Modals untuk detail paket -->
<?php
$result->data_seek(0);
$modal_count = 0;

while($row = $result->fetch_assoc()):
    $modal_count++;
    $tindakan_data = !empty($row['tindakan_data']) ? explode('||', $row['tindakan_data']) : [];
    
    $grouped_tindakan = [];
    foreach($tindakan_data as $data) {
        if (empty($data)) continue;
        list($kategori, $nama) = explode('::', $data, 2);
        $kategori = !empty($kategori) ? $kategori : 'Lainnya';
        if (!isset($grouped_tindakan[$kategori])) {
            $grouped_tindakan[$kategori] = [];
        }
        if (!in_array($nama, $grouped_tindakan[$kategori])) {
            $grouped_tindakan[$kategori][] = $nama;
        }
    }
    
    $gambar_file = '';
    switch($row['nama_paket']) {
        case 'PAKET 1': $gambar_file = 'paket1.jpg'; break;
        case 'PAKET 2': $gambar_file = 'paket2.jpg'; break;
        case 'PAKET 3': $gambar_file = 'paket3.jpg'; break;
        case 'PAKET 4': $gambar_file = 'paket4.jpg'; break;
        case 'PAKET 5': $gambar_file = 'paket5.jpg'; break;
        case 'PAKET 6': $gambar_file = 'paket6.jpg'; break;
        default: $gambar_file = 'default.jpg';
    }
    
    $gambar_path = 'images/' . $gambar_file;
    $full_path = $_SERVER['DOCUMENT_ROOT'] . '/emcu/' . $gambar_path;
    $gambar_exists = file_exists($full_path);
?>
<!-- Modal <?= $modal_count ?> - Desain Elegan Minimalis -->
<div class="modal fade" id="detailModal<?= $row['id'] ?>" tabindex="-1" aria-labelledby="detailModalLabel<?= $row['id'] ?>" aria-hidden="true">
  <div class="modal-dialog modal-lg">
    <div class="modal-content" style="border-radius: 16px; border: none; box-shadow: 0 20px 60px rgba(0,0,0,0.15);">
      <!-- Header Sederhana -->
      <div class="modal-header" style="border-bottom: 2px solid #f0f0f0; padding: 20px 30px;">
        <h5 class="modal-title" style="color: #2c3e50; font-weight: 600; font-size: 1.2rem;">
          <i class="fas fa-file-medical" style="color: #1a5276; margin-right: 10px;"></i>
          <?= htmlspecialchars($row['nama_paket']) ?>
        </h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      
      <div class="modal-body" style="padding: 30px;">
        <!-- Layout 2 Kolom -->
        <div class="row g-4">
          <!-- Kolom Kiri: Gambar -->
          <div class="col-md-5">
            <div style="background: #f8f9fa; border-radius: 12px; overflow: hidden;">
              <?php if ($gambar_exists): ?>
                <div style="width: 100%; padding-bottom: 100%; position: relative; background: #ffffff;">
                  <img src="/emcu/<?= $gambar_path ?>" 
                       alt="<?= htmlspecialchars($row['nama_paket']) ?>" 
                       style="position: absolute; top: 0; left: 0; width: 100%; height: 100%; object-fit: cover;">
                </div>
              <?php else: ?>
                <div style="width: 100%; padding-bottom: 100%; position: relative; background: #f0f0f0;">
                  <div style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); text-align: center;">
                    <i class="fas fa-image" style="font-size: 3rem; color: #bdc3c7;"></i>
                    <p style="color: #95a5a6; margin-top: 10px; font-size: 0.9rem;">Gambar tidak tersedia</p>
                  </div>
                </div>
              <?php endif; ?>
            </div>
            
            <!-- Harga -->
            <div style="margin-top: 20px; padding: 15px 20px; background: #f8f9fa; border-radius: 10px;">
              <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                  <span style="color: #7f8c8d; font-size: 0.85rem;">Harga Paket</span>
                  <h4 style="color: #1a5276; font-weight: 700; margin: 5px 0 0 0;">
                    Rp <?= number_format($row['harga'], 0, ',', '.') ?>
                  </h4>
                </div>
                <span style="background: #1a5276; color: white; padding: 6px 16px; border-radius: 20px; font-size: 0.8rem; font-weight: 500;">
                  Per Orang
                </span>
              </div>
            </div>
          </div>
          
          <!-- Kolom Kanan: Detail -->
          <div class="col-md-7">
            <!-- Badge Waktu Hasil -->
            <div style="margin-bottom: 15px;">
              <span style="background: #3498db; color: white; padding: 4px 14px; border-radius: 20px; font-size: 0.75rem; font-weight: 500;">
                <i class="fas fa-clock" style="margin-right: 5px;"></i> Hasil 3-7 Hari
              </span>
            </div>
            
            <!-- Deskripsi -->
            <p style="color: #5d6d7e; font-size: 0.95rem; line-height: 1.6; margin-bottom: 20px;">
              Paket medical check-up komprehensif dengan pemeriksaan lengkap resmi PJK3 Kemenaker.
            </p>
            
            <!-- Fitur Paket -->
            <div style="margin-bottom: 20px;">
              <h6 style="color: #2c3e50; font-weight: 600; font-size: 0.95rem; margin-bottom: 12px;">
                <i class="fas fa-check-circle" style="color: #1a5276; margin-right: 8px;"></i>Fitur Paket
              </h6>
              <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 8px;">
                <div style="display: flex; align-items: center; font-size: 0.85rem; color: #2c3e50;">
                  <i class="fas fa-utensils" style="color: #1a5276; width: 20px; margin-right: 8px;"></i>
                  Free Snack
                </div>
                <div style="display: flex; align-items: center; font-size: 0.85rem; color: #2c3e50;">
                  <i class="fas fa-file-pdf" style="color: #1a5276; width: 20px; margin-right: 8px;"></i>
                  Laporan Digital
                </div>
                <div style="display: flex; align-items: center; font-size: 0.85rem; color: #2c3e50;">
                  <i class="fas fa-print" style="color: #1a5276; width: 20px; margin-right: 8px;"></i>
                  Cetak Hasil
                </div>
              </div>
            </div>
            
            <!-- Daftar Pemeriksaan -->
            <div>
              <h6 style="color: #2c3e50; font-weight: 600; font-size: 0.95rem; margin-bottom: 12px;">
                <i class="fas fa-stethoscope" style="color: #1a5276; margin-right: 8px;"></i>Daftar Pemeriksaan
                <span style="background: #eaf2f8; color: #1a5276; padding: 2px 12px; border-radius: 20px; font-size: 0.75rem; margin-left: 8px;">
                  <?= count($tindakan_data) ?> Item
                </span>
              </h6>
              
              <?php if (!empty($grouped_tindakan)): ?>
                <?php $first = true; foreach($grouped_tindakan as $kategori => $items): ?>
                <div style="border: 1px solid #ecf0f1; border-radius: 8px; margin-bottom: 8px; overflow: hidden;">
                  <div style="cursor: pointer; padding: 10px 15px; background: #fafbfc;" data-bs-toggle="collapse" data-bs-target="#collapse<?= $row['id'] . str_replace(' ', '_', $kategori) ?>" aria-expanded="<?= $first ? 'true' : 'false' ?>">
                    <div style="display: flex; justify-content: space-between; align-items: center;">
                      <span style="font-weight: 500; color: #2c3e50; font-size: 0.85rem;">
                        <i class="fas fa-folder-open" style="color: #1a5276; margin-right: 8px;"></i><?= htmlspecialchars($kategori) ?>
                      </span>
                      <span>
                        <span style="background: #eaf2f8; color: #1a5276; padding: 2px 10px; border-radius: 20px; font-size: 0.7rem; margin-right: 8px;"><?= count($items) ?></span>
                        <i class="fas fa-chevron-down" style="font-size: 0.7rem; color: #95a5a6;"></i>
                      </span>
                    </div>
                  </div>
                  <div id="collapse<?= $row['id'] . str_replace(' ', '_', $kategori) ?>" class="collapse <?= $first ? 'show' : '' ?>">
                    <div style="padding: 8px 15px 12px 15px; background: white;">
                      <?php foreach($items as $item): ?>
                      <div style="display: flex; align-items: center; padding: 4px 0; border-bottom: 1px solid #f0f0f0; font-size: 0.85rem; color: #2c3e50;">
                        <i class="fas fa-check" style="color: #27ae60; width: 18px; font-size: 0.7rem; margin-right: 8px;"></i>
                        <?= htmlspecialchars($item) ?>
                      </div>
                      <?php endforeach; ?>
                    </div>
                  </div>
                </div>
                <?php $first = false; endforeach; ?>
              <?php else: ?>
                <div style="background: #f8f9fa; padding: 15px; border-radius: 8px; color: #5d6d7e; font-size: 0.9rem;">
                  <i class="fas fa-info-circle" style="color: #3498db; margin-right: 8px;"></i>
                  Paket ini mencakup pemeriksaan dasar Medical Check Up.
                </div>
              <?php endif; ?>
            </div>
          </div>
        </div>
        
        <!-- Informasi Tambahan -->
        <div style="margin-top: 25px; padding-top: 20px; border-top: 2px solid #f0f0f0; display: grid; grid-template-columns: repeat(3, 1fr); gap: 15px;">
          <div style="text-align: center;">
            <i class="fas fa-clock" style="color: #1a5276; font-size: 1.1rem;"></i>
            <div style="color: #5d6d7e; font-size: 0.8rem; margin-top: 4px;">Waktu: 2-3 Jam</div>
          </div>
          <div style="text-align: center;">
            <i class="fas fa-file-medical-alt" style="color: #1a5276; font-size: 1.1rem;"></i>
            <div style="color: #5d6d7e; font-size: 0.8rem; margin-top: 4px;">Hasil: 3-7 Hari</div>
          </div>
          <div style="text-align: center;">
            <i class="fas fa-headset" style="color: #1a5276; font-size: 1.1rem;"></i>
            <div style="color: #5d6d7e; font-size: 0.8rem; margin-top: 4px;">Konsultasi Termasuk</div>
          </div>
        </div>
      </div>
      
      <div class="modal-footer" style="border-top: 2px solid #f0f0f0; padding: 15px 30px;">
        <button type="button" class="btn" style="background: #f8f9fa; color: #2c3e50; border: 1px solid #dee2e6; padding: 8px 24px; border-radius: 8px; font-weight: 500;" data-bs-dismiss="modal">
          <i class="fas fa-times" style="margin-right: 8px;"></i>Tutup
        </button>
        <a href="login.php?paket_id=<?= $row['id'] ?>" class="btn" style="background: #1a5276; color: white; padding: 8px 28px; border-radius: 8px; font-weight: 500;">
          <i class="fas fa-calendar-check" style="margin-right: 8px;"></i>Daftar Sekarang
        </a>
      </div>
    </div>
  </div>
</div>
<?php endwhile; ?>

<?php $koneksi->close(); ?>
