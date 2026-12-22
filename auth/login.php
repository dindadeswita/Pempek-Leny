<?php
/* Form login sekarang berupa jendela di halaman depan. */
$query = ['form' => 'login'];
if (isset($_GET['error'])) $query['error'] = '1';
if (isset($_GET['register'])) $query['register'] = 'success';
header('Location: ../index.php?' . http_build_query($query));
exit;
