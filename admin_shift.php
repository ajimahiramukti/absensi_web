<?php
// File: admin_shift.php
require 'auth_check.php';
checkRole(['admin']);
require 'config.php';

$message = $_GET['msg'] ?? '';

// Pastikan tabel shifts ada
$create_sql = "CREATE TABLE IF NOT EXISTS shifts (
    id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
    nama_shift VARCHAR(100) NOT NULL,
    jam_masuk TIME NOT NULL,
    jam_pulang TIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
$conn->query($create_sql);

// Pastikan tabel penugasan shift ada
$create_assign_sql = "CREATE TABLE IF NOT EXISTS shift_assignments (
    id INT(11) NOT NULL AUTO_INCREMENT PRIMARY KEY,
    user_id INT(11) NOT NULL,
    shift_id INT(11) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY (user_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (shift_id) REFERENCES shifts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";
$conn->query($create_assign_sql);

// Handle tambah shift
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tambah_shift'])) {
    $nama = trim($_POST['nama_shift'] ?? '');
    $jam_masuk = $_POST['jam_masuk'] ?? '';
    $jam_pulang = $_POST['jam_pulang'] ?? '';

    if (empty($nama) || empty($jam_masuk) || empty($jam_pulang)) {
        $message = 'Semua field harus diisi.';
    } else {
        $stmt = $conn->prepare("INSERT INTO shifts (nama_shift, jam_masuk, jam_pulang) VALUES (?, ?, ?)");
        if ($stmt) {
            $stmt->bind_param('sss', $nama, $jam_masuk, $jam_pulang);
            if ($stmt->execute()) {
                $message = 'Shift berhasil ditambahkan.';
            } else {
                $message = 'Gagal menambahkan shift.';
            }
            $stmt->close();
        } else {
            $message = 'Gagal menyiapkan query: ' . $conn->error;
        }
    }
    header('Location: admin_shift.php?msg=' . urlencode($message));
    exit();
}

// Handle hapus shift
if (isset($_GET['action']) && $_GET['action'] == 'delete' && isset($_GET['id'])) {
    $id = (int)$_GET['id'];
    $stmt = $conn->prepare("DELETE FROM shifts WHERE id = ?");
    $stmt->bind_param('i', $id);
    if ($stmt->execute()) {
        $message = 'Shift berhasil dihapus.';
    } else {
        $message = 'Gagal menghapus shift.';
    }
    $stmt->close();
    header('Location: admin_shift.php?msg=' . urlencode($message));
    exit();
}

// Handle penugasan shift ke karyawan
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['assign_shifts'])) {
    $assignments = $_POST['assign'] ?? [];
    // assign is an array keyed by user_id => shift_id (or empty)
    foreach ($assignments as $user_id => $shift_id_raw) {
        $user_id = (int)$user_id;
        $shift_id = $shift_id_raw === '' ? null : (int)$shift_id_raw;

        if ($shift_id === null) {
            // hapus assignment jika ada
            $del = $conn->prepare("DELETE FROM shift_assignments WHERE user_id = ?");
            $del->bind_param('i', $user_id);
            $del->execute();
            $del->close();
        } else {
            // cek ada tidak
            $chk = $conn->prepare("SELECT id FROM shift_assignments WHERE user_id = ?");
            $chk->bind_param('i', $user_id);
            $chk->execute();
            $res = $chk->get_result();
            if ($res && $res->num_rows > 0) {
                // update
                $upd = $conn->prepare("UPDATE shift_assignments SET shift_id = ? WHERE user_id = ?");
                $upd->bind_param('ii', $shift_id, $user_id);
                $upd->execute();
                $upd->close();
            } else {
                // insert
                $ins = $conn->prepare("INSERT INTO shift_assignments (user_id, shift_id) VALUES (?, ?)");
                $ins->bind_param('ii', $user_id, $shift_id);
                $ins->execute();
                $ins->close();
            }
            $chk->close();
        }
    }
    $message = 'Penugasan shift berhasil disimpan.';
    header('Location: admin_shift.php?msg=' . urlencode($message));
    exit();
}

$shifts = $conn->query("SELECT * FROM shifts ORDER BY id ASC");
// Ambil daftar pegawai
$pegawai_q = $conn->query("SELECT id, nama, username FROM users WHERE role = 'pegawai' ORDER BY nama ASC");
// Ambil assignment saat ini
$assign_q = $conn->query("SELECT user_id, shift_id FROM shift_assignments");
$assign_map = [];
if ($assign_q) {
    while ($a = $assign_q->fetch_assoc()) {
        $assign_map[$a['user_id']] = $a['shift_id'];
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengaturan Shift</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .modal { display: none; position: fixed; z-index: 10000; left: 0; top: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.5); }
        .modal-content { background: #fff; max-width: 480px; margin: 80px auto; padding: 20px; border-radius: 8px; }
        .form-group { margin-bottom: 12px; }
        .form-control { padding: 8px 10px; width: 100%; box-sizing: border-box; border: 1px solid #ccc; border-radius: 6px; }
        .btn { padding: 8px 12px; border-radius: 6px; text-decoration: none; cursor: pointer; }
        .btn-primary { background: #007bff; color: white; border: none; }
        .btn-danger { background: #dc3545; color: white; border: none; }
        .table { width: 100%; border-collapse: collapse; }
        .table th, .table td { padding: 10px; border: 1px solid #eee; text-align: left; }
        .assign-card { margin-top: 20px; padding: 12px; border-radius: 8px; background: #f8f9fa; }
        .small-note { font-size: 0.9em; color: #666; }
    </style>
</head>
<body>
    <?php include 'admin_sidebar.php'; ?>

    <div class="content">
        <div class="navbar"><h2>Pengaturan Shift</h2></div>

        <h1>Kelola Shift Kerja</h1>

        <?php if (!empty($message)): ?>
            <div class="card" style="background:#d1ecf1; color:#0c5460; padding:10px; margin-bottom:12px; border-radius:6px;">
                <?= htmlspecialchars($message) ?>
            </div>
        <?php endif; ?>

        <div class="card">
            <button id="openTambah" class="btn btn-primary">+ Tambah Shift</button>
            <p style="margin-top:12px;">Daftar shift yang tersedia. Gunakan tombol tambah untuk menambahkan shift baru.</p>

            <div style="margin-top:12px; overflow-x:auto;">
                <table class="table">
                    <thead>
                        <tr><th>ID</th><th>Nama Shift</th><th>Jam Masuk</th><th>Jam Pulang</th><th>Aksi</th></tr>
                    </thead>
                    <tbody>
                        <?php if ($shifts && $shifts->num_rows > 0): ?>
                            <?php while($r = $shifts->fetch_assoc()): ?>
                                <tr>
                                    <td><?= $r['id'] ?></td>
                                    <td><?= htmlspecialchars($r['nama_shift']) ?></td>
                                    <td><?= htmlspecialchars($r['jam_masuk']) ?></td>
                                    <td><?= htmlspecialchars($r['jam_pulang']) ?></td>
                                    <td>
                                        <a href="?action=delete&id=<?= $r['id'] ?>" class="btn btn-danger" onclick="return confirm('Hapus shift ini?')">Hapus</a>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr><td colspan="5">Belum ada data shift.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <div class="assign-card">
                <h3>Penugasan Shift ke Karyawan</h3>
                <p class="small-note">Pilih shift untuk masing-masing karyawan. Pilih "-" untuk tidak menetapkan shift.</p>
                <form method="POST">
                    <input type="hidden" name="assign_shifts" value="1">
                    <div style="overflow-x:auto;">
                        <table class="table">
                            <thead><tr><th>Nama</th><th>Username</th><th>Shift</th></tr></thead>
                            <tbody>
                                <?php if ($pegawai_q && $pegawai_q->num_rows > 0): ?>
                                    <?php
                                    // Build shift options
                                    $shift_options = ['' => '-'];
                                    $shifts2 = $conn->query("SELECT id, nama_shift, jam_masuk, jam_pulang FROM shifts ORDER BY id ASC");
                                    while ($s = $shifts2->fetch_assoc()) {
                                        $shift_options[$s['id']] = $s['nama_shift'] . ' (' . $s['jam_masuk'] . '-' . $s['jam_pulang'] . ')';
                                    }
                                    ?>
                                    <?php while($p = $pegawai_q->fetch_assoc()): ?>
                                        <tr>
                                            <td><?= htmlspecialchars($p['nama']) ?></td>
                                            <td><?= htmlspecialchars($p['username']) ?></td>
                                            <td>
                                                <select name="assign[<?= $p['id'] ?>]" class="form-control">
                                                    <?php foreach ($shift_options as $id => $label): ?>
                                                        <option value="<?= $id ?>" <?= (isset($assign_map[$p['id']]) && $assign_map[$p['id']] == $id) ? 'selected' : '' ?>><?= htmlspecialchars($label) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </td>
                                        </tr>
                                    <?php endwhile; ?>
                                <?php else: ?>
                                    <tr><td colspan="3">Tidak ada karyawan.</td></tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <div style="text-align:right; margin-top:12px;">
                        <button type="submit" class="btn btn-primary">Simpan Penugasan</button>
                    </div>
                </form>
            </div>

        </div>
    </div>

    <div id="tambahModal" class="modal">
        <div class="modal-content">
            <h3>Tambah Shift Baru</h3>
            <form method="POST">
                <div class="form-group">
                    <label>Nama Shift</label>
                    <input type="text" name="nama_shift" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>Jam Masuk</label>
                    <input type="time" name="jam_masuk" class="form-control" required>
                </div>
                <div class="form-group">
                    <label>Jam Pulang</label>
                    <input type="time" name="jam_pulang" class="form-control" required>
                </div>
                <div style="text-align:right; margin-top:10px;">
                    <button type="button" id="cancelTambah" class="btn">Batal</button>
                    <button type="submit" name="tambah_shift" class="btn btn-primary">Simpan Shift</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        (function(){
            var modal = document.getElementById('tambahModal');
            var openBtn = document.getElementById('openTambah');
            var cancelBtn = document.getElementById('cancelTambah');
            if (!modal) return;
            openBtn.addEventListener('click', function(){ modal.style.display = 'block'; });
            cancelBtn.addEventListener('click', function(){ modal.style.display = 'none'; });
            window.addEventListener('click', function(e){ if (e.target === modal) modal.style.display = 'none'; });
        })();
    </script>
</body>
</html>