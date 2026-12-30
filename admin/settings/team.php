<?php
/**
 * JCC.LK - Admin "Our Team" Showcase Management
 * Add/edit/reorder/toggle/delete public team profiles (Leadership, Drivers, Conductors,
 * Operations, Technical & Support) with optional 1-click import from internal `staff`.
 * Keeps private HR records (NIC, EPF/ETF, Salary, License) strictly private!
 */
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';
require_permission('website.manage');

$pageTitle = 'Our Team Management';
$pdo = db();
$buses = BusModel::allBuses(false);
$staffRows = $pdo->query("SELECT id, employee_code, full_name, position, staff_type, phone, photo_path FROM staff WHERE employment_status='active' ORDER BY staff_type, full_name")->fetchAll();

const TEAM_CATS = [
    'leadership' => 'Leadership & Management',
    'driver'     => 'Bus Drivers',
    'conductor'  => 'Bus Conductors',
    'operations' => 'Operations & Dispatch',
    'technical'  => 'Mechanics & Technical',
    'support'    => 'Customer Support',
];

function save_team_photo(array $file): ?string
{
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return null;
    }
    if ((int)($file['size'] ?? 0) > 6 * 1024 * 1024) {
        throw new RuntimeException('Team photo must be 6 MB or smaller.');
    }
    $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
        throw new RuntimeException('Allowed photo formats: JPG, PNG, WEBP.');
    }
    $dir = ROOT_PATH . '/uploads/team';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $fname = 'team_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $fname)) {
        throw new RuntimeException('Failed to upload team photo.');
    }
    return 'uploads/team/' . $fname;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = (string)($_POST['action'] ?? '');
    $id = (int)($_POST['team_id'] ?? 0);
    try {
        if ($action === 'save') {
            $name   = mb_substr(trim((string)($_POST['full_name'] ?? '')), 0, 150);
            $role   = mb_substr(trim((string)($_POST['role_title'] ?? '')), 0, 120);
            $rawCat = (string)($_POST['category'] ?? 'driver');
            $cat    = array_key_exists($rawCat, TEAM_CATS) ? $rawCat : 'driver';
            $staffId= !empty($_POST['staff_id']) ? (int)$_POST['staff_id'] : null;
            $busId  = !empty($_POST['bus_id']) ? (int)$_POST['bus_id'] : null;
            $expRaw = trim((string)($_POST['experience_years'] ?? ''));
            $exp    = $expRaw !== '' ? max(0, min(60, (int)$expRaw)) : null;
            $langs  = mb_substr(trim((string)($_POST['languages'] ?? '')), 0, 100) ?: null;
            $phone  = mb_substr(trim((string)($_POST['public_phone'] ?? '')), 0, 40) ?: null;
            $bio    = trim((string)($_POST['bio'] ?? '')) ?: null;
            $order  = (int)($_POST['display_order'] ?? 10);
            $feat   = !empty($_POST['is_featured']) ? 1 : 0;
            $active = !empty($_POST['is_active']) ? 1 : 0;
            $existingPhoto = trim((string)($_POST['existing_photo'] ?? '')) ?: null;

            if ($name === '' || $role === '') {
                throw new RuntimeException('Full Name and Role Title are required.');
            }

            $uploaded = (!empty($_FILES['photo']) && ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE)
                ? save_team_photo($_FILES['photo'])
                : null;

            if ($id > 0) {
                $curSt = $pdo->prepare('SELECT * FROM team_members WHERE id=? LIMIT 1');
                $curSt->execute([$id]);
                $cur = $curSt->fetch();
                if (!$cur) throw new RuntimeException('Team member not found.');
                $photoPath = $uploaded ?: ($existingPhoto ?: $cur['photo_path']);
                $pdo->prepare(
                    'UPDATE team_members
                     SET staff_id=?, full_name=?, role_title=?, category=?, bus_id=?, experience_years=?,
                         languages=?, public_phone=?, bio=?, photo_path=?, display_order=?, is_featured=?, is_active=?
                     WHERE id=?'
                )->execute([$staffId, $name, $role, $cat, $busId, $exp, $langs, $phone, $bio, $photoPath, $order, $feat, $active, $id]);
                audit_log('update_team_member', 'team', $id, $cur, ['name' => $name, 'role' => $role, 'cat' => $cat]);
                set_flash('success', "Team member \"$name\" updated.");
            } else {
                $photoPath = $uploaded ?: $existingPhoto;
                $pdo->prepare(
                    'INSERT INTO team_members
                     (staff_id, full_name, role_title, category, bus_id, experience_years,
                      languages, public_phone, bio, photo_path, display_order, is_featured, is_active)
                     VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)'
                )->execute([$staffId, $name, $role, $cat, $busId, $exp, $langs, $phone, $bio, $photoPath, $order, $feat, $active]);
                $newId = (int)$pdo->lastInsertId();
                audit_log('create_team_member', 'team', $newId, null, ['name' => $name, 'role' => $role, 'cat' => $cat]);
                set_flash('success', "Team member \"$name\" added to Our Team.");
            }
            redirect('admin/settings/team.php');
        }

        if ($action === 'toggle' && $id > 0) {
            $pdo->prepare('UPDATE team_members SET is_active = IF(is_active=1, 0, 1) WHERE id=?')->execute([$id]);
            audit_log('toggle_team_member', 'team', $id);
            set_flash('success', 'Visibility updated.');
            redirect('admin/settings/team.php');
        }

        if ($action === 'delete' && $id > 0) {
            $curSt = $pdo->prepare('SELECT * FROM team_members WHERE id=? LIMIT 1');
            $curSt->execute([$id]);
            $cur = $curSt->fetch();
            if ($cur) {
                $pdo->prepare('DELETE FROM team_members WHERE id=?')->execute([$id]);
                audit_log('delete_team_member', 'team', $id, $cur, null);
                set_flash('success', "Team member \"{$cur['full_name']}\" deleted.");
            }
            redirect('admin/settings/team.php');
        }
    } catch (Throwable $e) {
        set_flash('danger', $e->getMessage());
    }
}

$rows = $pdo->query(
    'SELECT t.*, b.bus_code, b.registration_no
     FROM team_members t
     LEFT JOIN buses b ON b.id = t.bus_id
     ORDER BY t.display_order ASC, t.category ASC, t.id ASC'
)->fetchAll();

$kTotal = count($rows);
$kActive = count(array_filter($rows, static fn($r) => (int)$r['is_active'] === 1));
$kCrew = count(array_filter($rows, static fn($r) => in_array($r['category'], ['driver', 'conductor'], true)));
$kLead = count(array_filter($rows, static fn($r) => $r['category'] === 'leadership'));

require dirname(__DIR__) . '/includes/header.php';
?>
<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3"><div class="kpi-card accent-navy"><div class="kpi-label">Total Team Profiles</div><div class="kpi-value fs-4"><?= $kTotal ?></div></div></div>
    <div class="col-6 col-xl-3"><div class="kpi-card accent-green"><div class="kpi-label">Visible on Website</div><div class="kpi-value fs-4 text-success"><?= $kActive ?></div></div></div>
    <div class="col-6 col-xl-3"><div class="kpi-card accent-indigo"><div class="kpi-label">Drivers &amp; Conductors</div><div class="kpi-value fs-4"><?= $kCrew ?></div></div></div>
    <div class="col-6 col-xl-3"><div class="kpi-card accent-gold"><div class="kpi-label">Leadership &amp; Mgmt</div><div class="kpi-value fs-4"><?= $kLead ?></div></div></div>
</div>

<div class="erp-panel">
    <div class="erp-panel-header flex-wrap gap-2">
        <div>
            <h6 class="mb-0"><i class="fa-solid fa-people-group text-primary me-2"></i>Public "Our Team" Showcase</h6>
            <small class="text-muted">Private HR data (NIC, EPF/ETF, Salary, Licenses) is never shown on the public website.</small>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="<?= e(url('team.php')) ?>" target="_blank" class="btn btn-sm btn-outline-primary fw-semibold"><i class="fa-solid fa-arrow-up-right-from-square me-1"></i>Preview Our Team Page</a>
            <button type="button" class="btn btn-sm btn-primary fw-bold" id="btnAddTeam" data-bs-toggle="modal" data-bs-target="#teamModal"><i class="fa-solid fa-plus me-1"></i>Add Team Member</button>
        </div>
    </div>
    <div class="table-responsive">
        <table class="table table-erp table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th style="width:60px">Order</th>
                    <th>Member</th>
                    <th>Category</th>
                    <th>Assigned Bus</th>
                    <th>Experience</th>
                    <th class="text-center">Public</th>
                    <th class="text-center" style="width:130px">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$rows): ?>
                    <tr><td colspan="7" class="text-center py-5 text-muted">No team members added yet. Click <strong>+ Add Team Member</strong> (or import from existing Drivers/Conductors inside the form).</td></tr>
                <?php else: foreach ($rows as $r):
                    $hasPhoto = !empty($r['photo_path']) && is_file(ROOT_PATH . '/' . $r['photo_path']);
                    $initials = strtoupper(mb_substr(trim((string)$r['full_name']), 0, 2));
                    $j = json_encode([
                        'id' => (int)$r['id'],
                        'staff_id' => $r['staff_id'] ?? '',
                        'full_name' => $r['full_name'],
                        'role_title' => $r['role_title'],
                        'category' => $r['category'],
                        'bus_id' => $r['bus_id'] ?? '',
                        'experience_years' => $r['experience_years'] ?? '',
                        'languages' => $r['languages'] ?? '',
                        'public_phone' => $r['public_phone'] ?? '',
                        'bio' => $r['bio'] ?? '',
                        'photo_path' => $r['photo_path'] ?? '',
                        'photo_url' => $hasPhoto ? url($r['photo_path']) : '',
                        'display_order' => (int)$r['display_order'],
                        'is_featured' => (int)$r['is_featured'],
                        'is_active' => (int)$r['is_active'],
                    ], JSON_HEX_APOS | JSON_HEX_QUOT);
                ?>
                    <tr>
                        <td class="text-center fw-bold text-muted">#<?= (int)$r['display_order'] ?></td>
                        <td>
                            <div class="d-flex align-items-center gap-3">
                                <?php if ($hasPhoto): ?>
                                    <img src="<?= e(url($r['photo_path'])) ?>" alt="<?= e($r['full_name']) ?>" class="rounded-circle object-fit-cover border" style="width:44px;height:44px">
                                <?php else: ?>
                                    <div class="rounded-circle bg-primary-subtle text-primary fw-bold d-flex align-items-center justify-content-center border" style="width:44px;height:44px;font-size:.82rem"><?= e($initials) ?></div>
                                <?php endif; ?>
                                <div>
                                    <div class="fw-bold"><?= e($r['full_name']) ?> <?php if ((int)$r['is_featured'] === 1): ?><span class="badge bg-warning text-dark ms-1" style="font-size:.62rem"><i class="fa-solid fa-star"></i></span><?php endif; ?></div>
                                    <div class="small text-muted"><?= e($r['role_title']) ?></div>
                                </div>
                            </div>
                        </td>
                        <td><span class="badge bg-light text-dark border"><?= e(TEAM_CATS[$r['category']] ?? ucfirst($r['category'])) ?></span></td>
                        <td class="small"><?= $r['bus_code'] ? e($r['bus_code'] . ' • ' . $r['registration_no']) : '<span class="text-muted">All / Corporate</span>' ?></td>
                        <td class="small"><?= $r['experience_years'] !== null ? ((int)$r['experience_years'] . ' yrs') : '—' ?></td>
                        <td class="text-center">
                            <form method="post" class="d-inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="toggle">
                                <input type="hidden" name="team_id" value="<?= (int)$r['id'] ?>">
                                <button type="submit" class="btn btn-sm py-0 px-2 <?= (int)$r['is_active'] === 1 ? 'btn-success' : 'btn-outline-secondary' ?>" title="Toggle visibility">
                                    <?= (int)$r['is_active'] === 1 ? 'Visible' : 'Hidden' ?>
                                </button>
                            </form>
                        </td>
                        <td class="text-center text-nowrap">
                            <button type="button" class="btn btn-sm btn-outline-primary py-0 px-2 btn-tm-edit" data-tm='<?= $j ?>' title="Edit"><i class="fa-solid fa-pen"></i></button>
                            <form method="post" class="d-inline" onsubmit="return confirm('Remove <?= e($r['full_name']) ?> from Our Team?')">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="team_id" value="<?= (int)$r['id'] ?>">
                                <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-2" title="Delete"><i class="fa-solid fa-trash"></i></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ADD / EDIT TEAM MEMBER MODAL -->
<div class="modal fade" id="teamModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="post" enctype="multipart/form-data" class="modal-content">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="team_id" id="tmId" value="0">
            <input type="hidden" name="existing_photo" id="tmExistingPhoto" value="">
            <div class="modal-header bg-dark text-white">
                <h6 class="modal-title fw-bold" id="tmTitle"><i class="fa-solid fa-user-plus text-warning me-2"></i>Add Team Member</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body row g-3">
                <div class="col-12">
                    <label class="form-label small fw-bold text-primary"><i class="fa-solid fa-bolt me-1"></i>Quick Import from Existing Staff / Drivers / Conductors (Optional)</label>
                    <select name="staff_id" id="tmStaff" class="form-select form-select-sm">
                        <option value="">-- Enter Manually or Pick Staff Member to Auto-Fill --</option>
                        <?php foreach ($staffRows as $sr):
                            $catMap = match ($sr['staff_type']) {
                                'super_admin','admin','manager','accountant' => 'leadership',
                                'driver' => 'driver',
                                'conductor' => 'conductor',
                                'mechanic' => 'technical',
                                'customer_support' => 'support',
                                default => 'operations',
                            };
                        ?>
                            <option value="<?= (int)$sr['id'] ?>"
                                data-name="<?= e($sr['full_name']) ?>"
                                data-role="<?= e($sr['position']) ?>"
                                data-cat="<?= e($catMap) ?>"
                                data-photo="<?= e($sr['photo_path'] ?? '') ?>"
                                data-photo-url="<?= e(!empty($sr['photo_path']) && is_file(ROOT_PATH . '/' . $sr['photo_path']) ? url($sr['photo_path']) : '') ?>">
                                <?= e($sr['employee_code'] . ' — ' . $sr['full_name'] . ' (' . $sr['position'] . ')') ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-bold">Full Name *</label>
                    <input type="text" name="full_name" id="tmName" class="form-control" required placeholder="e.g. N.A.P.C.M. Jayathissa">
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-bold">Role / Designation *</label>
                    <input type="text" name="role_title" id="tmRole" class="form-control" required placeholder="e.g. Managing Director / Senior Driver">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-bold">Category *</label>
                    <select name="category" id="tmCat" class="form-select">
                        <?php foreach (TEAM_CATS as $ck => $cl): ?>
                            <option value="<?= $ck ?>"><?= e($cl) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-bold">Assigned Bus (Optional)</label>
                    <select name="bus_id" id="tmBus" class="form-select">
                        <option value="">Corporate / All</option>
                        <?php foreach ($buses as $b): ?>
                            <option value="<?= (int)$b['id'] ?>"><?= e($b['bus_code'] . ' – ' . $b['registration_no']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-bold">Experience (Years)</label>
                    <input type="number" name="experience_years" id="tmExp" class="form-control" min="0" max="60" placeholder="e.g. 8">
                </div>
                <div class="col-md-5">
                    <label class="form-label small fw-bold">Languages</label>
                    <input type="text" name="languages" id="tmLangs" class="form-control" value="Sinhala, English" placeholder="Sinhala, Tamil, English">
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-bold">Public Contact (Optional)</label>
                    <input type="text" name="public_phone" id="tmPhone" class="form-control" placeholder="Leave blank for hotline">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-bold">Display Order</label>
                    <input type="number" name="display_order" id="tmOrder" class="form-control" value="10">
                </div>
                <div class="col-md-7">
                    <label class="form-label small fw-bold">Short Bio / Introduction</label>
                    <textarea name="bio" id="tmBio" class="form-control" rows="3" placeholder="Brief introduction shown on the Our Team card..."></textarea>
                </div>
                <div class="col-md-5">
                    <label class="form-label small fw-bold">Profile Photo (JPG / PNG / WEBP)</label>
                    <input type="file" name="photo" id="tmPhoto" class="form-control" accept="image/*">
                    <div id="tmPhotoPreview" class="mt-2 small text-muted"></div>
                </div>
                <div class="col-12 d-flex flex-wrap gap-4">
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="is_active" id="tmActive" checked>
                        <label class="form-check-label small fw-semibold" for="tmActive">Visible on Public Website</label>
                    </div>
                    <div class="form-check form-switch">
                        <input class="form-check-input" type="checkbox" name="is_featured" id="tmFeat">
                        <label class="form-check-label small fw-semibold" for="tmFeat">Featured Member (Star Badge)</label>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary fw-bold"><i class="fa-solid fa-save me-1"></i>Save Member</button>
            </div>
        </form>
    </div>
</div>

<script>
(() => {
    const resetModal = () => {
        document.getElementById('tmTitle').innerHTML = '<i class="fa-solid fa-user-plus text-warning me-2"></i>Add Team Member';
        document.getElementById('tmId').value = '0';
        document.getElementById('tmStaff').value = '';
        document.getElementById('tmName').value = '';
        document.getElementById('tmRole').value = '';
        document.getElementById('tmCat').value = 'driver';
        document.getElementById('tmBus').value = '';
        document.getElementById('tmExp').value = '';
        document.getElementById('tmLangs').value = 'Sinhala, English';
        document.getElementById('tmPhone').value = '';
        document.getElementById('tmOrder').value = '10';
        document.getElementById('tmBio').value = '';
        document.getElementById('tmExistingPhoto').value = '';
        document.getElementById('tmPhotoPreview').innerHTML = '';
        document.getElementById('tmActive').checked = true;
        document.getElementById('tmFeat').checked = false;
    };
    document.getElementById('btnAddTeam')?.addEventListener('click', resetModal);
    document.getElementById('tmStaff')?.addEventListener('change', e => {
        const opt = e.target.selectedOptions[0];
        if (!opt || !opt.value) return;
        document.getElementById('tmName').value = opt.dataset.name || '';
        document.getElementById('tmRole').value = opt.dataset.role || '';
        if (opt.dataset.cat) document.getElementById('tmCat').value = opt.dataset.cat;
        document.getElementById('tmExistingPhoto').value = opt.dataset.photo || '';
        document.getElementById('tmPhotoPreview').innerHTML = opt.dataset.photoUrl
            ? `<img src="${opt.dataset.photoUrl}" class="rounded border" style="max-height:72px"> <span class="ms-1">Imported staff photo</span>`
            : 'No staff photo on file — upload one above if desired.';
    });
    document.querySelectorAll('.btn-tm-edit').forEach(btn => {
        btn.addEventListener('click', () => {
            const t = JSON.parse(btn.dataset.tm);
            document.getElementById('tmTitle').innerHTML = '<i class="fa-solid fa-pen text-warning me-2"></i>Edit ' + t.full_name;
            document.getElementById('tmId').value = t.id;
            document.getElementById('tmStaff').value = t.staff_id || '';
            document.getElementById('tmName').value = t.full_name;
            document.getElementById('tmRole').value = t.role_title;
            document.getElementById('tmCat').value = t.category;
            document.getElementById('tmBus').value = t.bus_id || '';
            document.getElementById('tmExp').value = t.experience_years ?? '';
            document.getElementById('tmLangs').value = t.languages || '';
            document.getElementById('tmPhone').value = t.public_phone || '';
            document.getElementById('tmOrder').value = t.display_order;
            document.getElementById('tmBio').value = t.bio || '';
            document.getElementById('tmExistingPhoto').value = t.photo_path || '';
            document.getElementById('tmPhotoPreview').innerHTML = t.photo_url
                ? `<img src="${t.photo_url}" class="rounded border" style="max-height:72px">`
                : 'No photo attached yet.';
            document.getElementById('tmActive').checked = +t.is_active === 1;
            document.getElementById('tmFeat').checked = +t.is_featured === 1;
            bootstrap.Modal.getOrCreateInstance(document.getElementById('teamModal')).show();
        });
    });
})();
</script>
<?php require dirname(__DIR__) . '/includes/footer.php'; ?>
