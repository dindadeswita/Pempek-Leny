<?php
if (session_status() === PHP_SESSION_NONE) session_start();
require_once __DIR__ . '/../config/database.php';
function h($v){ return htmlspecialchars((string)($v ?? ''), ENT_QUOTES, 'UTF-8'); }
function rp($n){ return 'Rp ' . number_format((float)$n,0,',','.'); }
function customer_required(){
 if (empty($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== 'customer') {
   header('Location: ../auth/login.php'); exit;
 }
}
function current_customer($conn){
 $id=(int)($_SESSION['user_id'] ?? 0);
 $st=$conn->prepare("SELECT id,nama,username,email,no_telp,foto FROM users WHERE id=? AND role='customer' AND status_akun='aktif' LIMIT 1");
 $st->bind_param('i',$id); $st->execute(); return $st->get_result()->fetch_assoc();
}
function cart_count(){ $n=0; foreach(($_SESSION['cart']??[]) as $q) $n+=(int)$q; return $n; }
function product_image($foto){
 $foto=trim((string)$foto);
 if($foto==='') return '';
 return '../uploads/produk/'.rawurlencode(basename($foto));
}
