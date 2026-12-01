<?php
require_once dirname(__DIR__) . '/core/bootstrap.php';
Auth::requireRole(['owner', 'admin']);

if (Helper::isPost()) {
    Csrf::requireValid();
    try {
        $id = !empty($_POST['id']) ? (int) $_POST['id'] : null;
        $name = trim($_POST['name'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '') ?: null;
        $role = $_POST['role'] ?? 'kasir';
        $tgId = trim($_POST['telegram_user_id'] ?? '') ?: null;
        $isActive = (int) ($_POST['is_active'] ?? 1);
        $password = $_POST['password'] ?? '';

        if (!Auth::hasRole(['owner']) && $role === 'owner') {
            throw new RuntimeException('Hanya Owner yang dapat menetapkan role Owner.');
        }

        if ($id) {
            if ($password !== '') {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                Database::execute(
                    'UPDATE users SET name=?, username=?, email=?, role=?, telegram_user_id=?, is_active=?, password_hash=? WHERE id=?',
                    [$name, $username, $email, $role, $tgId, $isActive, $hash, $id]
                );
            } else {
                Database::execute(
                    'UPDATE users SET name=?, username=?, email=?, role=?, telegram_user_id=?, is_active=? WHERE id=?',
                    [$name, $username, $email, $role, $tgId, $isActive, $id]
                );
            }
            Logger::audit(Auth::id(), 'update_user', 'users', $id);
            Helper::setFlash('success', 'Pengguna berhasil diperbarui.');
        } else {
            if (strlen($password) < 6) {
                throw new InvalidArgumentException('Password minimal 6 karakter.');
            }
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $newId = Database::insert(
                'INSERT INTO users (name, username, email, password_hash, role, telegram_user_id, is_active) VALUES (?, ?, ?, ?, ?, ?, ?)',
                [$name, $username, $email, $hash, $role, $tgId, $isActive]
            );
            Logger::audit(Auth::id(), 'create_user', 'users', $newId);
            Helper::setFlash('success', 'Pengguna berhasil ditambahkan.');
        }
    } catch (Throwable $e) {
        Helper::setFlash('danger', $e->getMessage());
    }
    Helper::redirect('admin/users.php');
}

$pageTitle = 'Manajemen Pengguna';
require_once __DIR__ . '/partials/header.php';
$users = Database::fetchAll('SELECT id, name, username, email, role, telegram_user_id, is_active, last_login_at FROM users ORDER BY id ASC');
?>

<div class="d-flex justify-content-end mb-3">
    <button class="btn btn-accent btn-sm" data-bs-toggle="modal" data-bs-target="#userModal" onclick="resetUser()">+ Tambah Pengguna</button>
</div>

<div class="card card-dark p-3">
    <div class="table-responsive">
        <table class="table table-dark-custom table-hover align-middle mb-0">
            <thead>
                <tr><th>Nama</th><th>Username</th><th>Role</th><th>Telegram User ID</th><th>Status</th><th>Login Terakhir</th><th class="text-end">Aksi</th></tr>
            </thead>
            <tbody>
                <?php foreach ($users as $u): ?>
                <tr>
                    <td class="fw-semibold"><?= Helper::e($u['name']) ?></td>
                    <td class="small"><?= Helper::e($u['username']) ?></td>
                    <td><span class="badge bg-info text-dark text-uppercase"><?= Helper::e($u['role']) ?></span></td>
                    <td class="small"><?= Helper::e($u['telegram_user_id'] ? (string) $u['telegram_user_id'] : '-') ?></td>
                    <td><span class="badge <?= $u['is_active'] ? 'bg-success' : 'bg-secondary' ?>"><?= $u['is_active'] ? 'Aktif' : 'Nonaktif' ?></span></td>
                    <td class="small text-secondary"><?= $u['last_login_at'] ? date('d/m/Y H:i', strtotime($u['last_login_at'])) : '-' ?></td>
                    <td class="text-end">
                        <button class="btn btn-sm btn-outline-warning" data-bs-toggle="modal" data-bs-target="#userModal" onclick='editUser(<?= json_encode($u) ?>)'>Edit</button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="modal fade" id="userModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="post" class="modal-content">
            <?= Csrf::field() ?>
            <input type="hidden" name="id" id="uId">
            <div class="modal-header"><h5 class="modal-title" id="uTitle">Tambah Pengguna</h5><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div>
            <div class="modal-body">
                <div class="mb-2"><label class="form-label small">Nama Lengkap *</label><input type="text" name="name" id="uName" class="form-control" required></div>
                <div class="row g-2 mb-2">
                    <div class="col-6"><label class="form-label small">Username *</label><input type="text" name="username" id="uUsername" class="form-control" required></div>
                    <div class="col-6"><label class="form-label small">Role *</label>
                        <select name="role" id="uRole" class="form-select">
                            <option value="kasir">Kasir</option>
                            <option value="gudang">Gudang</option>
                            <option value="admin">Admin</option>
                            <?php if (Auth::hasRole(['owner'])): ?><option value="owner">Owner</option><?php endif; ?>
                        </select>
                    </div>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-6"><label class="form-label small">Email</label><input type="email" name="email" id="uEmail" class="form-control"></div>
                    <div class="col-6"><label class="form-label small">Telegram User ID</label><input type="number" name="telegram_user_id" id="uTgId" class="form-control" placeholder="Angka ID Telegram"></div>
                </div>
                <div class="row g-2 mb-0">
                    <div class="col-6"><label class="form-label small">Password <span id="uPassHint" class="text-secondary">(min 6)</span></label><input type="password" name="password" id="uPass" class="form-control"></div>
                    <div class="col-6"><label class="form-label small">Status</label><select name="is_active" id="uActive" class="form-select"><option value="1">Aktif</option><option value="0">Nonaktif</option></select></div>
                </div>
            </div>
            <div class="modal-footer"><button type="submit" class="btn btn-accent">Simpan</button></div>
        </form>
    </div>
</div>
<script>
function resetUser(){ document.getElementById('uTitle').textContent='Tambah Pengguna'; document.getElementById('uId').value=''; document.getElementById('uName').value=''; document.getElementById('uUsername').value=''; document.getElementById('uEmail').value=''; document.getElementById('uTgId').value=''; document.getElementById('uRole').value='kasir'; document.getElementById('uActive').value='1'; document.getElementById('uPass').required=true; document.getElementById('uPassHint').textContent='(wajib)'; }
function editUser(u){ document.getElementById('uTitle').textContent='Edit Pengguna'; document.getElementById('uId').value=u.id; document.getElementById('uName').value=u.name; document.getElementById('uUsername').value=u.username; document.getElementById('uEmail').value=u.email||''; document.getElementById('uTgId').value=u.telegram_user_id||''; document.getElementById('uRole').value=u.role; document.getElementById('uActive').value=u.is_active; document.getElementById('uPass').required=false; document.getElementById('uPassHint').textContent='(kosongkan jika tetap)'; }
</script>
<?php require_once __DIR__ . '/partials/footer.php'; ?>
