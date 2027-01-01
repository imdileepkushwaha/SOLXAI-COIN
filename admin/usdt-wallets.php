<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/usdt_wallet.php';
$pageTitle = 'USDT Wallets';

company_usdt_wallets_ensure($pdo);

if (isset($_GET['toggle'])) {
    $id = (int) $_GET['toggle'];
    $pdo->prepare("UPDATE company_usdt_wallets SET status = IF(status = 'active', 'inactive', 'active') WHERE id = ?")->execute([$id]);
    flash('success', 'Wallet status updated.');
    header('Location: usdt-wallets.php');
    exit;
}
if (isset($_GET['delete'])) {
    $id = (int) $_GET['delete'];
    $st = $pdo->prepare('SELECT qr_code FROM company_usdt_wallets WHERE id = ?');
    $st->execute([$id]);
    $old = $st->fetchColumn();
    $pdo->prepare('DELETE FROM company_usdt_wallets WHERE id = ?')->execute([$id]);
    if ($old) {
        usdt_delete_qr_file((string) $old);
    }
    flash('success', 'USDT wallet removed.');
    header('Location: usdt-wallets.php');
    exit;
}

$errors = [];
$editId = (int) ($_GET['edit'] ?? 0);
$edit = null;
if ($editId > 0) {
    $st = $pdo->prepare('SELECT * FROM company_usdt_wallets WHERE id = ?');
    $st->execute([$editId]);
    $edit = $st->fetch() ?: null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'settings') {
    $minDeposit = round(max(0.01, (float) ($_POST['usdt_min_deposit'] ?? 1)), 2);
    feature_save($pdo, 'usdt_min_deposit', (string) $minDeposit);
    foreach (array_keys(usdt_networks()) as $net) {
        feature_save($pdo, 'usdt_net_' . strtolower($net), isset($_POST['usdt_net_' . strtolower($net)]) ? '1' : '0');
    }
    flash('success', 'USDT deposit settings saved.');
    header('Location: usdt-wallets.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int) ($_POST['id'] ?? 0);
    $label = trim((string) ($_POST['label'] ?? ''));
    $network = strtoupper(trim((string) ($_POST['network'] ?? '')));
    $address = usdt_extract_address((string) ($_POST['address'] ?? ''), $network);
    $status = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';

    if ($label === '') {
        $label = usdt_network_label($network);
    }
    if (!isset(usdt_networks()[$network])) {
        $errors[] = 'Select a network.';
    }
    if (!usdt_address_ok($network, $address)) {
        $errors[] = usdt_address_error($network);
    }

    $qrPath = null;
    $up = usdt_store_qr($_FILES['qr_code'] ?? []);
    if (!$up['ok']) {
        $errors[] = $up['error'] ?? 'QR upload failed.';
    } else {
        $qrPath = $up['path'];
    }

    if (!$errors) {
        if ($id > 0) {
            $prev = $pdo->prepare('SELECT qr_code FROM company_usdt_wallets WHERE id = ?');
            $prev->execute([$id]);
            $oldQr = $prev->fetchColumn();
            $keepQr = $qrPath ?: ($oldQr ?: null);
            $pdo->prepare('UPDATE company_usdt_wallets SET label = ?, network = ?, address = ?, qr_code = ?, status = ? WHERE id = ?')
                ->execute([$label, $network, $address, $keepQr, $status, $id]);
            if ($qrPath && $oldQr && $oldQr !== $qrPath) {
                usdt_delete_qr_file((string) $oldQr);
            }
            flash('success', 'USDT wallet updated.');
            log_activity('usdt_wallet_edit', $network . ' ' . $address);
        } else {
            $pdo->prepare('INSERT INTO company_usdt_wallets (label, network, address, qr_code, status) VALUES (?, ?, ?, ?, ?)')
                ->execute([$label, $network, $address, $qrPath, $status]);
            flash('success', 'USDT wallet added. Members can scan this address to deposit.');
            log_activity('usdt_wallet_add', $network . ' ' . $address);
        }
        header('Location: usdt-wallets.php');
        exit;
    }
    $edit = [
        'id' => $id,
        'label' => $label,
        'network' => $network,
        'address' => $address,
        'status' => $status,
        'qr_code' => $edit['qr_code'] ?? null,
    ];
}

$rows = company_usdt_wallets($pdo, false);
$walletCount = count($rows);
$activeCount = 0;
foreach ($rows as $row) {
    if (($row['status'] ?? '') === 'active') {
        $activeCount++;
    }
}
$enabledNetworks = usdt_enabled_networks();
$minDeposit = usdt_min_deposit();
$isEdit = !empty($edit['id']);
$editQr = $isEdit ? usdt_qr_url($edit['qr_code'] ?? null) : null;

$icoWallet = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="2" y="6" width="20" height="14" rx="2"/><path d="M2 10h20"/><path d="M16 14h2"/></svg>';
$icoCheck = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M20 6L9 17l-5-5"/></svg>';
$icoNet = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><path d="M12 3a14 14 0 010 18"/><path d="M12 3a14 14 0 000 18"/></svg>';
$icoMin = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 1v22"/><path d="M17 5H9.5a3.5 3.5 0 000 7h5a3.5 3.5 0 010 7H6"/></svg>';

require_once __DIR__ . '/../includes/header.php';
?>

<div class="uw-page">
    <header class="rpt-hero uw-hero">
        <div class="rpt-hero-glow" aria-hidden="true"></div>
        <div class="rpt-hero-main">
            <span class="rpt-hero-ico"><?= $icoWallet ?></span>
            <div>
                <p class="rpt-kicker">Company deposit</p>
                <h1>USDT Wallets</h1>
                <p class="rpt-sub">Members scan these wallets, send USDT on BEP20 or Solana, then submit the transaction hash.</p>
            </div>
        </div>
        <div class="rpt-hero-actions">
            <a class="btn btn-outline btn-sm" href="#uw-wallet-form"><?= $isEdit ? 'Edit wallet' : 'Add wallet' ?></a>
        </div>
    </header>

    <div class="rpt-stats uw-stats">
        <article class="rpt-stat g-navy">
            <span class="rpt-stat-ico"><?= $icoWallet ?></span>
            <div>
                <span class="rpt-stat-label">Wallets</span>
                <strong><?= (int) $walletCount ?></strong>
            </div>
        </article>
        <article class="rpt-stat g-green">
            <span class="rpt-stat-ico"><?= $icoCheck ?></span>
            <div>
                <span class="rpt-stat-label">Active</span>
                <strong><?= (int) $activeCount ?></strong>
            </div>
        </article>
        <article class="rpt-stat g-blue">
            <span class="rpt-stat-ico"><?= $icoNet ?></span>
            <div>
                <span class="rpt-stat-label">Networks on</span>
                <strong><?= count($enabledNetworks) ?> / <?= count(usdt_networks()) ?></strong>
            </div>
        </article>
        <article class="rpt-stat g-orange">
            <span class="rpt-stat-ico"><?= $icoMin ?></span>
            <div>
                <span class="rpt-stat-label">Min deposit</span>
                <strong><?= number_format($minDeposit, 2) ?></strong>
            </div>
        </article>
    </div>

    <div class="uw-setup">
        <section class="uw-card">
            <div class="uw-card-head">
                <div>
                    <span class="uw-kicker">Rules</span>
                    <h2>Deposit settings</h2>
                    <p>Set the minimum amount and turn networks on or off for member deposits.</p>
                </div>
            </div>
            <form method="post" class="uw-settings-form">
                <input type="hidden" name="action" value="settings">
                <div class="form-group">
                    <label for="usdt_min_deposit">Minimum deposit (USDT)</label>
                    <input id="usdt_min_deposit" type="number" name="usdt_min_deposit" min="0.01" step="0.01" value="<?= e((string) $minDeposit) ?>" required>
                </div>
                <div class="uw-net-toggles">
                    <?php foreach (usdt_networks() as $net => $label):
                        $on = usdt_network_enabled($net);
                        ?>
                        <label class="uw-net-toggle <?= $on ? 'is-on' : '' ?>">
                            <span>
                                <strong><?= e($net) ?></strong>
                                <small><?= e($label) ?></small>
                            </span>
                            <em><?= $on ? 'On' : 'Off' ?></em>
                            <input type="checkbox" name="usdt_net_<?= e(strtolower($net)) ?>" value="1" <?= $on ? 'checked' : '' ?>>
                            <span class="uw-switch" aria-hidden="true"><span class="uw-switch-knob"></span></span>
                        </label>
                    <?php endforeach; ?>
                </div>
                <button type="submit" class="btn btn-primary">Save deposit settings</button>
            </form>
        </section>

        <section class="uw-card <?= $isEdit ? 'is-edit' : '' ?>" id="uw-wallet-form">
            <div class="uw-card-head">
                <div>
                    <span class="uw-kicker"><?= $isEdit ? 'Update' : 'New wallet' ?></span>
                    <h2><?= $isEdit ? 'Edit USDT wallet' : 'Add company USDT wallet' ?></h2>
                    <p>Keep one active wallet per network. Leave QR empty to generate it from the address.</p>
                </div>
            </div>
            <?php if ($errors): ?><div class="alert alert-error"><?= e(implode(' ', $errors)) ?></div><?php endif; ?>
            <form method="post" enctype="multipart/form-data" class="uw-wallet-form">
                <input type="hidden" name="id" value="<?= (int) ($edit['id'] ?? 0) ?>">
                <div class="uw-form-grid">
                    <div class="form-group">
                        <label for="uw_label">Label</label>
                        <input id="uw_label" type="text" name="label" maxlength="80" value="<?= e((string) ($edit['label'] ?? '')) ?>" placeholder="Company BEP20">
                    </div>
                    <div class="form-group">
                        <label for="uw_network">Network *</label>
                        <select id="uw_network" name="network" required>
                            <option value="">Select network</option>
                            <?php foreach (usdt_networks() as $key => $name): ?>
                                <option value="<?= e($key) ?>" <?= (($edit['network'] ?? '') === $key) ? 'selected' : '' ?>><?= e($name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group uw-span">
                        <label for="uw_address">Wallet address *</label>
                        <input id="uw_address" type="text" name="address" required maxlength="120" value="<?= e((string) ($edit['address'] ?? '')) ?>" placeholder="0x..." autocomplete="off" spellcheck="false">
                    </div>
                    <div class="form-group">
                        <label for="uw_status">Status</label>
                        <select id="uw_status" name="status">
                            <option value="active" <?= (($edit['status'] ?? 'active') === 'active') ? 'selected' : '' ?>>Active</option>
                            <option value="inactive" <?= (($edit['status'] ?? '') === 'inactive') ? 'selected' : '' ?>>Inactive</option>
                        </select>
                    </div>
                    <div class="form-group uw-span">
                        <span class="uw-field-label">Wallet QR (optional)</span>
                        <label class="uw-upload" for="uw_qr" data-uw-upload>
                            <input id="uw_qr" type="file" name="qr_code" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
                            <span class="uw-upload-preview" data-uw-preview>
                                <?php if ($isEdit && $editQr): ?>
                                    <img src="<?= e($editQr) ?>" alt="Current wallet QR">
                                <?php elseif ($isEdit && !empty($edit['address'])): ?>
                                    <span data-usdt-qr="<?= e((string) $edit['address']) ?>"></span>
                                <?php else: ?>
                                    <span class="uw-upload-ico" aria-hidden="true">
                                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M12 16V4"/><path d="m7 9 5-5 5 5"/><path d="M4 16v3a1 1 0 001 1h14a1 1 0 001-1v-3"/></svg>
                                    </span>
                                <?php endif; ?>
                            </span>
                            <span class="uw-upload-copy">
                                <strong data-uw-upload-title><?= $isEdit ? 'Replace QR image' : 'Upload QR image' ?></strong>
                                <span>Drop a JPG, PNG or WEBP here, or click to browse.</span>
                                <em data-uw-upload-file>Empty uses the generated QR from the address.</em>
                            </span>
                        </label>
                    </div>
                </div>
                <div class="uw-form-actions">
                    <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Update wallet' : 'Add wallet' ?></button>
                    <?php if ($isEdit): ?><a href="usdt-wallets.php" class="btn btn-outline">Cancel</a><?php endif; ?>
                </div>
            </form>
        </section>
    </div>

    <section class="uw-card">
        <div class="uw-card-head">
            <div>
                <span class="uw-kicker">Saved addresses</span>
                <h2>Company USDT wallets</h2>
                <p><?= (int) $walletCount ?> wallet<?= $walletCount === 1 ? '' : 's' ?> saved. Active wallets appear on the member deposit page.</p>
            </div>
        </div>

        <?php if (!$rows): ?>
            <div class="uw-empty">
                <strong>No USDT wallet added yet</strong>
                <p>Members cannot deposit until one active wallet is saved.</p>
                <a class="btn btn-primary" href="#uw-wallet-form">Add first wallet</a>
            </div>
        <?php else: ?>
            <div class="uw-wallet-grid">
                <?php foreach ($rows as $r):
                    $uploaded = usdt_qr_url($r['qr_code'] ?? null);
                    $net = strtoupper((string) $r['network']);
                    $active = ($r['status'] ?? '') === 'active';
                    ?>
                    <article class="uw-wallet <?= $active ? 'is-active' : 'is-off' ?> uw-net-<?= e(strtolower($net)) ?>">
                        <div class="uw-wallet-qr">
                            <?php if ($uploaded): ?>
                                <img src="<?= e($uploaded) ?>" alt="Wallet QR">
                            <?php else: ?>
                                <div data-usdt-qr="<?= e((string) $r['address']) ?>"></div>
                            <?php endif; ?>
                        </div>
                        <div class="uw-wallet-body">
                            <div class="uw-wallet-top">
                                <span class="uw-net-pill"><?= e($net) ?></span>
                                <span class="uw-status <?= $active ? 'on' : 'off' ?>"><?= $active ? 'Active' : 'Inactive' ?></span>
                            </div>
                            <h3><?= e((string) $r['label']) ?></h3>
                            <p><?= e(usdt_network_label($net)) ?></p>
                            <div class="uw-address">
                                <code><?= e((string) $r['address']) ?></code>
                                <button type="button" class="uw-copy" data-uw-copy="<?= e((string) $r['address']) ?>">Copy</button>
                            </div>
                            <div class="uw-wallet-actions">
                                <a class="btn btn-outline btn-sm" href="usdt-wallets.php?edit=<?= (int) $r['id'] ?>">Edit</a>
                                <a class="btn btn-outline btn-sm" href="usdt-wallets.php?toggle=<?= (int) $r['id'] ?>"><?= $active ? 'Disable' : 'Enable' ?></a>
                                <a class="btn btn-outline btn-sm uw-delete" href="usdt-wallets.php?delete=<?= (int) $r['id'] ?>" onclick="return confirm('Remove this USDT wallet?')">Delete</a>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>
</div>

<script>
(function () {
    var networkSelect = document.getElementById('uw_network');
    var addressInput = document.getElementById('uw_address');
    function syncAddressHint() {
        if (!networkSelect || !addressInput) return;
        addressInput.placeholder = networkSelect.value === 'SOLANA' ? 'Solana address' : '0x...';
    }
    if (networkSelect) {
        networkSelect.addEventListener('change', syncAddressHint);
        syncAddressHint();
    }

    document.querySelectorAll('.uw-net-toggle input').forEach(function (input) {
        var row = input.closest('.uw-net-toggle');
        var state = row ? row.querySelector('em') : null;
        var sync = function () {
            if (!row) return;
            row.classList.toggle('is-on', input.checked);
            if (state) state.textContent = input.checked ? 'On' : 'Off';
        };
        input.addEventListener('change', sync);
        sync();
    });

    var upload = document.querySelector('[data-uw-upload]');
    var fileInput = document.getElementById('uw_qr');
    if (upload && fileInput) {
        var preview = upload.querySelector('[data-uw-preview]');
        var fileName = upload.querySelector('[data-uw-upload-file]');
        var title = upload.querySelector('[data-uw-upload-title]');
        var showFile = function (file) {
            if (!file) return;
            upload.classList.add('is-filled');
            if (title) title.textContent = 'QR image selected';
            if (fileName) fileName.textContent = file.name;
            if (preview && file.type.indexOf('image/') === 0) {
                var reader = new FileReader();
                reader.onload = function () {
                    preview.innerHTML = '<img src="' + reader.result + '" alt="Selected QR preview">';
                };
                reader.readAsDataURL(file);
            }
        };
        fileInput.addEventListener('change', function () {
            showFile(fileInput.files && fileInput.files[0]);
        });
        ['dragenter', 'dragover'].forEach(function (evt) {
            upload.addEventListener(evt, function (e) {
                e.preventDefault();
                upload.classList.add('is-dragover');
            });
        });
        ['dragleave', 'drop'].forEach(function (evt) {
            upload.addEventListener(evt, function (e) {
                e.preventDefault();
                upload.classList.remove('is-dragover');
            });
        });
        upload.addEventListener('drop', function (e) {
            var file = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0];
            if (!file) return;
            var transfer = new DataTransfer();
            transfer.items.add(file);
            fileInput.files = transfer.files;
            showFile(file);
        });
    }

    document.querySelectorAll('[data-uw-copy]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var value = btn.getAttribute('data-uw-copy') || '';
            var done = function () {
                btn.textContent = 'Copied';
                setTimeout(function () { btn.textContent = 'Copy'; }, 1400);
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(value).then(done).catch(function () {});
            }
        });
    });
})();
</script>
<?php usdt_qr_scripts('../assets/js'); ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
