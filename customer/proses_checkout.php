<?php
require_once '_init.php';require_once __DIR__.'/../config/midtrans.php';customer_required();
if($_SERVER['REQUEST_METHOD']!=='POST'){header('Location: checkout.php');exit;}
$cart=$_SESSION['cart']??[];if(!$cart){header('Location: keranjang.php');exit;}
$tipe=$_POST['tipe_pesanan']??'take_away';$metode=$_POST['metode_pembayaran']??'cash';$nomorMeja=trim($_POST['nomor_meja']??'');$catatan=trim($_POST['catatan']??'');
if(!in_array($tipe,['dine_in','take_away'],true)||!in_array($metode,['cash','qris'],true)||($tipe==='dine_in'&&$nomorMeja==='')){die('Data checkout tidak valid. Silakan kembali dan periksa pilihan pesanan.');}
if($metode==='qris'&&!mt_ready()){$_SESSION['checkout_error']='Pembayaran QRIS belum tersedia. Silakan pilih bayar tunai di outlet.';header('Location: checkout.php');exit;}
$conn->begin_transaction();
try{
 $ids=implode(',',array_map('intval',array_keys($cart)));$res=$conn->query("SELECT id,nama_produk,harga,stok,status FROM produk WHERE id IN ($ids) FOR UPDATE");
 $items=[];$subtotal=0;while($p=$res->fetch_assoc()){$qty=(int)($cart[$p['id']]??0);if($qty<1)continue;if($p['status']!=='tersedia'||(int)$p['stok']<$qty)throw new Exception('Stok '.$p['nama_produk'].' tidak mencukupi. Silakan perbarui keranjang.');$p['jumlah']=$qty;$p['subtotal']=$qty*(float)$p['harga'];$subtotal+=$p['subtotal'];$items[]=$p;}
 if(!$items)throw new Exception('Keranjang kosong.');
 $diskon=0;$kode=$_SESSION['promo_kode']??'';if($kode!==''){$st=$conn->prepare("SELECT * FROM promo WHERE kode_promo=? AND status='aktif' AND CURDATE() BETWEEN tanggal_mulai AND tanggal_selesai LIMIT 1");$st->bind_param('s',$kode);$st->execute();$promo=$st->get_result()->fetch_assoc();if($promo&&$subtotal>=(float)$promo['minimal_pembelian'])$diskon=$promo['tipe_diskon']==='persen'?$subtotal*(float)$promo['nilai_diskon']/100:min($subtotal,(float)$promo['nilai_diskon']);}
 $diskon=min($subtotal,$diskon);$total=$subtotal-$diskon;$userId=(int)$_SESSION['user_id'];$nomor='PL-'.date('ymd-His').'-'.random_int(10,99);
 $a=$conn->query("SELECT COALESCE(MAX(nomor_antrean),0)+1 AS n FROM pesanan WHERE DATE(created_at)=CURDATE()");$antrean=(int)($a->fetch_assoc()['n']??1);
 $statusBayar='menunggu';$statusPesanan='menunggu_pembayaran';$mejaValue=$tipe==='dine_in'?$nomorMeja:null;
 $st=$conn->prepare("INSERT INTO pesanan (user_id,nomor_pesanan,nomor_antrean,tipe_pesanan,nomor_meja,sumber_pesanan,status_pembayaran,status_pesanan,subtotal,diskon,total,metode_pembayaran,catatan) VALUES (?,?,?,?,?,'online',?,?,?,?,?,?,?)");
 $st->bind_param('isissssdddss',$userId,$nomor,$antrean,$tipe,$mejaValue,$statusBayar,$statusPesanan,$subtotal,$diskon,$total,$metode,$catatan);
 if(!$st->execute())throw new Exception('Gagal menyimpan pesanan: '.$st->error);
 $orderId=$conn->insert_id;
 $d=$conn->prepare("INSERT INTO detail_pesanan (pesanan_id,produk_id,nama_produk,harga,jumlah,subtotal) VALUES (?,?,?,?,?,?)");
 $u=$conn->prepare("UPDATE produk SET stok=stok-? WHERE id=? AND stok>=?");
 foreach($items as $it){$pid=(int)$it['id'];$name=$it['nama_produk'];$price=(float)$it['harga'];$qty=(int)$it['jumlah'];$sub=(float)$it['subtotal'];$d->bind_param('iisdid',$orderId,$pid,$name,$price,$qty,$sub);if(!$d->execute())throw new Exception('Gagal menyimpan detail pesanan.');$u->bind_param('iii',$qty,$pid,$qty);if(!$u->execute()||$u->affected_rows!==1)throw new Exception('Stok berubah. Silakan ulangi pesanan.');}
 $pay=$conn->prepare("INSERT INTO pembayaran (pesanan_id,metode_pembayaran,jumlah_bayar,status) VALUES (?,?,?,'menunggu')");$pay->bind_param('isd',$orderId,$metode,$total);if(!$pay->execute())throw new Exception('Gagal menyimpan data pembayaran.');
 $conn->commit();unset($_SESSION['cart'],$_SESSION['promo_kode']);$_SESSION['last_order']=$orderId;header('Location: '.($metode==='qris'?'bayar.php?id=':'konfirmasi.php?id=').$orderId);exit;
}catch(Throwable $e){$conn->rollback();$_SESSION['checkout_error']=$e->getMessage();header('Location: checkout.php');exit;}
