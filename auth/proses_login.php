<?php
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

session_start();

require_once "../config/database.php";

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    header("Location: login.php");
    exit;
}

$login = trim($_POST['login']);
$password = $_POST['password'];

$sql = "SELECT * FROM users
        WHERE username = ?
        OR email = ?
        LIMIT 1";

$stmt = $conn->prepare($sql);

$stmt->bind_param(
    "ss",
    $login,
    $login
);

$stmt->execute();

$result = $stmt->get_result();

if ($result->num_rows === 1) {

    $user = $result->fetch_assoc();

    if (password_verify($password, $user['password'])) {

        $_SESSION['user_id'] = $user['id'];
        $_SESSION['nama'] = $user['nama'];
        $_SESSION['role'] = $user['role'];

        /*
        |--------------------------------------------------------------------------
        | ADMIN
        |--------------------------------------------------------------------------
        */

        if ($user['role'] === 'admin') {

            header("Location: ../admin/dashboard.php");
            exit;

        }

        /*
        |--------------------------------------------------------------------------
        | KASIR
        |--------------------------------------------------------------------------
        */

        if ($user['role'] === 'kasir') {

            header("Location: ../admin/dashboard.php");
            exit;

        }

        /*
        |--------------------------------------------------------------------------
        | CUSTOMER
        |--------------------------------------------------------------------------
        */

        if ($user['role'] === 'customer') {

            header("Location: ../customer/index.php");
            exit;

        }

    }

}

/*
|--------------------------------------------------------------------------
| LOGIN GAGAL
|--------------------------------------------------------------------------
*/

header("Location: login.php?error=1");
exit;

?>