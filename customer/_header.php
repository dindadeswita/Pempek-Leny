<?php
$me=current_customer($conn);
$pageTitle=$pageTitle ?? 'Pempek Leny';
$active=$active ?? '';
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?=h($pageTitle)?> - Pempek Leny</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Lobster&family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="style.css"></head><body>
<header class="top"><a class="brand" href="index.php">Pempek Leny <small>Rasa Tradisional, Selalu di Hati</small></a>
<nav><a class="<?=$active==='home'?'on':''?>" href="index.php">Beranda</a><a class="<?=$active==='menu'?'on':''?>" href="menu.php">Menu</a><a class="<?=$active==='orders'?'on':''?>" href="pesanan.php">Pesanan</a><a href="keranjang.php">Keranjang <b class="count"><?=cart_count()?></b></a><a class="<?=$active==='profile'?'on':''?>" href="profil.php">Profil</a><a href="../auth/logout.php">Keluar</a></nav></header>
<main class="container">
