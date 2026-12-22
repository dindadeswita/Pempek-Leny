
<?php
require_once '_init.php';
customer_required();

$uid = (int) $_SESSION['user_id'];
$msg = '';
$err = '';

$me = current_customer($conn);

// =============================================
// PROSES FORM
// =============================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $aksi = $_POST['aksi'] ?? '';

    // -----------------------------------------
    // UPDATE PROFIL
    // -----------------------------------------

    if ($aksi === 'update_profil') {

        $nama  = trim($_POST['nama'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $telp  = trim($_POST['no_telp'] ?? '');

        if ($nama === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {

            $err = 'Nama lengkap dan email yang valid wajib diisi.';

        } elseif (
            strlen($nama) > 100 ||
            strlen($email) > 100 ||
            strlen($telp) > 20
        ) {

            $err = 'Data yang dimasukkan melebihi batas karakter.';

        } else {

            $check = $conn->prepare("
                SELECT id
                FROM users
                WHERE email = ? AND id <> ?
            ");

            $check->bind_param('si', $email, $uid);
            $check->execute();

            if ($check->get_result()->num_rows > 0) {

                $err = 'Email sudah digunakan oleh akun lain.';

            } else {

                $update = $conn->prepare("
                    UPDATE users
                    SET nama = ?, email = ?, no_telp = ?
                    WHERE id = ? AND role = 'customer'
                ");

                $update->bind_param(
                    'sssi',
                    $nama,
                    $email,
                    $telp,
                    $uid
                );

                if ($update->execute()) {

                    $_SESSION['nama'] = $nama;

                    $msg = 'Informasi profil berhasil diperbarui.';

                    $me = current_customer($conn);

                } else {

                    $err = 'Gagal memperbarui informasi profil.';
                }

                $update->close();
            }

            $check->close();
        }
    }

    // -----------------------------------------
    // UBAH PASSWORD
    // -----------------------------------------

    elseif ($aksi === 'ubah_password') {

        $password_lama = $_POST['password_lama'] ?? '';
        $password_baru = $_POST['password_baru'] ?? '';
        $konfirmasi = $_POST['konfirmasi_password'] ?? '';

        if (
            $password_lama === '' ||
            $password_baru === '' ||
            $konfirmasi === ''
        ) {

            $err = 'Semua kolom password wajib diisi.';

        } elseif (strlen($password_baru) < 8) {

            $err = 'Password baru minimal 8 karakter.';

        } elseif ($password_baru !== $konfirmasi) {

            $err = 'Konfirmasi password baru tidak cocok.';

        } elseif ($password_lama === $password_baru) {

            $err = 'Password baru harus berbeda dari password lama.';

        } else {

            $check = $conn->prepare("
                SELECT password
                FROM users
                WHERE id = ? AND role = 'customer'
            ");

            $check->bind_param('i', $uid);
            $check->execute();

            $akun = $check->get_result()->fetch_assoc();

            if (
                !$akun ||
                !password_verify($password_lama, $akun['password'])
            ) {

                $err = 'Password lama yang dimasukkan tidak benar.';

            } else {

                $hash_password = password_hash(
                    $password_baru,
                    PASSWORD_DEFAULT
                );

                $update = $conn->prepare("
                    UPDATE users
                    SET password = ?
                    WHERE id = ? AND role = 'customer'
                ");

                $update->bind_param(
                    'si',
                    $hash_password,
                    $uid
                );

                if ($update->execute()) {

                    $msg = 'Password berhasil diperbarui.';

                } else {

                    $err = 'Gagal memperbarui password.';
                }

                $update->close();
            }

            $check->close();
        }
    }

    $me = current_customer($conn);
}

// =============================================
// DATA PELANGGAN
// =============================================

$nama = $me['nama'] ?? '';
$username = $me['username'] ?? '';
$email = $me['email'] ?? '';
$telp = $me['no_telp'] ?? '';
$createdAt = $me['created_at'] ?? '';

$inisial = strtoupper(
    substr(trim($nama ?: 'P'), 0, 1)
);

$pageTitle = 'Pengaturan Profil';
$active = 'profile';

require '_header.php';
?>

<style>

/* ============================================
   PENGATURAN PROFIL - PEMPEK LENY
============================================ */

.profile-settings {
    width: 100%;
    max-width: 1050px;
    margin: 0 auto;
    padding: 0 0 45px;
    box-sizing: border-box;
    color: #39291d;
}

.profile-settings * {
    box-sizing: border-box;
}

/* HEADER HALAMAN */

.ps-heading {
    margin-bottom: 24px;
}

.ps-heading h2 {
    font-size: 25px;
    font-weight: 750;
    color: #402816;
    margin: 0 0 7px;
}

.ps-heading p {
    font-size: 13px;
    color: #8b8177;
    margin: 0;
    line-height: 1.6;
}

/* IDENTITAS AKUN */

.ps-identity {
    display: flex;
    align-items: center;
    gap: 18px;
    padding: 23px 27px;
    background: #fff;
    border: 1px solid #eae5de;
    border-radius: 12px;
    margin-bottom: 23px;
}

.ps-avatar {
    width: 64px;
    height: 64px;
    min-width: 64px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #f3e5d4;
    color: #85400b;
    border-radius: 50%;
    font-size: 25px;
    font-weight: 750;
}

.ps-identity-info {
    flex: 1;
    min-width: 0;
}

.ps-identity-info h3 {
    margin: 0 0 5px;
    font-size: 17px;
    font-weight: 750;
    color: #402816;
}

.ps-identity-info p {
    margin: 0;
    color: #8d8379;
    font-size: 12px;
}

.ps-status {
    background: #edf6ef;
    color: #36794a;
    border: 1px solid #dcecdf;
    border-radius: 5px;
    padding: 7px 12px;
    font-size: 11px;
    font-weight: 700;
    white-space: nowrap;
}

/* NOTIFIKASI */

.ps-alert {
    padding: 13px 16px;
    border-radius: 7px;
    font-size: 13px;
    margin-bottom: 18px;
    line-height: 1.5;
}

.ps-alert.success {
    color: #286c3c;
    background: #edf7ef;
    border: 1px solid #d5ead9;
}

.ps-alert.error {
    color: #a23b32;
    background: #fff0ee;
    border: 1px solid #f0d5d2;
}

/* CARD */

.ps-card {
    width: 100%;
    background: #fff;
    border: 1px solid #eae5de;
    border-radius: 12px;
    padding: 27px 30px;
    margin-bottom: 22px;
}

.ps-card-heading {
    display: flex;
    align-items: flex-start;
    gap: 13px;
    padding-bottom: 20px;
    border-bottom: 1px solid #eeeae5;
    margin-bottom: 23px;
}

.ps-heading-icon {
    width: 39px;
    height: 39px;
    min-width: 39px;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #f7efe6;
    border-radius: 8px;
    color: #8c470e;
    font-size: 18px;
}

.ps-card-heading h3 {
    margin: 1px 0 5px;
    font-size: 16px;
    font-weight: 750;
    color: #422b18;
}

.ps-card-heading p {
    margin: 0;
    color: #91877d;
    font-size: 12px;
    line-height: 1.6;
}

/* FORM GRID */

.ps-form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    column-gap: 25px;
    row-gap: 19px;
}

.ps-field {
    min-width: 0;
}

.ps-field.full {
    grid-column: 1 / -1;
}

.ps-field label {
    display: block;
    margin-bottom: 8px;
    color: #493322;
    font-size: 12px;
    font-weight: 700;
}

.ps-field input {
    width: 100%;
    height: 44px;
    border: 1px solid #ded8d0;
    border-radius: 7px;
    background: #fff;
    padding: 0 13px;
    outline: none;
    font-family: inherit;
    color: #493322;
    font-size: 13px;
    transition: border .2s, box-shadow .2s;
}

.ps-field input:focus {
    border-color: #99500e;
    box-shadow: 0 0 0 3px rgba(153, 80, 14, .08);
}

.ps-field input:disabled {
    background: #f5f3f0;
    color: #888077;
    cursor: not-allowed;
}

.ps-field small {
    display: block;
    margin-top: 6px;
    color: #9a9188;
    font-size: 11px;
    line-height: 1.5;
}

/* FOOTER FORM */

.ps-form-footer {
    display: flex;
    justify-content: flex-end;
    align-items: center;
    margin-top: 25px;
    padding-top: 19px;
    border-top: 1px solid #eeeae5;
}

.ps-button {
    min-height: 42px;
    padding: 0 21px;
    border: none;
    border-radius: 7px;
    background: #914609;
    color: #fff;
    font-family: inherit;
    font-size: 12px;
    font-weight: 700;
    cursor: pointer;
    transition: .2s;
}

.ps-button:hover {
    background: #713607;
}

/* INFORMASI AKUN */

.ps-account-info {
    margin-top: 27px;
    border-top: 1px solid #eeeae5;
    padding-top: 20px;
}

.ps-account-info h4 {
    color: #493322;
    font-size: 13px;
    margin: 0 0 13px;
}

.ps-info-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px;
}

.ps-info-item {
    padding: 14px;
    background: #faf8f5;
    border: 1px solid #eee9e2;
    border-radius: 7px;
    min-width: 0;
}

.ps-info-item span {
    display: block;
    font-size: 11px;
    color: #92877c;
    margin-bottom: 7px;
}

.ps-info-item strong {
    display: block;
    font-size: 12px;
    color: #493322;
    overflow-wrap: anywhere;
}

/* KEAMANAN PASSWORD */

.ps-security-note {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 14px 16px;
    margin-bottom: 22px;
    border: 1px solid #eee4d8;
    background: #fbf7f1;
    border-radius: 7px;
}

.ps-security-note span {
    color: #8b470d;
    font-size: 17px;
}

.ps-security-note p {
    margin: 0;
    color: #837568;
    font-size: 12px;
    line-height: 1.7;
}

/* PASSWORD TOGGLE */

.ps-password {
    position: relative;
}

.ps-password input {
    padding-right: 65px;
}

.ps-toggle {
    position: absolute;
    right: 10px;
    top: 50%;
    transform: translateY(-50%);
    border: none;
    background: transparent;
    color: #8b470d;
    font-family: inherit;
    font-size: 11px;
    font-weight: 700;
    cursor: pointer;
}

/* RESPONSIVE */

@media (max-width: 750px) {

    .profile-settings {
        padding-left: 12px;
        padding-right: 12px;
    }

    .ps-card {
        padding: 22px 19px;
    }

    .ps-info-grid {
        grid-template-columns: 1fr;
    }

}

@media (max-width: 520px) {

    .ps-form-grid {
        grid-template-columns: 1fr;
    }

    .ps-field.full {
        grid-column: auto;
    }

    .ps-identity {
        padding: 17px;
        gap: 12px;
        flex-wrap: wrap;
    }

    .ps-avatar {
        width: 53px;
        height: 53px;
        min-width: 53px;
    }

    .ps-status {
        margin-left: 65px;
    }

    .ps-heading h2 {
        font-size: 21px;
    }

    .ps-form-footer {
        justify-content: stretch;
    }

    .ps-button {
        width: 100%;
    }

}

</style>


<div class="profile-settings">

    <!-- JUDUL HALAMAN -->

    <div class="ps-heading">

        <h2>Pengaturan Profil</h2>

        <p>
            Kelola informasi pribadi dan keamanan akun pelanggan Pempek Leny.
        </p>

    </div>


    <!-- IDENTITAS AKUN -->

    <div class="ps-identity">

        <div class="ps-avatar">
            <?= h($inisial) ?>
        </div>

        <div class="ps-identity-info">

            <h3><?= h($nama) ?></h3>

            <p>
                @<?= h($username) ?> · Pelanggan Pempek Leny
            </p>

        </div>

        <div class="ps-status">
            ● Akun Aktif
        </div>

    </div>


    <!-- NOTIFIKASI -->

    <?php if ($msg): ?>

        <div class="ps-alert success">
            ✓ <?= h($msg) ?>
        </div>

    <?php endif; ?>


    <?php if ($err): ?>

        <div class="ps-alert error">
            <?= h($err) ?>
        </div>

    <?php endif; ?>


    <!-- =====================================
         BAGIAN 1 - INFORMASI PRIBADI
    ====================================== -->

    <section class="ps-card">

        <div class="ps-card-heading">

            <div class="ps-heading-icon">
                ♙
            </div>

            <div>

                <h3>Informasi Pribadi</h3>

                <p>
                    Informasi ini digunakan untuk identitas dan komunikasi
                    dalam layanan Pempek Leny.
                </p>

            </div>

        </div>


        <form method="POST" autocomplete="on">

            <input
                type="hidden"
                name="aksi"
                value="update_profil"
            >

            <div class="ps-form-grid">

                <div class="ps-field">

                    <label>Nama Lengkap</label>

                    <input
                        type="text"
                        name="nama"
                        maxlength="100"
                        value="<?= h($nama) ?>"
                        placeholder="Masukkan nama lengkap"
                        autocomplete="name"
                        required
                    >

                </div>


                <div class="ps-field">

                    <label>Username</label>

                    <input
                        type="text"
                        value="<?= h($username) ?>"
                        disabled
                    >

                    <small>
                        Username tidak dapat diubah.
                    </small>

                </div>


                <div class="ps-field">

                    <label>Alamat Email</label>

                    <input
                        type="email"
                        name="email"
                        maxlength="100"
                        value="<?= h($email) ?>"
                        placeholder="Masukkan alamat email"
                        autocomplete="email"
                        required
                    >

                </div>


                <div class="ps-field">

                    <label>Nomor WhatsApp</label>

                    <input
                        type="tel"
                        name="no_telp"
                        maxlength="20"
                        value="<?= h($telp) ?>"
                        placeholder="Contoh: 081234567890"
                        autocomplete="tel"
                    >

                </div>

            </div>


            <div class="ps-form-footer">

                <button type="submit" class="ps-button">
                    Simpan Perubahan
                </button>

            </div>

        </form>


        <!-- INFORMASI AKUN -->

        <div class="ps-account-info">

            <h4>Informasi Akun</h4>

            <div class="ps-info-grid">

                <div class="ps-info-item">

                    <span>Username Terdaftar</span>

                    <strong>
                        <?= h($username ?: '-') ?>
                    </strong>

                </div>


                <div class="ps-info-item">

                    <span>Status Akun</span>

                    <strong style="color:#36794a;">
                        Aktif
                    </strong>

                </div>


                <div class="ps-info-item">

                    <span>Tanggal Bergabung</span>

                    <strong>
                        <?php
                        if ($createdAt) {
                            echo h(date('d-m-Y', strtotime($createdAt)));
                        } else {
                            echo '-';
                        }
                        ?>
                    </strong>

                </div>

            </div>

        </div>

    </section>



    <!-- =====================================
         BAGIAN 2 - KEAMANAN AKUN
    ====================================== -->

    <section class="ps-card">

        <div class="ps-card-heading">

            <div class="ps-heading-icon">
                ♧
            </div>

            <div>

                <h3>Keamanan Akun</h3>

                <p>
                    Perbarui password untuk menjaga keamanan
                    dan kerahasiaan akun Anda.
                </p>

            </div>

        </div>


        <div class="ps-security-note">

            <span>🔒</span>

            <p>
                Untuk mengubah password, masukkan password lama
                terlebih dahulu. Pastikan password baru berbeda
                dari password sebelumnya dan mudah Anda ingat.
            </p>

        </div>


        <form method="POST" autocomplete="off">

            <input
                type="hidden"
                name="aksi"
                value="ubah_password"
            >

            <div class="ps-form-grid">

                <div class="ps-field full">

                    <label>Password Saat Ini</label>

                    <div class="ps-password">

                        <input
                            type="password"
                            name="password_lama"
                            id="password_lama"
                            placeholder="Masukkan password saat ini"
                            autocomplete="current-password"
                            required
                        >

                        <button
                            type="button"
                            class="ps-toggle"
                            onclick="togglePassword('password_lama', this)"
                        >
                            Lihat
                        </button>

                    </div>

                </div>


                <div class="ps-field">

                    <label>Password Baru</label>

                    <div class="ps-password">

                        <input
                            type="password"
                            name="password_baru"
                            id="password_baru"
                            placeholder="Masukkan password baru"
                            minlength="8"
                            autocomplete="new-password"
                            required
                        >

                        <button
                            type="button"
                            class="ps-toggle"
                            onclick="togglePassword('password_baru', this)"
                        >
                            Lihat
                        </button>

                    </div>

                    <small>
                        Minimal 8 karakter.
                    </small>

                </div>


                <div class="ps-field">

                    <label>Konfirmasi Password Baru</label>

                    <div class="ps-password">

                        <input
                            type="password"
                            name="konfirmasi_password"
                            id="konfirmasi_password"
                            placeholder="Ulangi password baru"
                            minlength="8"
                            autocomplete="new-password"
                            required
                        >

                        <button
                            type="button"
                            class="ps-toggle"
                            onclick="togglePassword('konfirmasi_password', this)"
                        >
                            Lihat
                        </button>

                    </div>

                </div>

            </div>


            <div class="ps-form-footer">

                <button type="submit" class="ps-button">
                    Perbarui Password
                </button>

            </div>

        </form>

    </section>

</div>


<script>

function togglePassword(id, button) {

    const input = document.getElementById(id);

    if (input.type === 'password') {

        input.type = 'text';
        button.textContent = 'Sembunyi';

    } else {

        input.type = 'password';
        button.textContent = 'Lihat';

    }

}

</script>


<?php require '_footer.php'; ?>
