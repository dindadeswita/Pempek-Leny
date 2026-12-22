<?php
require_once '_init.php';require_once __DIR__.'/../config/midtrans.php';if(empty($_SESSION['user_id'])||($_SESSION['role']??'')!=='customer'){header('Location: ../auth/login.php');exit;}
$cart=$_SESSION['cart']??[];if(!$cart){header('Location: keranjang.php');exit;}
$ids=implode(',',array_map('intval',array_keys($cart)));$res=$conn->query("SELECT id,nama_produk,harga,stok,status FROM produk WHERE id IN ($ids)");$items=[];$subtotal=0;
while($r=$res->fetch_assoc()){if($r['status']!=='tersedia'||$r['stok']<1)continue;$qty=min((int)$cart[$r['id']],(int)$r['stok']);$r['jumlah']=$qty;$r['subtotal']=$qty*(float)$r['harga'];$subtotal+=$r['subtotal'];$items[]=$r;}
if(!$items){header('Location: keranjang.php');exit;}
$promoError='';$promoRow=null;$diskon=0;$kode=$_SESSION['promo_kode']??'';
if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['gunakan_promo'])){
    $kode=strtoupper(trim($_POST['kode_promo']??''));
    $s=$conn->prepare("SELECT * FROM promo WHERE UPPER(kode_promo)=? AND status='aktif' AND CURDATE() BETWEEN tanggal_mulai AND tanggal_selesai LIMIT 1");
    $s->bind_param('s',$kode);$s->execute();$promoRow=$s->get_result()->fetch_assoc();
    if(!$promoRow){unset($_SESSION['promo_kode']);header('Location: checkout.php?promo_error=invalid');exit;}
    if($subtotal<(float)$promoRow['minimal_pembelian']){unset($_SESSION['promo_kode']);header('Location: checkout.php?promo_error=minimal');exit;}
    $_SESSION['promo_kode']=$kode;header('Location: checkout.php?promo_success=1');exit;
}
if($kode!==''){$s=$conn->prepare("SELECT * FROM promo WHERE kode_promo=? AND status='aktif' AND CURDATE() BETWEEN tanggal_mulai AND tanggal_selesai LIMIT 1");$s->bind_param('s',$kode);$s->execute();$promoRow=$s->get_result()->fetch_assoc();if($promoRow&&$subtotal>=(float)$promoRow['minimal_pembelian'])$diskon=$promoRow['tipe_diskon']==='persen'?$subtotal*(float)$promoRow['nilai_diskon']/100:min($subtotal,(float)$promoRow['nilai_diskon']);else{$promoRow=null;unset($_SESSION['promo_kode']);}}
$me=current_customer($conn);$meja=$conn->query("SELECT nomor_meja FROM meja WHERE status='tersedia' ORDER BY nomor_meja");
$pageTitle='Checkout';require '_header.php';?>
<div class="section-head"><h2>Checkout</h2><a href="keranjang.php">← Kembali ke keranjang</a></div>
<?php if(!empty($_SESSION['checkout_error'])):?><div class="notice error"><?=h($_SESSION['checkout_error'])?></div><?php unset($_SESSION['checkout_error']);endif?>
<?php if(($_GET['promo_error']??'')==='invalid'):?><div class="notice error">Kode promo tidak ditemukan, belum aktif, atau sudah melewati masa berlaku. Periksa kembali kode promo dari halaman Beranda.</div><?php elseif(($_GET['promo_error']??'')==='minimal'):?><div class="notice error">Subtotal belanja belum memenuhi minimal pembelian promo.</div><?php elseif(isset($_GET['promo_success'])):?><div class="notice">Kode promo berhasil diterapkan. Periksa nilai diskon pada ringkasan belanja.</div><?php endif?>
<div class="row"><section class="panel"><h3>Informasi Pesanan</h3><form action="proses_checkout.php" method="post">
<div class="field"><label>Nama pelanggan</label><input value="<?=h($me['nama']??'')?>" disabled></div><div class="field"><label>Nomor WhatsApp</label><input value="<?=h($me['no_telp']??'')?>" disabled><small class="muted">Jika perlu mengubahnya, buka menu Profil terlebih dahulu.</small></div>
<div class="field"><label for="tipe">Tipe pesanan</label><select name="tipe_pesanan" id="tipe" required><option value="take_away">Bawa Pulang (ambil di outlet)</option><option value="dine_in">Makan di Tempat</option></select></div>
<div class="field" id="mejaWrap" style="display:none"><label for="nomor_meja">Nomor meja</label><select name="nomor_meja" id="nomor_meja"><option value="">Pilih meja</option><?php if($meja&&$meja->num_rows):while($m=$meja->fetch_assoc()):?><option value="<?=h($m['nomor_meja'])?>">Meja <?=h($m['nomor_meja'])?></option><?php endwhile;else:for($i=1;$i<=10;$i++):?><option value="<?=$i?>">Meja <?=$i?></option><?php endfor;endif?></select><small class="muted">Pilihan default 1–10 ditampilkan jika admin belum mengatur data meja.</small></div>
<div class="field"><label for="metode">Metode pembayaran</label><select name="metode_pembayaran" id="metode" required><option value="cash">Tunai di outlet</option><option value="qris"<?=mt_ready()?'':' disabled'?>>QRIS (via Midtrans)<?=mt_ready()?'':' - belum tersedia'?></option></select><small class="muted" id="metodeInfo"></small></div>
<div class="field"><label>Catatan (opsional)</label><textarea name="catatan" rows="3" placeholder="Contoh: cuko dipisah"></textarea></div><button class="btn" type="submit">Buat Pesanan</button></form></section>
<section class="panel"><h3>Ringkasan Belanja</h3><?php foreach($items as $it):?><p><?=h($it['nama_produk'])?> × <?=$it['jumlah']?> <span style="float:right"><?=rp($it['subtotal'])?></span></p><?php endforeach?><hr><div class="total"><span>Subtotal</span><span><?=rp($subtotal)?></span></div>
<form method="post" action="checkout.php" class="field"><label for="kode_promo">Kode promo</label><div style="display:flex;gap:8px"><input id="kode_promo" name="kode_promo" value="<?=h($kode)?>" placeholder="Contoh: PEMPEK10" autocomplete="off" required><button class="btn" name="gunakan_promo" value="1">Pakai</button></div></form>
<?php if($promoRow):?><p class="notice">Promo <?=h($promoRow['kode_promo'])?> berhasil digunakan.</p><?php endif?><p>Diskon <span style="float:right">− <?=rp($diskon)?></span></p><div class="total"><span>Total bayar</span><span><?=rp($subtotal-$diskon)?></span></div></section></div>
<script>const tipe=document.getElementById('tipe'),wrap=document.getElementById('mejaWrap'),meja=document.getElementById('nomor_meja');function toggleMeja(){const dine=tipe.value==='dine_in';wrap.style.display=dine?'block':'none';meja.required=dine;}tipe.addEventListener('change',toggleMeja);toggleMeja();
const metode=document.getElementById('metode'),info=document.getElementById('metodeInfo');function toggleMetode(){info.textContent=metode.value==='qris'?'Setelah klik Buat Pesanan, kamu langsung diarahkan ke halaman pembayaran QRIS. Scan dengan aplikasi bank / e-wallet apa pun.':'Bayar langsung di kasir outlet. Pesanan mulai diproses setelah admin mengonfirmasi pembayaran tunai.';}metode.addEventListener('change',toggleMetode);toggleMetode();</script>
<?php require '_footer.php';?>
