
<?php
session_start();
require_once "../../config/database.php";

// CEK LOGIN
if (!isset($_SESSION['user_id'])) {
    header("Location: ../../auth/login.php");
    exit;
}

// PASTIKAN FORM DIKIRIM DENGAN POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: index.php");
    exit;
}

// FUNGSI REDIRECT DENGAN PESAN ERROR
function kembaliKeEdit($id, $pesan)
{
    header(
        "Location: edit.php?id=" . (int) $id .
        "&error=" . urlencode($pesan)
    );
    exit;
}

// AMBIL DAN VALIDASI ID
$id_produk = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

if (!$id_produk || $id_produk <= 0) {
    header("Location: index.php?error=" . urlencode("ID produk tidak valid"));
    exit;
}

// AMBIL DATA FORM
$nama_produk = trim($_POST['nama_produk'] ?? '');
$id_kategori = filter_input(INPUT_POST, 'kategori_id', FILTER_VALIDATE_INT);
$harga_input = $_POST['harga'] ?? '';
$stok_input = $_POST['stok'] ?? '';
$varian = trim($_POST['varian'] ?? '');
$status = strtolower(trim($_POST['status'] ?? ''));
$deskripsi = trim($_POST['deskripsi'] ?? '');

// VALIDASI NAMA
if ($nama_produk === '') {
    kembaliKeEdit($id_produk, "Nama produk wajib diisi");
}

// VALIDASI KATEGORI
if (!$id_kategori || $id_kategori <= 0) {
    kembaliKeEdit($id_produk, "Kategori wajib dipilih");
}

// VALIDASI HARGA
if (
    $harga_input === '' ||
    !is_numeric($harga_input) ||
    !is_finite((float) $harga_input) ||
    (float) $harga_input < 0
) {
    kembaliKeEdit($id_produk, "Harga tidak valid");
}

$harga = (float) $harga_input;

// VALIDASI STOK
$stok = filter_var($stok_input, FILTER_VALIDATE_INT);

if ($stok === false || $stok < 0) {
    kembaliKeEdit($id_produk, "Stok harus berupa bilangan bulat minimal 0");
}

// VALIDASI STATUS
$status_valid = ['tersedia', 'tidak tersedia'];

if (!in_array($status, $status_valid, true)) {
    kembaliKeEdit($id_produk, "Status tidak valid");
}

// CEK KATEGORI
$stmt_kategori = mysqli_prepare(
    $conn,
    "SELECT id FROM kategori WHERE id = ? LIMIT 1"
);

if (!$stmt_kategori) {
    error_log("Query kategori gagal: " . mysqli_error($conn));
    kembaliKeEdit($id_produk, "Gagal memeriksa kategori");
}

mysqli_stmt_bind_param($stmt_kategori, "i", $id_kategori);
mysqli_stmt_execute($stmt_kategori);

$result_kategori = mysqli_stmt_get_result($stmt_kategori);
$kategori_ada = mysqli_fetch_assoc($result_kategori);

mysqli_stmt_close($stmt_kategori);

if (!$kategori_ada) {
    kembaliKeEdit($id_produk, "Kategori tidak ditemukan");
}

// AMBIL DATA PRODUK LAMA
$stmt_lama = mysqli_prepare(
    $conn,
    "SELECT foto FROM produk WHERE id = ? LIMIT 1"
);

if (!$stmt_lama) {
    error_log("Query produk gagal: " . mysqli_error($conn));
    kembaliKeEdit($id_produk, "Gagal memeriksa data produk");
}

mysqli_stmt_bind_param($stmt_lama, "i", $id_produk);
mysqli_stmt_execute($stmt_lama);

$result_lama = mysqli_stmt_get_result($stmt_lama);
$produk_lama = mysqli_fetch_assoc($result_lama);

mysqli_stmt_close($stmt_lama);

if (!$produk_lama) {
    header(
        "Location: index.php?error=" .
        urlencode("Produk tidak ditemukan")
    );
    exit;
}

$foto_lama = $produk_lama['foto'] ?? '';
$nama_foto = $foto_lama;
$foto_baru_diupload = false;
$folder_upload = "../../uploads/produk/";

// PROSES UPLOAD FOTO BARU JIKA DIPILIH
if (
    isset($_FILES['foto']) &&
    $_FILES['foto']['error'] !== UPLOAD_ERR_NO_FILE
) {
    if ($_FILES['foto']['error'] !== UPLOAD_ERR_OK) {
        kembaliKeEdit($id_produk, "Foto gagal diupload");
    }

    $nama_asli = $_FILES['foto']['name'];
    $tmp_file = $_FILES['foto']['tmp_name'];
    $ukuran = (int) $_FILES['foto']['size'];

    $extension = strtolower(
        pathinfo($nama_asli, PATHINFO_EXTENSION)
    );

    $allowed_extensions = ['jpg', 'jpeg', 'png', 'webp'];

    if (!in_array($extension, $allowed_extensions, true)) {
        kembaliKeEdit(
            $id_produk,
            "Format foto harus JPG, JPEG, PNG, atau WEBP"
        );
    }

    if ($ukuran > 5 * 1024 * 1024) {
        kembaliKeEdit($id_produk, "Ukuran foto maksimal 5 MB");
    }

    $info_gambar = @getimagesize($tmp_file);

    if ($info_gambar === false) {
        kembaliKeEdit(
            $id_produk,
            "File yang dipilih bukan gambar yang valid"
        );
    }

    $mime_diizinkan = [
        'image/jpeg',
        'image/png',
        'image/webp'
    ];

    if (
        !isset($info_gambar['mime']) ||
        !in_array($info_gambar['mime'], $mime_diizinkan, true)
    ) {
        kembaliKeEdit($id_produk, "Jenis gambar tidak didukung");
    }

    if (!is_dir($folder_upload)) {
        if (!mkdir($folder_upload, 0775, true)) {
            kembaliKeEdit(
                $id_produk,
                "Folder upload tidak dapat dibuat"
            );
        }
    }

    $nama_foto = 'produk_' . time() . '_' .
        bin2hex(random_bytes(6)) . '.' . $extension;

    $tujuan = $folder_upload . $nama_foto;

    if (!move_uploaded_file($tmp_file, $tujuan)) {
        kembaliKeEdit($id_produk, "Foto gagal disimpan");
    }

    $foto_baru_diupload = true;
}

// UPDATE PRODUK
$stmt = mysqli_prepare(
    $conn,
    "UPDATE produk
     SET
        kategori_id = ?,
        nama_produk = ?,
        foto = ?,
        deskripsi = ?,
        harga = ?,
        stok = ?,
        varian = ?,
        status = ?,
        updated_at = CURRENT_TIMESTAMP
     WHERE id = ?"
);

if (!$stmt) {
    if (
        $foto_baru_diupload &&
        is_file($folder_upload . $nama_foto)
    ) {
        unlink($folder_upload . $nama_foto);
    }

    error_log("Gagal menyiapkan update: " . mysqli_error($conn));
    kembaliKeEdit($id_produk, "Gagal menyiapkan perubahan produk");
}

// URUTAN TIPE:
// kategori_id = i
// nama_produk = s
// foto = s
// deskripsi = s
// harga = d
// stok = i
// varian = s
// status = s
// id = i
//
// FORMAT YANG BENAR: "isssdissi"
// PERHATIKAN: PARAMETER STATUS MENGGUNAKAN s, BUKAN i.

mysqli_stmt_bind_param(
    $stmt,
    "isssdissi",
    $id_kategori,
    $nama_produk,
    $nama_foto,
    $deskripsi,
    $harga,
    $stok,
    $varian,
    $status,
    $id_produk
);

// JALANKAN UPDATE
if (mysqli_stmt_execute($stmt)) {

    $error_database = mysqli_stmt_error($stmt);

    mysqli_stmt_close($stmt);

    // HAPUS FOTO LAMA HANYA SETELAH UPDATE BERHASIL
    if (
        $foto_baru_diupload &&
        !empty($foto_lama) &&
        $foto_lama !== $nama_foto
    ) {
        $path_foto_lama = $folder_upload . basename($foto_lama);

        if (is_file($path_foto_lama)) {
            unlink($path_foto_lama);
        }
    }

    // KEMBALI KE DAFTAR PRODUK
    header(
        "Location: index.php?success=" .
        urlencode("Produk berhasil diperbarui")
    );
    exit;

} else {

    $error_database = mysqli_stmt_error($stmt);
    mysqli_stmt_close($stmt);

    // HAPUS FOTO BARU JIKA UPDATE GAGAL
    if (
        $foto_baru_diupload &&
        is_file($folder_upload . $nama_foto)
    ) {
        unlink($folder_upload . $nama_foto);
    }

    error_log("Update produk gagal: " . $error_database);

    kembaliKeEdit(
        $id_produk,
        "Produk gagal diperbarui. Periksa data dan coba lagi."
    );
}
?>
