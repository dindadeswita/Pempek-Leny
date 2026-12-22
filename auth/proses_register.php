<?php

session_start();

require_once "../config/database.php";


if ($_SERVER["REQUEST_METHOD"] !== "POST") {

    header("Location: register.php");

    exit;

}


$nama = trim($_POST['nama'] ?? '');

$username = trim($_POST['username'] ?? '');

$email = trim($_POST['email'] ?? '');

$password = $_POST['password'] ?? '';


/* Kembali ke form daftar dengan pesan, isian tidak hilang */

function gagalDaftar($pesan)
{
    global $nama, $username, $email;

    $_SESSION['register_error'] = $pesan;
    $_SESSION['register_old'] = compact('nama', 'username', 'email');

    header("Location: ../index.php?form=register");
    exit;
}


/* CEK DATA WAJIB */

if ($nama === '' || $username === '' || $email === '' || $password === '') {
    gagalDaftar("Semua data wajib diisi.");
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    gagalDaftar("Format email tidak valid.");
}

if (strlen($password) < 8) {
    gagalDaftar("Password minimal 8 karakter.");
}


/* CEK USERNAME / EMAIL */

$cek = $conn->prepare(
    "SELECT id
     FROM users
     WHERE username = ?
     OR email = ?"
);


$cek->bind_param(
    "ss",
    $username,
    $email
);


$cek->execute();


$result = $cek->get_result();


if ($result->num_rows > 0) {

    gagalDaftar("Username atau email sudah digunakan.");

}


/* HASH PASSWORD */

$password_hash = password_hash(
    $password,
    PASSWORD_DEFAULT
);


/* ROLE CUSTOMER */

$role = "customer";


/* INSERT USER */

$stmt = $conn->prepare(
    "INSERT INTO users
    (nama, username, email, password, role)
    VALUES (?, ?, ?, ?, ?)"
);


$stmt->bind_param(
    "sssss",
    $nama,
    $username,
    $email,
    $password_hash,
    $role
);


if ($stmt->execute()) {

    header(
        "Location: login.php?register=success"
    );

    exit;

} else {

    gagalDaftar("Registrasi gagal. Silakan coba lagi.");

}

?>