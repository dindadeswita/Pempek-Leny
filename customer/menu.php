<?php
require_once '_init.php';if(empty($_SESSION['user_id'])||($_SESSION['role']??'')!=='customer'){header('Location: ../auth/login.php');exit;}
$pageTitle='Menu';$active='menu';$catId=(int)($_GET['kategori']??0);$q=trim($_GET['q']??'');
$cats=$conn->query("SELECT id,nama_kategori FROM kategori WHERE status='aktif' ORDER BY nama_kategori");
$sql="SELECT p.*,k.nama_kategori FROM produk p JOIN kategori k ON k.id=p.kategori_id WHERE p.status='tersedia' AND p.stok>0 AND k.status='aktif'";
if($catId>0)$sql.=" AND p.kategori_id=".$catId;
if($q!=='')$sql.=" AND (p.nama_produk LIKE '%".$conn->real_escape_string($q)."%' OR p.deskripsi LIKE '%".$conn->real_escape_string($q)."%')";
$sql.=" ORDER BY k.nama_kategori,p.nama_produk";$products=$conn->query($sql);require '_header.php';
?>
<div class="section-head"><h2>Menu Pempek Leny</h2></div><p class="muted">Pilih menu sesuai seleramu. Produk yang tampil adalah produk tersedia dari admin.</p>
<form class="search" method="get"><input name="q" value="<?=h($q)?>" placeholder="Cari pempek atau menu lainnya..."><?php if($catId):?><input type="hidden" name="kategori" value="<?=$catId?>"><?php endif ?><button class="btn">Cari</button><a class="btn outline" href="menu.php">Reset</a></form>
<div class="category-row" style="margin-bottom:20px"><a class="category" href="menu.php">Semua Menu</a><?php if($cats)while($c=$cats->fetch_assoc()):?><a class="category" href="menu.php?kategori=<?=(int)$c['id']?>"><?=h($c['nama_kategori'])?></a><?php endwhile ?></div>
<div class="grid"><?php if($products && $products->num_rows):while($p=$products->fetch_assoc()):$img=product_image($p['foto']);?><article class="product"><?php if($img):?><img src="<?=h($img)?>" alt="<?=h($p['nama_produk'])?>" onerror="this.style.display='none'"><?php else:?><div style="height:175px;display:grid;place-items:center;font-size:50px">🍽️</div><?php endif?><div class="product-body"><small class="muted"><?=h($p['nama_kategori'])?></small><h3><?=h($p['nama_produk'])?></h3><p><?=h(mb_strimwidth($p['deskripsi']??'',0,90,'…'))?></p><div class="price"><?=rp($p['harga'])?></div><div class="product-bottom"><span class="stock">Tersedia · <?= (int)$p['stok']?></span><a class="btn" href="detail.php?id=<?=(int)$p['id']?>">Detail</a></div></div></article><?php endwhile;else:?><div class="panel">Produk tidak ditemukan atau stok sedang habis.</div><?php endif?></div>
<?php require '_footer.php';?>
