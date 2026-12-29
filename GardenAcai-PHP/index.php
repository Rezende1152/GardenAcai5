<?php
declare(strict_types=1);
session_start();
date_default_timezone_set('America/Sao_Paulo');

// Bloqueio simples por senha antes de liberar qualquer tela do sistema.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'garden_login') {
    $typedPassword = (string)($_POST['password'] ?? '');
    if (hash_equals('1', $typedPassword)) {
        session_regenerate_id(true);
        $_SESSION['garden_authenticated'] = true;
        $redirectPage = (string)($_GET['p'] ?? '');
        header('Location: ' . ($redirectPage !== '' ? '?p=' . rawurlencode($redirectPage) : './'));
        exit;
    }
    $_SESSION['garden_login_error'] = 'Senha incorreta. Tente novamente.';
    $redirectPage = (string)($_GET['p'] ?? '');
    header('Location: ' . ($redirectPage !== '' ? '?p=' . rawurlencode($redirectPage) : './'));
    exit;
}

if (empty($_SESSION['garden_authenticated'])) {
    $loginError = (string)($_SESSION['garden_login_error'] ?? '');
    unset($_SESSION['garden_login_error']);
    $kitchenLogin = (($_GET['p'] ?? '') === 'painel_cozinha');
    ?><!doctype html>
    <html lang="pt-BR">
    <head>
      <meta charset="utf-8">
      <meta name="viewport" content="width=device-width, initial-scale=1">
      <title>Entrar — Garden Açaí</title>
      <?php if ($kitchenLogin): ?><meta http-equiv="refresh" content="2"><?php endif; ?>
      <style>
        *{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;background:linear-gradient(135deg,#211033,#43205f);font-family:Arial,sans-serif;color:#fff;padding:24px}
        .login{width:min(390px,100%);background:#fff;color:#2b1740;border-radius:20px;padding:32px;box-shadow:0 18px 60px #0005;text-align:center}
        .login img{width:112px;height:112px;object-fit:contain;margin-bottom:8px}.login h1{margin:4px 0 6px;font-size:26px}.login p{margin:0 0 22px;color:#6b6074}
        .login input{width:100%;height:52px;border:1px solid #cfc6d8;border-radius:10px;padding:0 15px;font-size:22px;text-align:center;outline:none}
        .login input:focus{border-color:#5c2a83;box-shadow:0 0 0 3px #5c2a8322}
        .login button{width:100%;height:50px;margin-top:14px;border:0;border-radius:10px;background:#5b2b80;color:#fff;font-size:17px;font-weight:700;cursor:pointer}
        .error{color:#b42318;font-weight:700;margin:12px 0 0}
      </style>
    </head>
    <body><main class="login">
      <img src="assets/logo.webp" alt="Garden Açaí">
      <h1>Garden Açaí</h1><p>Digite a senha para acessar o sistema</p>
      <form method="post">
        <input type="hidden" name="action" value="garden_login">
        <input type="password" name="password" placeholder="Senha" inputmode="numeric" autocomplete="current-password" autofocus required>
        <button type="submit">Entrar</button>
      </form>
      <?php if ($loginError !== ''): ?><div class="error"><?= htmlspecialchars($loginError, ENT_QUOTES, 'UTF-8') ?></div><?php endif; ?>
    </main></body></html><?php
    exit;
}
$gardenDataDir = getenv('GARDEN_DATA_DIR') ?: (__DIR__ . '/data');
if (!is_dir($gardenDataDir)) mkdir($gardenDataDir, 0775, true);
define('DB_FILE', rtrim($gardenDataDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'garden.sqlite');
define('BACKUP_DIR', rtrim($gardenDataDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'backups');

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    if (!is_dir(__DIR__.'/data')) mkdir(__DIR__.'/data',0775,true);
    $pdo = new PDO('sqlite:'.DB_FILE);
    $pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $pdo->exec('PRAGMA journal_mode = WAL');
    $pdo->exec("CREATE TABLE IF NOT EXISTS categories(id INTEGER PRIMARY KEY AUTOINCREMENT,name TEXT NOT NULL UNIQUE)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS products(id INTEGER PRIMARY KEY AUTOINCREMENT,name TEXT NOT NULL,price REAL NOT NULL DEFAULT 0,category_id INTEGER,barcode TEXT,active INTEGER NOT NULL DEFAULT 1,FOREIGN KEY(category_id) REFERENCES categories(id) ON DELETE SET NULL)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS addons(id INTEGER PRIMARY KEY AUTOINCREMENT,name TEXT NOT NULL,group_name TEXT NOT NULL,price REAL NOT NULL DEFAULT 0,active INTEGER NOT NULL DEFAULT 1)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS cash_sessions(id INTEGER PRIMARY KEY AUTOINCREMENT,opened_at TEXT NOT NULL,opening_cash REAL NOT NULL,closed_at TEXT,closing_cash REAL,expected_cash REAL,difference REAL,status TEXT NOT NULL DEFAULT 'open')");
    $pdo->exec("CREATE TABLE IF NOT EXISTS cash_movements(id INTEGER PRIMARY KEY AUTOINCREMENT,session_id INTEGER NOT NULL,type TEXT NOT NULL,amount REAL NOT NULL,reason TEXT NOT NULL,created_at TEXT NOT NULL,FOREIGN KEY(session_id) REFERENCES cash_sessions(id))");
    $pdo->exec("CREATE TABLE IF NOT EXISTS sales(id INTEGER PRIMARY KEY AUTOINCREMENT,session_id INTEGER NOT NULL,created_at TEXT NOT NULL,total REAL NOT NULL,status TEXT NOT NULL DEFAULT 'completed',cancel_reason TEXT,FOREIGN KEY(session_id) REFERENCES cash_sessions(id))");
    $pdo->exec("CREATE TABLE IF NOT EXISTS sale_items(id INTEGER PRIMARY KEY AUTOINCREMENT,sale_id INTEGER NOT NULL,name TEXT NOT NULL,qty INTEGER NOT NULL,unit_price REAL NOT NULL,total REAL NOT NULL,details TEXT,FOREIGN KEY(sale_id) REFERENCES sales(id))");
    $pdo->exec("CREATE TABLE IF NOT EXISTS sale_item_addons(id INTEGER PRIMARY KEY AUTOINCREMENT,sale_item_id INTEGER NOT NULL,name TEXT NOT NULL,qty INTEGER NOT NULL,unit_price REAL NOT NULL,FOREIGN KEY(sale_item_id) REFERENCES sale_items(id))");
    $pdo->exec("CREATE TABLE IF NOT EXISTS payments(id INTEGER PRIMARY KEY AUTOINCREMENT,sale_id INTEGER NOT NULL,method TEXT NOT NULL,amount REAL NOT NULL,FOREIGN KEY(sale_id) REFERENCES sales(id))");
    $pdo->exec("CREATE TABLE IF NOT EXISTS settings(k TEXT PRIMARY KEY,v TEXT NOT NULL)");
    $pdo->exec("CREATE TABLE IF NOT EXISTS kitchen_orders(id INTEGER PRIMARY KEY AUTOINCREMENT,session_key TEXT NOT NULL UNIQUE,payload TEXT NOT NULL,status TEXT NOT NULL DEFAULT 'active',created_at TEXT NOT NULL,updated_at TEXT NOT NULL,observations TEXT NOT NULL DEFAULT '')");
    $kitchenCols=$pdo->query("PRAGMA table_info(kitchen_orders)")->fetchAll(PDO::FETCH_COLUMN,1);
    if(!in_array('observations',$kitchenCols,true))$pdo->exec("ALTER TABLE kitchen_orders ADD COLUMN observations TEXT NOT NULL DEFAULT ''");
    $salesCols=$pdo->query("PRAGMA table_info(sales)")->fetchAll(PDO::FETCH_COLUMN,1);
    if(!in_array('cash_received',$salesCols,true))$pdo->exec("ALTER TABLE sales ADD COLUMN cash_received REAL NOT NULL DEFAULT 0");
    if(!in_array('change_due',$salesCols,true))$pdo->exec("ALTER TABLE sales ADD COLUMN change_due REAL NOT NULL DEFAULT 0");
    if(!in_array('observations',$salesCols,true))$pdo->exec("ALTER TABLE sales ADD COLUMN observations TEXT NOT NULL DEFAULT ''");
    if(!in_array('discount',$salesCols,true))$pdo->exec("ALTER TABLE sales ADD COLUMN discount REAL NOT NULL DEFAULT 0");

    $count=(int)$pdo->query('SELECT COUNT(*) FROM categories')->fetchColumn();
    if(!$count){$pdo->exec("INSERT INTO categories(name) VALUES('Açaí'),('Bebidas'),('Outros')");}
    // Corrige os nomes cadastrados incorretamente nos toppings, preservando preços e histórico.
    $pdo->exec("UPDATE addons SET name='Calda de chocolate' WHERE group_name='Toppings' AND name='Gala de chocolate'");
    $pdo->exec("UPDATE addons SET name='Calda de morango' WHERE group_name='Toppings' AND name='Gala de morango'");
    $count=(int)$pdo->query('SELECT COUNT(*) FROM addons')->fetchColumn();
    if(!$count){
      $seed=[
       ['Banana','Gratuitos',0],['Aveia','Gratuitos',0],['Leite condensado','Gratuitos',0],['Calda de morango','Gratuitos',0],['Mamão','Gratuitos',0],['Granulado','Gratuitos',0],['Leite em pó','Gratuitos',0],['Calda de chocolate','Gratuitos',0],['Manga','Gratuitos',0],['Chocolate preto','Gratuitos',0],['Chocolate branco','Gratuitos',0],
       ['Ninho','Cremes',6],['Avelã','Cremes',6],['Cookies','Cremes',6],['Pistache','Cremes',6],['Nutella','Cremes',8],['Amendoim','Cremes',6],['Chocolate preto','Cremes',5],['Chocolate branco','Cremes',5],['Morango (creme)','Cremes',4],['Raffaello','Cremes',6],
       ['Banana','Frutas',2],['Manga','Frutas',3],['Morango','Frutas',4],['Uva','Frutas',3],['Kiwi','Frutas',4],
       ['Aveia','Fitness',3],['Mel','Fitness',3],['Granola','Fitness',3],['Pasta de amendoim','Fitness',4],
       ['Bala de goma','Toppings',3],['Calda de chocolate','Toppings',2],['Calda de morango','Toppings',2],['Chocoball','Toppings',4],['Confete','Toppings',4],['Gotas de chocolate preto','Toppings',4],['Gotas de chocolate branco','Toppings',4],['Leite em pó','Toppings',3],['Leite condensado','Toppings',3],['Amendoim granulado','Toppings',3],['Paçoca','Toppings',3],['Sonho de Valsa','Toppings',4],['Ouro Branco','Toppings',4],['Nescau Cereal','Toppings',4],['Coco ralado','Toppings',4],['Ovomaltine','Toppings',4],['Bis preto','Toppings',4],['Bis branco','Toppings',4],['Canudo de chocolate','Toppings',2]
      ];
      $st=$pdo->prepare('INSERT INTO addons(name,group_name,price) VALUES(?,?,?)');foreach($seed as $a)$st->execute($a);
    }

    // Corrige o volume do milk shake de R$ 21,90 sem perder o cadastro existente.
    $pdo->exec("UPDATE products SET name='MILK SHAKE 330ML' WHERE name='MILK SHAKE 350ML'");

    // Corrige o nome do Sundae e garante os novos produtos sem duplicar cadastros.
    $pdo->exec("UPDATE products SET name='SUNDAE GEMILK' WHERE UPPER(name) IN ('SUNDAI GEMILK','SUNDAE')");

    // Categorias e produtos iniciais da tela enviada pelo usuário.
    $catalog = [
      'AÇAÍ' => [
        ['AÇAÍ COPO 250ML',15.00],['AÇAÍ COPO 330ML',18.00],['AÇAÍ COPO 440ML',22.00],
        ['AÇAÍ COPO 550ML',25.00],['AÇAÍ COPO 700ML',32.00],['AÇAÍ NA TAÇA 350ML',29.90],
        ['BARCA P',40.00],['BARCA G',60.00]
      ],
      'BEBIDAS' => [
        ['ÁGUA COM GÁS CRISTALINA',4.00],['ÁGUA COM GÁS THERMAS 510ML',4.00],
        ['ÁGUA SEM GÁS CRISTALINA 510ML',4.00],['COCA COLA ZERO CAFEÍNA',7.00],
        ['COCA COLA ZERO LATA',7.00],['FANTA LARANJA LATA',7.00],
        ['GUARANÁ LATA',7.00],['GUARANÁ LATA ZERO',7.00],['SPRITE LATA',7.00],['SPRITE LATA ZERO',7.00]
      ],
      'BUFFET' => [['BUFFET SORVETE KG',95.00]],
      'CREPES' => [
        ['CREPE FRANCÊS DOCE',34.90],['CREPE FRANCÊS SALGADO',31.90],
        ['CREPE SUÍÇO DUPLO',20.00],['CREPE SUÍÇO SIMPLES',16.00],['CREPE SUÍÇO TRIPLO',24.00]
      ],
      'PICOLÉS' => [
        ['PICOLÉ AÇAÍ GUARANÁ',15.90],['PICOLÉ ZERO LACTOSE',15.90],['PICOLÉ MINI SAIA',5.50],
        ['PICOLÉ MILHO VERDE',5.50],['PICOLÉ NAPOLITANO',10.00],['PICOLÉ UNICÓRNIO',13.90],
        ['PICOLÉ SPECIAL',11.90],['PICOLÉ MOLEQUINHO',13.90],['PICOLÉ SUPERKITO',14.90],
        ['PICOLÉ FRUTICOCO',14.90],['PICOLÉ GREGO',12.90],['PICOLÉ ITUZINHO',8.90],['PICOLÉ DE FRUTA',3.00],['PICOLÉ PRIME',12.90]
      ],
      'SORVETES' => [
        ['EXPLOSÃO GARDEN',29.90],['GEMILK SORVETE FLOCOS',28.90],
        ['GEMILK SORVETE PISTACHE/FERRERO',33.90],['MILK SHAKE 550ML',28.90],
        ['MILK SHAKE 330ML',21.90],['SUNDAE GEMILK',4.90],['COPÃO',5.50],['MORENINHA',4.90]
      ]
    ];
    foreach ($catalog as $categoryName => $items) {
      $st = $pdo->prepare('INSERT OR IGNORE INTO categories(name) VALUES(?)');
      $st->execute([$categoryName]);
      $st = $pdo->prepare('SELECT id FROM categories WHERE name=? COLLATE NOCASE');
      $st->execute([$categoryName]); $categoryId=(int)$st->fetchColumn();
      foreach ($items as [$productName,$price]) {
        $check=$pdo->prepare('SELECT id FROM products WHERE name=? LIMIT 1');
        $check->execute([$productName]);
        $existingId=$check->fetchColumn();
        if (!$existingId) {
          $ins=$pdo->prepare('INSERT INTO products(name,price,category_id,active) VALUES(?,?,?,1)');
          $ins->execute([$productName,$price,$categoryId]);
        }
      }
    }

    // Atualiza os picolés cadastrados anteriormente sem apagar o histórico de vendas.
    $popsCategory=(int)$pdo->query("SELECT id FROM categories WHERE name='PICOLÉS' COLLATE NOCASE")->fetchColumn();
    if($popsCategory){
      $pdo->prepare('UPDATE products SET active=0 WHERE category_id=?')->execute([$popsCategory]);
      $pops=[
        ['PICOLÉ AÇAÍ GUARANÁ',15.90],['PICOLÉ ZERO LACTOSE',15.90],['PICOLÉ MINI SAIA',5.50],
        ['PICOLÉ MILHO VERDE',5.50],['PICOLÉ NAPOLITANO',10.00],['PICOLÉ UNICÓRNIO',13.90],
        ['PICOLÉ SPECIAL',11.90],['PICOLÉ MOLEQUINHO',13.90],['PICOLÉ SUPERKITO',14.90],
        ['PICOLÉ FRUTICOCO',14.90],['PICOLÉ GREGO',12.90],['PICOLÉ ITUZINHO',8.90],['PICOLÉ DE FRUTA',3.00],['PICOLÉ PRIME',12.90]
      ];
      $find=$pdo->prepare('SELECT id FROM products WHERE name=? LIMIT 1');
      $update=$pdo->prepare('UPDATE products SET price=?,category_id=?,active=1 WHERE id=?');
      $insert=$pdo->prepare('INSERT INTO products(name,price,category_id,active) VALUES(?,?,?,1)');
      foreach($pops as [$name,$price]){$find->execute([$name]);$id=$find->fetchColumn();if($id)$update->execute([$price,$popsCategory,$id]);else $insert->execute([$name,$price,$popsCategory]);}
    }

    // Garante os produtos novos/corrigidos também em bancos já existentes.
    $sorvetesCategory=(int)$pdo->query("SELECT id FROM categories WHERE name='SORVETES' COLLATE NOCASE")->fetchColumn();
    if($sorvetesCategory){
      $ensureProduct=$pdo->prepare('SELECT id FROM products WHERE UPPER(name)=UPPER(?) LIMIT 1');
      $updateProduct=$pdo->prepare('UPDATE products SET name=?,price=?,category_id=?,active=1 WHERE id=?');
      $insertProduct=$pdo->prepare('INSERT INTO products(name,price,category_id,active) VALUES(?,?,?,1)');
      foreach([['SUNDAE GEMILK',4.90],['COPÃO',5.50],['MORENINHA',4.90]] as [$name,$price]){
        $ensureProduct->execute([$name]);$id=$ensureProduct->fetchColumn();
        if($id)$updateProduct->execute([$name,$price,$sorvetesCategory,$id]);else $insertProduct->execute([$name,$price,$sorvetesCategory]);
      }
    }
    if($popsCategory){
      $ensureProduct->execute(['PICOLÉ DE FRUTA']);$id=$ensureProduct->fetchColumn();
      if($id)$updateProduct->execute(['PICOLÉ DE FRUTA',3.00,$popsCategory,$id]);else $insertProduct->execute(['PICOLÉ DE FRUTA',3.00,$popsCategory]);
    }

    // Completa os 12 acompanhamentos gratuitos conforme o cardápio enviado.
    $freeAddons=[
      'Banana','Mamão','Manga','Aveia','Granulado','Leite em pó',
      'Chocolate preto','Chocolate branco','Calda de chocolate','Calda de morango','Leite condensado'
    ];
    $findAddon=$pdo->prepare("SELECT id FROM addons WHERE name=? AND group_name='Gratuitos' LIMIT 1");
    $insertAddon=$pdo->prepare("INSERT INTO addons(name,group_name,price,active) VALUES(?,'Gratuitos',0,1)");
    foreach($freeAddons as $addonName){$findAddon->execute([$addonName]);if(!$findAddon->fetchColumn())$insertAddon->execute([$addonName]);}
    // Evita que os três itens agora gratuitos continuem aparecendo como opções pagas duplicadas.
    $pdo->exec("UPDATE addons SET active=0 WHERE (name='Chocolate preto' AND group_name='Cremes') OR (name='Chocolate branco' AND group_name='Cremes')");
    $pdo->exec("UPDATE addons SET active=0 WHERE name='Morango' AND group_name='Gratuitos'");
    $pdo->exec("UPDATE addons SET active=1 WHERE name='Morango' AND group_name='Frutas'");
    // Complementos gratuitos exclusivos da taça, extraídos das combinações do cardápio.
    $tacaFreeAddons=['Nutella','Morango','Bis','Creme de Ninho','Oreo','Creme Raffaello','Coco ralado','Granola','Mel','Pasta de amendoim','Paçoca'];
    $findTacaAddon=$pdo->prepare("SELECT id FROM addons WHERE name=? AND group_name='Gratuitos Taça' LIMIT 1");
    $insertTacaAddon=$pdo->prepare("INSERT INTO addons(name,group_name,price,active) VALUES(?,'Gratuitos Taça',0,1)");
    foreach($tacaFreeAddons as $addonName){$findTacaAddon->execute([$addonName]);if(!$findTacaAddon->fetchColumn())$insertTacaAddon->execute([$addonName]);}
    // Acompanhamentos gratuitos exclusivos do Explosão Garden (salada de fruta).
    $explosaoFreeAddons=['Aveia','Granola','Mel','Pasta de amendoim','Açaí'];
    $findExplosao=$pdo->prepare("SELECT id FROM addons WHERE name=? AND group_name='Gratuitos Explosão' LIMIT 1");
    $insertExplosao=$pdo->prepare("INSERT INTO addons(name,group_name,price,active) VALUES(?,'Gratuitos Explosão',0,1)");
    foreach($explosaoFreeAddons as $addonName){$findExplosao->execute([$addonName]);if(!$findExplosao->fetchColumn())$insertExplosao->execute([$addonName]);}
    return $pdo;
}
function h($s):string{return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');}
function money($n):string{return 'R$ '.number_format((float)$n,2,',','.');}
function num($s):float{
    $s=trim((string)$s); if($s==='')return 0.0;
    $s=preg_replace('/[^0-9,.-]/','',$s);
    if(str_contains($s,',')){$s=str_replace('.','',$s);$s=str_replace(',','.',$s);}
    return is_numeric($s)?(float)$s:0.0;
}
function go(string $p=''):never{header('Location: ?p='.urlencode($p));exit;}
function flash(string $m):void{$_SESSION['flash']=$m;}
function backup_db():void{
 if(!is_dir(BACKUP_DIR))mkdir(BACKUP_DIR,0775,true);
 $dest=BACKUP_DIR.'/garden-'.date('Y-m-d_H-i-s').'.sqlite';
 $src=new SQLite3(DB_FILE,SQLITE3_OPEN_READONLY);$src->backup(new SQLite3($dest));$src->close();
}
$pdo=db();
if(!isset($_SESSION['cart']))$_SESSION['cart']=[];
if($_SERVER['REQUEST_METHOD']==='POST'){
 $a=$_POST['action']??'';
 try {
  if($a==='open_cash'){
   $open=$pdo->query("SELECT id FROM cash_sessions WHERE status='open' LIMIT 1")->fetchColumn();
   if($open)throw new Exception('Já existe um caixa aberto.');
   $st=$pdo->prepare("INSERT INTO cash_sessions(opened_at,opening_cash,status) VALUES(?,?, 'open')");
   $st->execute([date('Y-m-d H:i:s'),num($_POST['opening_cash']??0)]);
   flash('Caixa aberto com sucesso.');
  } elseif($a==='close_cash'){
   $s=$pdo->query("SELECT * FROM cash_sessions WHERE status='open' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
   if(!$s)throw new Exception('Não há caixa aberto.');
   $st=$pdo->prepare("SELECT COALESCE(SUM(p.amount),0) FROM payments p JOIN sales v ON v.id=p.sale_id WHERE v.session_id=? AND v.status='completed' AND p.method='Dinheiro'");
   $st->execute([$s['id']]);$cashSales=(float)$st->fetchColumn();
   $m=$pdo->prepare("SELECT COALESCE(SUM(CASE WHEN type='suprimento' THEN amount ELSE -amount END),0) FROM cash_movements WHERE session_id=?");$m->execute([$s['id']]);$moves=(float)$m->fetchColumn();
   $expected=(float)$s['opening_cash']+$cashSales+$moves;$counted=num($_POST['closing_cash']??0);
   $st=$pdo->prepare("UPDATE cash_sessions SET closed_at=?,closing_cash=?,expected_cash=?,difference=?,status='closed' WHERE id=?");
   $st->execute([date('Y-m-d H:i:s'),$counted,$expected,$counted-$expected,$s['id']]);backup_db();flash('Caixa fechado. Backup automático criado.');
  } elseif($a==='cash_move'){
   $s=$pdo->query("SELECT id FROM cash_sessions WHERE status='open' ORDER BY id DESC LIMIT 1")->fetchColumn();
   if(!$s)throw new Exception('Abra o caixa antes de lançar movimentações.');
   $amount=num($_POST['amount']??0);
   if($amount<=0)throw new Exception('Informe um valor válido.');
   $type=$_POST['type']==='entrada'?'suprimento':'sangria';$reason='';
   $st=$pdo->prepare('INSERT INTO cash_movements(session_id,type,amount,reason,created_at) VALUES(?,?,?,?,?)');$st->execute([$s,$type,$amount,$reason,date('Y-m-d H:i:s')]);flash('Movimentação registrada.');
  } elseif($a==='add_cart_acai'){
   $sizes=['250'=>15,'330'=>18,'440'=>22,'550'=>25,'700'=>32,'350t'=>29.90];$size=$_POST['size']??'440';
   if(!isset($sizes[$size]))throw new Exception('Tamanho inválido.');
   $base=$_POST['base']??'Açaí tradicional';if(!in_array($base,['Açaí tradicional','Açaí + cupuaçu','Açaí + grego','Só cupuaçu','Só grego'],true))throw new Exception('Base inválida.');
   $free=[];foreach(($_POST['free']??[]) as $id=>$q){$q=(int)$q;if($q>0)$free[(int)$id]=$q;}
   $freeLimit=match($size){'250','330'=>2,'440','550'=>3,'700'=>4,'350t'=>3,default=>2};
   if(array_sum($free)>$freeLimit)throw new Exception('Este tamanho permite até '.$freeLimit.' opções gratuitas.');
   $paid=[];if($size!=='350t'){foreach(($_POST['paid']??[]) as $id=>$q){$q=(int)$q;if($q>0)$paid[(int)$id]=$q;}}
   if(count($paid)>2)throw new Exception('Você pode escolher no máximo 2 tipos diferentes de adicionais pagos.');
   $all=$pdo->query('SELECT * FROM addons WHERE active=1')->fetchAll(PDO::FETCH_UNIQUE|PDO::FETCH_ASSOC);
   $extras=0;$details=[];$addonRows=[];
   foreach($free as $id=>$q){$allowedGroups=$size==='350t'?['Gratuitos','Gratuitos Taça']:['Gratuitos'];if(!isset($all[$id])||!in_array($all[$id]['group_name'],$allowedGroups,true))throw new Exception('Adicional gratuito inválido.');$details[]=$q.'x '.$all[$id]['name'];$addonRows[]=[$all[$id]['name'],$q,0];}
   foreach($paid as $id=>$q){if(!isset($all[$id])||$all[$id]['group_name']==='Gratuitos')throw new Exception('Adicional pago inválido.');$unit=(float)$all[$id]['price'];$extras+=$unit*$q;$details[]=$q.'x '.$all[$id]['name'];$addonRows[]=[$all[$id]['name'],$q,$unit];}
   $price=$sizes[$size]+$extras;$qty=max(1,(int)($_POST['acai_qty']??1));
   $acaiName=$size==='350t'?'Açaí na taça 350 ml':'Açaí '.$size.' ml';$_SESSION['cart'][]=['name'=>$acaiName,'qty'=>$qty,'unit'=>$price,'total'=>$price*$qty,'details'=>$base.'; '.implode(', ',$details),'addons'=>$addonRows];
   flash('Açaí adicionado à venda.');go('vendas');
  } elseif($a==='add_cart_barca'){
   $id=(int)($_POST['product_id']??0);
   $st=$pdo->prepare("SELECT p.* FROM products p JOIN categories c ON c.id=p.category_id WHERE p.id=? AND p.active=1 AND c.name='AÇAÍ'");$st->execute([$id]);$product=$st->fetch(PDO::FETCH_ASSOC);
   if(!$product || !in_array(strtoupper($product['name']),['BARCA P','BARCA G'],true))throw new Exception('Barca não encontrada.');
   $isLarge=strtoupper($product['name'])==='BARCA G';$freeLimit=$isLarge?3:2;$paidLimit=$isLarge?5:3;
   $free=[];foreach(($_POST['free']??[]) as $aid=>$q){$q=(int)$q;if($q>0)$free[(int)$aid]=$q;}
   if(array_sum($free)>$freeLimit)throw new Exception('Limite de acompanhamentos gratuitos excedido.');
   $paid=[];foreach(($_POST['paid']??[]) as $aid=>$q){$q=(int)$q;if($q>0)$paid[(int)$aid]=$q;}
   if(array_sum($paid)>$paidLimit)throw new Exception('Limite de acompanhamentos adicionais excedido.');
   $all=$pdo->query('SELECT * FROM addons WHERE active=1')->fetchAll(PDO::FETCH_UNIQUE|PDO::FETCH_ASSOC);
   $extras=0;$details=[];$addonRows=[];
   foreach($free as $aid=>$q){if(!isset($all[$aid])||$all[$aid]['group_name']!=='Gratuitos')throw new Exception('Acompanhamento gratuito inválido.');$details[]=$q.'x '.$all[$aid]['name'];$addonRows[]=[$all[$aid]['name'],$q,0];}
   foreach($paid as $aid=>$q){if(!isset($all[$aid])||$all[$aid]['group_name']==='Gratuitos')throw new Exception('Acompanhamento adicional inválido.');$unit=(float)$all[$aid]['price'];$extras+=$unit*$q;$details[]=$q.'x '.$all[$aid]['name'];$addonRows[]=[$all[$aid]['name'],$q,$unit];}
   $price=(float)$product['price']+$extras;$qty=max(1,(int)($_POST['qty']??1));
   $_SESSION['cart'][]=['name'=>$product['name'],'qty'=>$qty,'unit'=>$price,'total'=>$price*$qty,'details'=>implode(', ',$details),'addons'=>$addonRows];
   flash('Barca adicionada à venda.');go('vendas');
  } elseif($a==='add_cart_buffet'){
   $id=(int)($_POST['product_id']??0);$kg=num($_POST['weight_kg']??0);
   $st=$pdo->prepare("SELECT p.* FROM products p JOIN categories c ON c.id=p.category_id WHERE p.id=? AND p.active=1 AND c.name='BUFFET'");$st->execute([$id]);$p=$st->fetch(PDO::FETCH_ASSOC);
   if(!$p)throw new Exception('Produto de buffet não encontrado.');
   if($kg<=0)throw new Exception('Informe o peso da balança em quilos.');
   $kgPrice=(float)$p['price'];$total=round($kg*$kgPrice,2);
   $_SESSION['cart'][]=['name'=>$p['name'],'qty'=>1,'unit'=>$total,'total'=>$total,'details'=>number_format($kg,3,',','.').' kg × '.money($kgPrice).'/kg','addons'=>[]];
   flash('Buffet calculado e adicionado à venda.');go('vendas');
  } elseif($a==='add_cart_explosao'){
   $id=(int)($_POST['product_id']??0);$qty=max(1,(int)($_POST['qty']??1));
   $st=$pdo->prepare("SELECT p.* FROM products p JOIN categories c ON c.id=p.category_id WHERE p.id=? AND p.active=1 AND c.name='SORVETES' AND UPPER(p.name)='EXPLOSÃO GARDEN'");$st->execute([$id]);$product=$st->fetch(PDO::FETCH_ASSOC);
   if(!$product)throw new Exception('Explosão Garden não encontrado.');
   $chosen=[];foreach(($_POST['free']??[]) as $aid=>$q){$q=(int)$q;if($q>0)$chosen[(int)$aid]=$q;}
   if(array_sum($chosen)>2)throw new Exception('Escolha no máximo 2 acompanhamentos gratuitos.');
   $allowed=$pdo->query("SELECT id,name FROM addons WHERE active=1 AND group_name='Gratuitos Explosão'")->fetchAll(PDO::FETCH_KEY_PAIR);
   $details=[];$addonRows=[];
   foreach($chosen as $aid=>$q){if(!isset($allowed[$aid]))throw new Exception('Acompanhamento gratuito inválido.');$details[]=$q.'x '.$allowed[$aid];$addonRows[]=[$allowed[$aid],$q,0];}
   $_SESSION['cart'][]=['name'=>$product['name'],'qty'=>$qty,'unit'=>(float)$product['price'],'total'=>$qty*(float)$product['price'],'details'=>implode(', ',$details),'addons'=>$addonRows];
   flash('Explosão Garden adicionado à venda.');go('vendas');
  } elseif($a==='add_cart_product'){
   $id=(int)($_POST['product_id']??0);$q=max(1,(int)($_POST['qty']??1));
   $st=$pdo->prepare('SELECT * FROM products WHERE id=? AND active=1');$st->execute([$id]);$p=$st->fetch(PDO::FETCH_ASSOC);
   if(!$p)throw new Exception('Produto não encontrado.');
   $_SESSION['cart'][]=['name'=>$p['name'],'qty'=>$q,'unit'=>(float)$p['price'],'total'=>$q*(float)$p['price'],'details'=>'','addons'=>[]];
   flash('Produto adicionado à venda.');go('vendas');
  } elseif($a==='add_cart_milkshake'){
   $id=(int)($_POST['product_id']??0);$q=max(1,(int)($_POST['qty']??1));
   $st=$pdo->prepare('SELECT p.* FROM products p WHERE p.id=? AND p.active=1');$st->execute([$id]);$p=$st->fetch(PDO::FETCH_ASSOC);
   if(!$p||stripos($p['name'],'MILK SHAKE')===false)throw new Exception('Milk shake não encontrado.');
   $allowed=['Morango','Chocolate especial','Ninho com morango','Ovomaltine'];$flavor=trim((string)($_POST['flavor']??''));
   if(!in_array($flavor,$allowed,true))throw new Exception('Selecione um sabor válido para o milk shake.');
   $_SESSION['cart'][]=['name'=>$p['name'],'qty'=>$q,'unit'=>(float)$p['price'],'total'=>$q*(float)$p['price'],'details'=>'Sabor: '.$flavor,'addons'=>[]];
   flash('Milk shake adicionado à venda.');go('vendas');
  } elseif($a==='add_cart_crepe'){
   $id=(int)($_POST['product_id']??0);$q=max(1,(int)($_POST['qty']??1));
   $st=$pdo->prepare("SELECT p.* FROM products p JOIN categories c ON c.id=p.category_id WHERE p.id=? AND p.active=1 AND c.name='CREPES'");$st->execute([$id]);$p=$st->fetch(PDO::FETCH_ASSOC);
   if(!$p)throw new Exception('Crepe não encontrado.');
   $productName=strtoupper($p['name']);
   $isFrench=strpos($productName,'FRANC')!==false;
   $limit=$isFrench?1:((strpos($productName,'TRIPLO')!==false)?3:((strpos($productName,'DUPLO')!==false)?2:1));
   $frenchSalty=['Frango e queijo','Frango com catupiry','Queijo','Queijo com catupiry','Calabresa e queijo','Calabresa e catupiry','Presunto e queijo','Presunto'];
   $frenchSweet=['Banana e leite condensado','Banana e doce de leite','Morango e creme de avelã','Romeu e Julieta','Morango e chocolate'];
   $swissSalty=['Frango','Frango com requeijão','Calabresa e queijo','Presunto e queijo','Queijo','4 queijos','Milho e queijo'];
   $swissSweet=['Charge','Prestígio','Choquito','Leite em pó','Chocolate branco','Chocolate ao leite','Creme de avelã','Creme de ninho','Confete','Amendoim','Paçoca','Morango','Banana'];
   if($isFrench){$allowed=strpos($productName,'DOCE')!==false?$frenchSweet:$frenchSalty;$flavors=[trim($_POST['flavor']??'')];}
   else {$allowed=array_merge($swissSalty,$swissSweet);$flavors=[];if($limit===1){$flavors=[trim($_POST['flavor']??'')];}else{foreach(($_POST['flavors']??[]) as $f){$f=trim((string)$f);if($f!=='')$flavors[]=$f;}}}
   $flavors=array_slice($flavors,0,$limit);
   if(count($flavors)!==$limit)throw new Exception('Informe '.$limit.' sabor(es) para este crepe.');
   foreach($flavors as $f){if(!in_array($f,$allowed,true))throw new Exception('Selecione um sabor válido para este crepe.');}
   $detailLabel=$isFrench?'Sabor':'Sabor'.(count($flavors)>1?'es':'');
   $_SESSION['cart'][]=['name'=>$p['name'],'qty'=>$q,'unit'=>(float)$p['price'],'total'=>$q*(float)$p['price'],'details'=>$detailLabel.': '.implode(' + ',$flavors),'addons'=>[]];
   flash('Crepe adicionado à venda.');go('vendas');
  } elseif($a==='remove_cart'){
   $i=(int)($_POST['i']??-1);if(isset($_SESSION['cart'][$i]))unset($_SESSION['cart'][$i]);$_SESSION['cart']=array_values($_SESSION['cart']);flash('Item removido.');go('vendas');
  } elseif($a==='send_kitchen'){
   $cart=$_SESSION['cart']??[];if(!$cart)throw new Exception('Adicione itens antes de enviar a comanda.');
   $sessionKey=session_id();$payload=json_encode(array_values($cart),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
   $observations=trim((string)($_POST['observations']??''));$st=$pdo->prepare("INSERT INTO kitchen_orders(session_key,payload,status,created_at,updated_at,observations) VALUES(?,?, 'active',?,?,?) ON CONFLICT(session_key) DO UPDATE SET payload=excluded.payload,status='active',updated_at=excluded.updated_at,observations=excluded.observations");
   $now=date('Y-m-d H:i:s');$st->execute([$sessionKey,$payload,$now,$now,$observations]);flash('Comanda enviada para a cozinha.');go('vendas');
  } elseif($a==='clear_kitchen_order'){
   $id=(int)($_POST['order_id']??0);$st=$pdo->prepare("UPDATE kitchen_orders SET status='done',updated_at=? WHERE id=? AND status='active'");$st->execute([date('Y-m-d H:i:s'),$id]);if(!$st->rowCount())throw new Exception('Comanda não encontrada ou já encerrada.');flash('Comanda removida do painel da cozinha.');go('vendas');
  } elseif($a==='close_kitchen'){
   $st=$pdo->prepare("UPDATE kitchen_orders SET status='done',updated_at=? WHERE session_key=? AND status='active'");$st->execute([date('Y-m-d H:i:s'),session_id()]);
   if(!$st->rowCount())throw new Exception('Não há comanda ativa para encerrar.');flash('Comanda encerrada na tela da cozinha.');go('vendas');
  } elseif($a==='finish_sale'){
   $cart=$_SESSION['cart'];if(!$cart)throw new Exception('Adicione pelo menos um item.');
   $s=$pdo->query("SELECT id FROM cash_sessions WHERE status='open' ORDER BY id DESC LIMIT 1")->fetchColumn();if(!$s)throw new Exception('Abra o caixa antes de vender.');
   $subtotal=array_sum(array_column($cart,'total'));$discount=min($subtotal,max(0,num($_POST['discount']??0)));$total=max(0,round($subtotal-$discount,2));$observations=trim((string)($_POST['observations']??''));$methods=['Dinheiro','PIX','Débito','Crédito'];$payments=[];$nonCash=0;
   foreach(['PIX','Débito','Crédito'] as $method){$v=num($_POST['pay'][$method]??0);if($v>0){$payments[$method]=$v;$nonCash+=$v;}}
   $cashReceived=num($_POST['cash_received']??0);
   if($nonCash>$total+0.009)throw new Exception('Os pagamentos em cartão/PIX não podem ultrapassar o total da venda.');
   $cashDue=max(0,$total-$nonCash);
   if($cashDue>0 && $cashReceived+0.009<$cashDue)throw new Exception('O dinheiro recebido não cobre o valor restante. Confira o valor ou complete com outra forma de pagamento.');
   $cashApplied=min($cashReceived,$cashDue);$changeDue=max(0,round($cashReceived-$cashApplied,2));
   if($cashApplied>0)$payments['Dinheiro']=$cashApplied;
   $pdo->beginTransaction();
   $st=$pdo->prepare("INSERT INTO sales(session_id,created_at,total,status,cash_received,change_due,observations,discount) VALUES(?,?,?,'completed',?,?,?,?)");$st->execute([$s,date('Y-m-d H:i:s'),$total,$cashReceived,$changeDue,$observations,$discount]);$saleId=(int)$pdo->lastInsertId();
   $si=$pdo->prepare('INSERT INTO sale_items(sale_id,name,qty,unit_price,total,details) VALUES(?,?,?,?,?,?)');
   $sa=$pdo->prepare('INSERT INTO sale_item_addons(sale_item_id,name,qty,unit_price) VALUES(?,?,?,?)');
   foreach($cart as $it){$si->execute([$saleId,$it['name'],$it['qty'],$it['unit'],$it['total'],$it['details']]);$itemId=(int)$pdo->lastInsertId();foreach($it['addons'] as $ad)$sa->execute([$itemId,$ad[0],$ad[1],$ad[2]]);}
   $sp=$pdo->prepare('INSERT INTO payments(sale_id,method,amount) VALUES(?,?,?)');foreach($payments as $method=>$v)$sp->execute([$saleId,$method,$v]);
   $pdo->commit();$pdo->prepare("UPDATE kitchen_orders SET status='done',updated_at=? WHERE session_key=? AND status='active'")->execute([date('Y-m-d H:i:s'),session_id()]);$_SESSION['cart']=[];$_SESSION['last_sale']=$saleId;flash('Venda #'.$saleId.' finalizada.');go('comprovante&id='.$saleId);
  } elseif($a==='cancel_sale'){
   $id=(int)($_POST['sale_id']??0);$reason=trim($_POST['reason']??'');if($reason==='')throw new Exception('Informe o motivo do cancelamento.');
   $st=$pdo->prepare("UPDATE sales SET status='cancelled',cancel_reason=? WHERE id=? AND status='completed'");$st->execute([$reason,$id]);if(!$st->rowCount())throw new Exception('Venda não encontrada ou já cancelada.');flash('Venda cancelada; registro preservado.');go('historico');
  } elseif($a==='delete_cancelled_sale'){
   $id=(int)($_POST['sale_id']??0);
   $st=$pdo->prepare("SELECT id,status FROM sales WHERE id=?");$st->execute([$id]);$saleToDelete=$st->fetch(PDO::FETCH_ASSOC);
   if(!$saleToDelete || $saleToDelete['status']!=='cancelled')throw new Exception('Somente pedidos cancelados podem ser excluídos.');
   $pdo->beginTransaction();
   $pdo->prepare('DELETE FROM payments WHERE sale_id=?')->execute([$id]);
   $itemIds=$pdo->prepare('SELECT id FROM sale_items WHERE sale_id=?');$itemIds->execute([$id]);
   $delAddon=$pdo->prepare('DELETE FROM sale_item_addons WHERE sale_item_id=?');
   $delItems=$pdo->prepare('DELETE FROM sale_items WHERE sale_id=?');
   foreach($itemIds->fetchAll(PDO::FETCH_COLUMN) as $itemId)$delAddon->execute([$itemId]);
   $delItems->execute([$id]);
   $pdo->prepare('DELETE FROM sales WHERE id=? AND status=\'cancelled\'')->execute([$id]);
   $pdo->commit();flash('Pedido cancelado excluído permanentemente.');go('historico');
  } elseif($a==='save_product'){
   $id=(int)($_POST['id']??0);$name=trim($_POST['name']??'');$price=num($_POST['price']??0);$cat=(int)($_POST['category_id']??0)?:null;$barcode=trim($_POST['barcode']??'');
   if($name==='')throw new Exception('Informe o nome do produto.');
   if($id){$st=$pdo->prepare('UPDATE products SET name=?,price=?,category_id=?,barcode=? WHERE id=?');$st->execute([$name,$price,$cat,$barcode,$id]);}else{$st=$pdo->prepare('INSERT INTO products(name,price,category_id,barcode) VALUES(?,?,?,?)');$st->execute([$name,$price,$cat,$barcode]);}flash('Produto salvo.');go('produtos');
  } elseif($a==='toggle_product'){
   $st=$pdo->prepare('UPDATE products SET active=1-active WHERE id=?');$st->execute([(int)$_POST['id']]);flash('Situação do produto alterada.');go('produtos');
  } elseif($a==='save_addon'){
   $id=(int)($_POST['id']??0);$name=trim($_POST['name']??'');$group=trim($_POST['group_name']??'Toppings');$price=num($_POST['price']??0);
   if($name==='')throw new Exception('Informe o nome do adicional.');
   if($id){$st=$pdo->prepare('UPDATE addons SET name=?,group_name=?,price=? WHERE id=?');$st->execute([$name,$group,$price,$id]);}else{$st=$pdo->prepare('INSERT INTO addons(name,group_name,price) VALUES(?,?,?)');$st->execute([$name,$group,$price]);}flash('Adicional salvo.');go('produtos');
  } elseif($a==='toggle_addon'){
   $st=$pdo->prepare('UPDATE addons SET active=1-active WHERE id=?');$st->execute([(int)$_POST['id']]);flash('Adicional atualizado.');go('produtos');
  } elseif($a==='save_category'){
   $name=trim($_POST['name']??'');if($name==='')throw new Exception('Informe o nome da categoria.');$st=$pdo->prepare('INSERT OR IGNORE INTO categories(name) VALUES(?)');$st->execute([$name]);flash('Categoria cadastrada.');go('produtos');
  } elseif($a==='backup'){
   backup_db();flash('Backup criado na pasta backups.');go('backup');
  } elseif($a==='restore'){
   $file=basename($_POST['file']??'');$path=BACKUP_DIR.'/'.$file;
   if(!preg_match('/^garden-[0-9_-]+\\.sqlite$/',$file)||!is_file($path))throw new Exception('Backup inválido.');
   $pdo=null;copy($path,DB_FILE);flash('Backup restaurado. Atualize a página.');header('Location: ?p=inicio');exit;
  }
 } catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();flash('Erro: '.$e->getMessage());}
 if(isset($_POST['action']) && in_array($_POST['action'],['open_cash','close_cash','cash_move','save_product','toggle_product','save_addon','toggle_addon','save_category','backup']))go($_GET['p']??'inicio');
}
$page=$_GET['p']??'inicio';$msg=$_SESSION['flash']??'';unset($_SESSION['flash']);
if($page==='painel_cozinha' && isset($_GET['feed'])){header('Content-Type: application/json; charset=utf-8');$orders=$pdo->query("SELECT id,payload,created_at,observations FROM kitchen_orders WHERE status='active' ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);foreach($orders as &$order){$order['items']=json_decode($order['payload'],true)?:[];unset($order['payload']);}unset($order);echo json_encode(['orders'=>$orders],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);exit;}
$open=$pdo->query("SELECT * FROM cash_sessions WHERE status='open' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
$cart=$_SESSION['cart'];$cartTotal=array_sum(array_column($cart,'total'));
$kitchenStmt=$pdo->prepare("SELECT id,status FROM kitchen_orders WHERE session_key=?");$kitchenStmt->execute([session_id()]);$kitchenOrder=$kitchenStmt->fetch(PDO::FETCH_ASSOC);$kitchenActive=$kitchenOrder && $kitchenOrder['status']==='active';if($kitchenActive && $cart){$sync=$pdo->prepare("UPDATE kitchen_orders SET payload=?,updated_at=?,observations=CASE WHEN ?<>'' THEN ? ELSE observations END WHERE session_key=? AND status='active'");$obs=trim((string)($_POST['observations']??''));$sync->execute([json_encode(array_values($cart),JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),date('Y-m-d H:i:s'),$obs,$obs,session_id()]);}
function nav(string $p,string $label,string $current):string{return '<a class="'.($p===$current?'active':'').'" href="?p='.$p.'">'.h($label).'</a>';}
?>
<!doctype html><html lang="pt-br"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Garden Açaí</title><link rel="stylesheet" href="style.css"><style>.cash-report{max-width:1000px;margin:0 auto;background:#fff;padding:24px;color:#202020}.cash-report-head{display:flex;justify-content:space-between;align-items:flex-start;border-bottom:2px solid #333;padding-bottom:14px}.cash-report-head h2{margin:0}.cash-report-head p{margin:4px 0;font-weight:700;letter-spacing:1px}.cash-report-date{text-align:right}.cash-report-meta{display:flex;flex-wrap:wrap;gap:18px;margin:16px 0}.cash-report h3{margin:22px 0 10px;border-bottom:1px solid #bbb;padding-bottom:6px}.cash-report-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px}.cash-report-grid>div{border:1px solid #ddd;border-radius:8px;padding:12px}.cash-report-grid small,.cash-report-grid b{display:block}.cash-report-grid b{font-size:18px;margin-top:5px}.cash-report-table{width:100%;border-collapse:collapse}.cash-report-table th,.cash-report-table td{padding:8px;border-bottom:1px solid #ddd;text-align:left}.cash-report-table th:last-child,.cash-report-table td:last-child{text-align:right}.cash-report-total{font-weight:800;background:#f1f1f1}.cash-report-foot{margin-top:24px;font-size:12px;color:#555}.cash-report-actions{margin-top:18px;display:flex;gap:8px}@media(max-width:650px){.cash-report-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.cash-report-head{display:block}.cash-report-date{text-align:left;margin-top:10px}}@media print{body{background:#fff!important}header,nav,footer,main>h2,.cash-report-actions,.no-print{display:none!important}main{max-width:none!important;margin:0!important;padding:0!important}.cash-report{max-width:none!important;padding:0!important}.cash-report-grid>div{break-inside:avoid}.cash-report-table{font-size:11px}.cash-report h3{break-after:avoid}.cash-report-head h2{font-size:22px}}
body.kitchen-mode{background:#f1edf4}body.kitchen-mode main{max-width:none;margin:0;padding:12px}body.kitchen-mode footer{display:none}.kitchen-actions{display:flex;align-items:center;gap:9px;flex-wrap:wrap;margin:14px 0}.kitchen-send-form{margin:0}.kitchen-toggle{min-width:175px;font-size:14px}.kitchen-green{background:#27834b}.kitchen-actions small{display:block;flex-basis:100%;color:#766b7d;font-size:12px}.kitchen-screen{max-width:none;margin:0;padding:12px}.kitchen-screen-head{display:flex;align-items:center;justify-content:space-between;background:#51256f;color:#fff;border-radius:14px;padding:18px 24px;margin-bottom:18px}.kitchen-screen-head h1{margin:0;font-size:30px}.kitchen-screen-head p{margin:4px 0 0;letter-spacing:3px}.kitchen-live{font-weight:700;font-size:13px}.kitchen-live i{display:inline-block;width:10px;height:10px;border-radius:50%;background:#6ee29a;margin-right:8px}.kitchen-orders{display:grid;grid-template-columns:repeat(auto-fit,minmax(330px,1fr));gap:16px}.kitchen-order-card{background:#fff;border:3px solid #6c3a8e;border-radius:14px;padding:16px;box-shadow:0 4px 14px #0001}.kitchen-order-card>header{display:flex;justify-content:space-between;align-items:center;background:#6c3a8e;border-radius:8px;padding:12px;color:white;margin:-2px -2px 12px}.kitchen-order-card>header b{font-size:20px}.kitchen-order-card>header span{font-size:13px}.kitchen-screen-item{padding:12px 2px;border-bottom:2px dashed #d8c9df}.kitchen-screen-item-head{display:flex;justify-content:space-between;gap:12px;font-size:23px}.kitchen-screen-item-head strong{white-space:nowrap}.kitchen-screen-details{font-size:19px;font-weight:700;line-height:1.45;margin-top:8px}.kitchen-screen-item ul{font-size:17px;font-weight:700;margin:8px 0;padding-left:22px}.kitchen-empty{background:#fff;border:2px dashed #bda8cb;border-radius:14px;padding:60px 20px;text-align:center;font-size:26px;color:#7c6a87;grid-column:1/-1}@media(min-width:1500px){.kitchen-orders{grid-template-columns:repeat(3,minmax(330px,1fr))}}
</style></head><body class="<?= $page==='painel_cozinha'?'kitchen-mode':'' ?>">
<?php if($page!=='painel_cozinha'):?><header><div class="brand"><img class="brand-logo" src="assets/logo.webp" alt="Garden Açaí"><div class="brand-title"><h1>Garden Açaí</h1><small>SABOR QUE FAZ BEM</small></div></div><div class="status"><i class="<?= $open?'on':'off' ?>"></i><?= $open?'Caixa aberto':'Caixa fechado' ?></div></header>
<nav><?=nav('inicio','Início',$page)?><?=nav('vendas','Vendas',$page)?><?=nav('caixa','Caixa',$page)?><?=nav('produtos','Produtos',$page)?><?=nav('cardapio','Cardápio',$page)?><?=nav('historico','Histórico',$page)?><?=nav('relatorios','Relatórios',$page)?><?=nav('backup','Backup',$page)?></nav><?php endif;?>
<main><?php if($msg):?><div class="flash"><?=h($msg)?></div><?php endif;?>
<?php if($page==='painel_cozinha'):?>
<div class="kitchen-screen"><div class="kitchen-screen-head"><div><h1>GARDEN AÇAÍ</h1><p>PAINEL DA COZINHA</p></div><div class="kitchen-live"><i></i> ATUALIZAÇÃO AUTOMÁTICA</div></div><div id="kitchen-orders" class="kitchen-orders"><div class="kitchen-empty">Aguardando comandas...</div></div></div>
<script>
async function refreshKitchen(){try{const r=await fetch('?p=painel_cozinha&feed=1',{cache:'no-store'});const data=await r.json();const root=document.getElementById('kitchen-orders');if(!data.orders.length){root.innerHTML='<div class="kitchen-empty">Nenhuma comanda em preparo</div>';return;}root.innerHTML=data.orders.map(order=>{const items=order.items.map((item,i)=>`<article class="kitchen-screen-item"><div class="kitchen-screen-item-head"><b>${i+1}. ${escapeKitchen(item.name)}</b><strong>${Number(item.qty)||1}x</strong></div>${item.details?`<div class="kitchen-screen-details">${escapeKitchen(item.details).replace(/; /g,'<br>')}</div>`:''}${item.addons&&item.addons.length?`<ul>${item.addons.map(a=>`<li>${escapeKitchen(a[0])} — ${Number(a[1])} porção(ões)</li>`).join('')}</ul>`:''}</article>`).join('');return `<section class="kitchen-order-card"><header><b>COMANDA #${order.id}</b><span>${escapeKitchen(order.created_at)}</span></header>${order.observations?`<div class="kitchen-screen-details"><b>OBSERVAÇÕES:</b> ${escapeKitchen(order.observations)}</div>`:''}${items}</section>`}).join('');}catch(e){document.getElementById('kitchen-orders').innerHTML='<div class="kitchen-empty">Conexão com o caixa interrompida. Tentando novamente...</div>';}}
function escapeKitchen(v){return String(v??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));}
refreshKitchen();setInterval(refreshKitchen,2000);
</script>
<?php elseif($page==='inicio'):?>
<h2>Visão geral</h2><div class="cards">
<div class="card"><span>Caixa</span><b><?= $open?'Aberto':'Fechado' ?></b><small><?= $open?'Desde '.h($open['opened_at']):'Abra o caixa para começar' ?></small></div>
<div class="card"><span>Vendas de hoje</span><b><?=money($pdo->query("SELECT COALESCE(SUM(total),0) FROM sales WHERE status='completed' AND date(created_at)=date('now','localtime')")->fetchColumn())?></b><small>Faturamento líquido</small></div>
<div class="card"><span>Vendas realizadas</span><b><?=$pdo->query("SELECT COUNT(*) FROM sales WHERE status='completed'")->fetchColumn()?></b><small>Desde o início</small></div></div>
<div class="panel"><h3>Começar</h3><p>Abra o caixa antes de registrar vendas. Os dados ficam salvos neste computador.</p><a class="btn" href="?p=caixa">Ir para o caixa</a> <a class="btn secondary" href="?p=vendas">Ir para vendas</a></div>
<?php elseif($page==='caixa'):?>
<h2>Controle de caixa</h2>
<?php if(!$open):?><div class="panel narrow"><h3>Abertura de caixa</h3><form method="post"><input type="hidden" name="action" value="open_cash"><label>Saldo inicial em dinheiro (R$)<input name="opening_cash" type="number" min="0" step=".01" value="0" required></label><button>Abrir caixa</button></form></div>
<?php else:
$st=$pdo->prepare("SELECT COALESCE(SUM(p.amount),0) FROM payments p JOIN sales s ON s.id=p.sale_id WHERE s.session_id=? AND s.status='completed' AND p.method='Dinheiro'");$st->execute([$open['id']]);$cashSales=(float)$st->fetchColumn();
$paymentTotals=[];foreach(['Dinheiro','PIX','Débito','Crédito'] as $method){$q=$pdo->prepare("SELECT COALESCE(SUM(p.amount),0) FROM payments p JOIN sales s ON s.id=p.sale_id WHERE s.session_id=? AND s.status='completed' AND p.method=?");$q->execute([$open['id'],$method]);$paymentTotals[$method]=(float)$q->fetchColumn();}$paymentTotals['Cartão']=$paymentTotals['Débito']+$paymentTotals['Crédito'];
$dailyTotal=(float)$pdo->query("SELECT COALESCE(SUM(total),0) FROM sales WHERE status='completed' AND date(created_at)=date('now','localtime')")->fetchColumn();
$dailySales=(int)$pdo->query("SELECT COUNT(*) FROM sales WHERE status='completed' AND date(created_at)=date('now','localtime')")->fetchColumn();
$st=$pdo->prepare("SELECT COALESCE(SUM(CASE WHEN type='suprimento' THEN amount ELSE -amount END),0) FROM cash_movements WHERE session_id=?");$st->execute([$open['id']]);$mov=(float)$st->fetchColumn();$expected=(float)$open['opening_cash']+$cashSales+$mov;
?>
<div class="cards"><div class="card"><span>Vendas do dia</span><b><?=number_format($dailySales,0,',','.')?></b></div><div class="card"><span>Total do dia</span><b><?=money($dailyTotal)?></b></div><div class="card"><span>Saldo inicial</span><b><?=money($open['opening_cash'])?></b></div><div class="card"><span>Vendas em dinheiro</span><b><?=money($paymentTotals['Dinheiro'])?></b></div><div class="card"><span>Vendas no PIX</span><b><?=money($paymentTotals['PIX'])?></b></div><div class="card"><span>Vendas no cartão</span><b><?=money($paymentTotals['Cartão'])?></b></div><div class="card"><span>Dinheiro esperado</span><b><?=money($expected)?></b></div></div>
<div class="grid2"><section class="panel"><h3>Entrada / saída de dinheiro</h3><form method="post"><input type="hidden" name="action" value="cash_move"><label>Tipo<select name="type"><option value="entrada">Entrada de dinheiro</option><option value="saida">Saída de dinheiro</option></select></label><label>Valor (R$)<input class="cash-movement-money" name="amount" type="text" inputmode="decimal" placeholder="0,00" autocomplete="off" required></label><button>Registrar entrada/saída</button></form></section>
<section class="panel"><h3>Fechamento</h3><form method="post" onsubmit="return confirm('Confirma o fechamento do caixa?')"><input type="hidden" name="action" value="close_cash"><label>Dinheiro contado (R$)<input class="cash-movement-money" name="closing_cash" type="text" inputmode="decimal" placeholder="0,00" autocomplete="off" required></label><p class="muted">Esperado: <b><?=money($expected)?></b>. A diferença será calculada automaticamente e um backup será criado.</p><button class="danger">Fechar caixa</button></form><a class="btn secondary" style="margin-top:10px" href="?p=relatorio_caixa&session_id=<?=$open['id']?>">Ver / imprimir relatório do caixa</a></section></div>
<?php endif;?>
<?php elseif($page==='vendas'):?>
<h2>Nova venda</h2><?php if(!$open):?><div class="notice">O caixa está fechado. <a href="?p=caixa">Abra o caixa</a> para vender.</div><?php else:?>
<div class="pos-layout"><div class="pos-left"><section class="panel pos-stage pos-stage-one"><div class="stage-heading"><span class="stage-number">1</span><div><h3>Escolha a categoria e o produto</h3><p>Primeiro selecione uma categoria e depois clique no produto desejado.</p></div></div>
<div class="pos-categories"><?php foreach($pdo->query("SELECT * FROM categories WHERE name IN ('AÇAÍ','BEBIDAS','BUFFET','CREPES','PICOLÉS','SORVETES') ORDER BY CASE name WHEN 'AÇAÍ' THEN 1 WHEN 'BEBIDAS' THEN 2 WHEN 'BUFFET' THEN 3 WHEN 'CREPES' THEN 4 WHEN 'PICOLÉS' THEN 5 ELSE 6 END") as $cat):?><a class="<?=((int)($_GET['cat']??0)===(int)$cat['id']?'selected':'')?>" href="?p=vendas&cat=<?=$cat['id']?>"><?=h($cat['name'])?></a><?php endforeach;?></div>
<?php $catId=(int)($_GET['cat']??0);$acaiCatId=(int)$pdo->query("SELECT id FROM categories WHERE name='AÇAÍ'")->fetchColumn();$crepeCatId=(int)$pdo->query("SELECT id FROM categories WHERE name='CREPES'")->fetchColumn();$selectedId=(int)($_GET['select']??0);
if($catId){$ps=$pdo->prepare('SELECT * FROM products WHERE active=1 AND category_id=? ORDER BY name');$ps->execute([$catId]);}else{$ps=$pdo->query("SELECT * FROM products WHERE active=1 AND category_id IN (SELECT id FROM categories WHERE name IN ('AÇAÍ','BEBIDAS','BUFFET','CREPES','PICOLÉS','SORVETES')) ORDER BY name");}
$selectedProduct=null;if($selectedId){$st=$pdo->prepare('SELECT p.*,c.name AS category_name FROM products p JOIN categories c ON c.id=p.category_id WHERE p.id=? AND p.active=1');$st->execute([$selectedId]);$selectedProduct=$st->fetch(PDO::FETCH_ASSOC);if($selectedProduct && !in_array($selectedProduct['category_name'],['AÇAÍ','CREPES','BUFFET'],true) && strtoupper($selectedProduct['name'])!=='EXPLOSÃO GARDEN' && stripos($selectedProduct['name'],'MILK SHAKE')===false)$selectedProduct=null;}
?>
<div class="pos-products"><?php foreach($ps as $prod):$buffetCatId=(int)$pdo->query("SELECT id FROM categories WHERE name='BUFFET'")->fetchColumn();$isAcai=(int)$prod['category_id']===$acaiCatId;$isCrepe=(int)$prod['category_id']===$crepeCatId;$isBuffet=(int)$prod['category_id']===$buffetCatId;$isExplosao=strtoupper($prod['name'])==='EXPLOSÃO GARDEN';$isMilkShake=stripos($prod['name'],'MILK SHAKE')!==false;if($isAcai||$isCrepe||$isBuffet||$isExplosao||$isMilkShake):?><a class="pos-product product-choice <?=($selectedId===(int)$prod['id']?'chosen':'')?>" href="?p=vendas&cat=<?=$catId?:$prod['category_id']?>&select=<?=$prod['id']?>"><span><b><?=h($prod['name'])?></b><strong><?=money($prod['price'])?></strong></span></a><?php else:?><form method="post" class="pos-product"><input type="hidden" name="action" value="add_cart_product"><input type="hidden" name="product_id" value="<?=$prod['id']?>"><input type="hidden" name="qty" value="1"><button type="submit"><b><?=h($prod['name'])?></b><strong><?=money($prod['price'])?></strong></button></form><?php endif;endforeach;?></div>
</section>
<?php if($selectedProduct && strtoupper($selectedProduct['name'])==='EXPLOSÃO GARDEN'):?>
<section class="panel configurator pos-stage pos-stage-two"><div class="stage-heading"><span class="stage-number">2</span><div><h3>Monte seu Explosão Garden</h3><p>Salada de fruta com até 2 acompanhamentos gratuitos.</p></div></div><p class="selected-product-name"><?=h($selectedProduct['name'])?> — <?=money($selectedProduct['price'])?></p>
<form method="post"><input type="hidden" name="action" value="add_cart_explosao"><input type="hidden" name="product_id" value="<?=$selectedProduct['id']?>"><label>Quantidade<input type="number" name="qty" min="1" value="1"></label><h4>Até 2 opções gratuitas (pode repetir)</h4><div class="addon-grid"><?php $explosaoFree=$pdo->query("SELECT * FROM addons WHERE active=1 AND group_name='Gratuitos Explosão' ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);foreach($explosaoFree as $ad):?><label class="addon-option"><span><?=h($ad['name'])?></span><div class="qty-stepper" data-kind="free" data-free-limit="2"><button type="button" class="qty-minus" aria-label="Diminuir">−</button><strong class="qty-value">0</strong><input type="hidden" min="0" max="2" value="0" name="free[<?=$ad['id']?>]"><button type="button" class="qty-plus" aria-label="Aumentar">+</button></div></label><?php endforeach;?></div><button type="submit">Adicionar à venda</button></form></section>
<?php elseif($selectedProduct && $selectedProduct['category_name']==='AÇAÍ' && in_array(strtoupper($selectedProduct['name']),['BARCA P','BARCA G'],true)):$barcaLarge=strtoupper($selectedProduct['name'])==='BARCA G';$barcaFreeLimit=$barcaLarge?3:2;$barcaPaidLimit=$barcaLarge?5:3;?>
<section class="panel configurator pos-stage pos-stage-two"><div class="stage-heading"><span class="stage-number">2</span><div><h3>Monte sua <?=h(strtolower($selectedProduct['name']))?></h3></div></div><p class="selected-product-name"><?=h($selectedProduct['name'])?> — <?=money($selectedProduct['price'])?></p>
<form method="post"><input type="hidden" name="action" value="add_cart_barca"><input type="hidden" name="product_id" value="<?=$selectedProduct['id']?>">
<label>Quantidade<input type="number" name="qty" min="1" value="1"></label>
<h4>Até <?=$barcaFreeLimit?> acompanhamentos gratuitos</h4><div class="addon-grid"><?php $free=$pdo->query("SELECT * FROM addons WHERE active=1 AND group_name='Gratuitos' ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);foreach($free as $ad):?><label class="addon-option"><span><?=h($ad['name'])?></span><div class="qty-stepper" data-kind="free"><button type="button" class="qty-minus" aria-label="Diminuir">−</button><strong class="qty-value">0</strong><input type="hidden" min="0" max="<?=$barcaFreeLimit?>" value="0" name="free[<?=$ad['id']?>]"><button type="button" class="qty-plus" aria-label="Aumentar">+</button></div></label><?php endforeach;?></div>
<h4>Acompanhamentos adicionais — até <?=$barcaPaidLimit?></h4><?php $groups=$pdo->query("SELECT DISTINCT group_name FROM addons WHERE active=1 AND group_name NOT IN ('Gratuitos','Gratuitos Taça') ORDER BY group_name")->fetchAll(PDO::FETCH_COLUMN);foreach($groups as $g):?><details><summary><?=h($g)?></summary><div class="addon-grid"><?php $st=$pdo->prepare('SELECT * FROM addons WHERE active=1 AND group_name=? ORDER BY name');$st->execute([$g]);foreach($st as $ad):?><label class="addon-option"><span><?=h($ad['name'])?></span><small><?=money($ad['price'])?></small><div class="qty-stepper" data-kind="paid" data-limit="<?=$barcaPaidLimit?>"><button type="button" class="qty-minus" aria-label="Diminuir">−</button><strong class="qty-value">0</strong><input type="hidden" min="0" max="<?=$barcaPaidLimit?>" value="0" name="paid[<?=$ad['id']?>]"><button type="button" class="qty-plus" aria-label="Aumentar">+</button></div></label><?php endforeach;?></div></details><?php endforeach;?><button>Adicionar barca à venda</button></form></section>
<?php elseif($selectedProduct && $selectedProduct['category_name']==='AÇAÍ'):?>
<section class="panel configurator pos-stage pos-stage-two"><div class="stage-heading"><span class="stage-number">2</span><div><h3>Monte seu açaí</h3><p>Personalize o produto selecionado antes de adicionar à venda.</p></div></div><p class="selected-product-name"><?=h($selectedProduct['name'])?> — <?=money($selectedProduct['price'])?></p>
<form method="post"><input type="hidden" name="action" value="add_cart_acai">
<?php $defaultSize='440';$isTaca=(bool)preg_match('/ta[cç]a/iu',(string)$selectedProduct['name']);if($isTaca)$defaultSize='350t';elseif(stripos($selectedProduct['name'],'250')!==false)$defaultSize='250';elseif(stripos($selectedProduct['name'],'330')!==false)$defaultSize='330';elseif(stripos($selectedProduct['name'],'440')!==false)$defaultSize='440';elseif(stripos($selectedProduct['name'],'550')!==false)$defaultSize='550';elseif(stripos($selectedProduct['name'],'700')!==false)$defaultSize='700';?>
<input type="hidden" name="size" value="<?=h($defaultSize)?>">
<label>Base<select name="base"><option>Açaí tradicional</option><option>Açaí + cupuaçu</option><option>Açaí + grego</option><option>Só cupuaçu</option><option>Só grego</option></select></label>
<label>Quantidade<input type="number" name="acai_qty" min="1" value="1"></label>
<?php $initialFreeLimit=$defaultSize==='350t'?3:match($defaultSize){'250','330'=>2,'440','550'=>3,'700'=>4,default=>2};?><h4 id="free-limit-label">Até <?=$initialFreeLimit?> opções gratuitas (pode repetir)</h4><div class="addon-grid"><?php $freeQuery=$defaultSize==='350t'?"SELECT * FROM addons WHERE active=1 AND group_name IN ('Gratuitos','Gratuitos Taça') ORDER BY name":"SELECT * FROM addons WHERE active=1 AND group_name='Gratuitos' ORDER BY name";$free=$pdo->query($freeQuery)->fetchAll(PDO::FETCH_ASSOC);foreach($free as $ad):?><label class="addon-option"><span><?=h($ad['name'])?></span><div class="qty-stepper" data-kind="free"><button type="button" class="qty-minus" aria-label="Diminuir">−</button><strong class="qty-value">0</strong><input type="hidden" min="0" max="<?=$initialFreeLimit?>" value="0" name="free[<?=$ad['id']?>]"><button type="button" class="qty-plus" aria-label="Aumentar">+</button></div></label><?php endforeach;?></div>
<?php if($defaultSize!=='350t'):?><h4>Adicionais pagos — máximo 2 tipos diferentes</h4><?php $groups=$pdo->query("SELECT DISTINCT group_name FROM addons WHERE active=1 AND group_name NOT IN ('Gratuitos','Gratuitos Taça') ORDER BY group_name")->fetchAll(PDO::FETCH_COLUMN);foreach($groups as $g):?><details><summary><?=h($g)?></summary><div class="addon-grid"><?php $st=$pdo->prepare('SELECT * FROM addons WHERE active=1 AND group_name=? ORDER BY name');$st->execute([$g]);foreach($st as $ad):?><label class="addon-option"><span><?=h($ad['name'])?></span><small><?=money($ad['price'])?></small><div class="qty-stepper" data-kind="paid"><button type="button" class="qty-minus" aria-label="Diminuir">−</button><strong class="qty-value">0</strong><input type="hidden" min="0" max="20" value="0" name="paid[<?=$ad['id']?>]"><button type="button" class="qty-plus" aria-label="Aumentar">+</button></div></label><?php endforeach;?></div></details><?php endforeach;?><?php endif;?><button>Adicionar açaí à venda</button></form></section>
<?php elseif($selectedProduct && stripos($selectedProduct['name'],'MILK SHAKE')!==false):?>
<section class="panel configurator pos-stage pos-stage-two"><div class="stage-heading"><span class="stage-number">2</span><div><h3>Escolha o sabor do milk shake</h3><p>Selecione uma opção antes de adicionar à venda.</p></div></div><p class="selected-product-name"><?=h($selectedProduct['name'])?> — <?=money($selectedProduct['price'])?></p><form method="post"><input type="hidden" name="action" value="add_cart_milkshake"><input type="hidden" name="product_id" value="<?=$selectedProduct['id']?>"><input type="hidden" name="qty" value="1"><label>Sabor<select name="flavor" required><option value="">Selecione um sabor</option><?php foreach(['Morango','Chocolate especial','Ninho com morango','Ovomaltine'] as $opt):?><option value="<?=h($opt)?>"><?=h($opt)?></option><?php endforeach;?></select></label><button type="submit">Adicionar milk shake à venda</button></form></section>
<?php elseif($selectedProduct && $selectedProduct['category_name']==='CREPES'):?>
<?php $crepeUpper=strtoupper($selectedProduct['name']);$isFrench=strpos($crepeUpper,'FRANC')!==false;$flavorLimit=$isFrench?1:((strpos($crepeUpper,'TRIPLO')!==false)?3:((strpos($crepeUpper,'DUPLO')!==false)?2:1));$frenchSweet=['Banana e leite condensado','Banana e doce de leite','Morango e creme de avelã','Romeu e Julieta','Morango e chocolate'];$frenchSalty=['Frango e queijo','Frango com catupiry','Queijo','Queijo com catupiry','Calabresa e queijo','Calabresa e catupiry','Presunto e queijo','Presunto'];$swissSalty=['Frango','Frango com requeijão','Calabresa e queijo','Presunto e queijo','Queijo','4 queijos','Milho e queijo'];$swissSweet=['Charge','Prestígio','Choquito','Leite em pó','Chocolate branco','Chocolate ao leite','Creme de avelã','Creme de ninho','Confete','Amendoim','Paçoca','Morango','Banana'];?>
<section class="panel configurator pos-stage pos-stage-two"><div class="stage-heading"><span class="stage-number">2</span><div><h3><?=$isFrench?'Escolha o sabor do crepe francês':'Escolha os sabores do crepe suíço'?></h3><p><?=$isFrench?'O crepe francês leva uma opção, doce ou salgada.':'O simples leva 1 sabor, o duplo 2 e o triplo 3. Pode misturar doces e salgados.'?></p></div></div><p class="selected-product-name"><?=h($selectedProduct['name'])?> — <?=money($selectedProduct['price'])?></p><form method="post"><input type="hidden" name="action" value="add_cart_crepe"><input type="hidden" name="product_id" value="<?=$selectedProduct['id']?>"><input type="hidden" name="qty" value="1"><?php if($isFrench):$frenchOptions=strpos($crepeUpper,'DOCE')!==false?$frenchSweet:$frenchSalty;?><label>Sabor<select name="flavor" required><option value="">Selecione uma opção</option><?php foreach($frenchOptions as $opt):?><option value="<?=h($opt)?>"><?=h($opt)?></option><?php endforeach;?></select></label><?php else:for($fi=0;$fi<$flavorLimit;$fi++):?><label>Sabor <?=$flavorLimit>1?($fi+1):''?><select <?=$flavorLimit===1?'name="flavor"':'name="flavors[]"'?> required><option value="">Selecione um sabor</option><optgroup label="Salgados"><?php foreach($swissSalty as $opt):?><option value="<?=h($opt)?>"><?=h($opt)?></option><?php endforeach;?></optgroup><optgroup label="Doces"><?php foreach($swissSweet as $opt):?><option value="<?=h($opt)?>"><?=h($opt)?></option><?php endforeach;?></optgroup></select></label><?php endfor;endif;?><button type="submit">Adicionar crepe à venda</button></form></section>
<?php elseif($selectedProduct && $selectedProduct['category_name']==='BUFFET'):?>
<section class="panel configurator pos-stage pos-stage-two"><div class="stage-heading"><span class="stage-number">2</span><div><h3>Informe o peso do buffet</h3><p>Digite o peso indicado na balança. O valor será calculado pelo preço por quilo.</p></div></div>
<p class="selected-product-name"><?=h($selectedProduct['name'])?> — <?=money($selectedProduct['price'])?> / kg</p>
<form method="post"><input type="hidden" name="action" value="add_cart_buffet"><input type="hidden" name="product_id" value="<?=$selectedProduct['id']?>">
<label>Peso da balança (kg)<input class="weight-kg-input" type="text" name="weight_kg" inputmode="decimal" placeholder="Ex.: 0,350" autocomplete="off" required autofocus></label>
<button type="submit">Calcular e adicionar à venda</button></form></section>
<?php else:?>
<div class="selection-hint">Selecione um produto nos quadrados acima. A montagem aparecerá aqui quando você escolher um açaí ou crepe.</div>
<?php endif;?>
</div><div class="pos-right">
<?php $staleOrders=$pdo->query("SELECT id,created_at FROM kitchen_orders WHERE status='active' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);if($staleOrders):?><section class="panel" style="margin-bottom:12px"><h4>Comandas ativas no painel</h4><?php foreach($staleOrders as $so):?><div class="inlineform"><span>Comanda #<?=$so['id']?> · <?=h($so['created_at'])?></span><form method="post" onsubmit="return confirm('Remover somente a comanda #<?=$so['id']?> do painel da cozinha?')"><input type="hidden" name="action" value="clear_kitchen_order"><input type="hidden" name="order_id" value="<?=$so['id']?>"><button class="mini danger">Remover do painel</button></form></div><?php endforeach;?></section><?php endif;?><div class="cart-stage"><div class="stage-heading"><span class="stage-number">3</span><div><h3>Itens da venda</h3><p>Confira os produtos adicionados e finalize o pagamento.</p></div></div><?php if(!$cart):?><p class="muted">Nenhum item adicionado.</p><?php else:?><div class="tablewrap"><table><tr><th>Item</th><th>Qtd.</th><th>Total</th><th></th></tr><?php foreach($cart as $i=>$it):?><tr><td><?=h($it['name'])?><small class="block"><?=h($it['details'])?></small></td><td><?=$it['qty']?></td><td><?=money($it['total'])?></td><td><form method="post"><input type="hidden" name="action" value="remove_cart"><input type="hidden" name="i" value="<?=$i?>"><button class="mini danger">X</button></form></td></tr><?php endforeach;?></table></div><h3>Subtotal: <?=money($cartTotal)?></h3>
<div class="kitchen-actions"><form method="post" class="kitchen-send-form"><input type="hidden" name="observations" class="kitchen-observations"><input type="hidden" name="action" value="<?=$kitchenActive?'close_kitchen':'send_kitchen'?>"><button type="submit" class="kitchen-toggle <?=$kitchenActive?'danger':'kitchen-green'?>"><?=$kitchenActive?'Encerrar comanda':'Enviar comanda'?></button></form><a class="btn secondary" href="?p=comanda">Imprimir comanda</a><small><?=$kitchenActive?'Comanda exibida na tela da cozinha.':'Envie o pedido para aparecer na tela da cozinha.'?> A impressão continua disponível como alternativa.</small></div><form method="post" id="payform"><input type="hidden" name="action" value="finish_sale"><h4>Observações do pedido</h4><label>Observações<textarea name="observations" rows="2" placeholder="Ex.: sem granola, entregar na mesa..."></textarea></label><label>Desconto (R$)<input class="money-input" id="sale-discount" type="text" inputmode="decimal" name="discount" value="0,00"></label><h4>Receber pagamento</h4><label>Dinheiro recebido (R$)<input class="pay money-input" id="cash_received" type="text" inputmode="decimal" name="cash_received" value="0,00" placeholder="Ex.: 50,00"></label>
<?php foreach(['PIX','Débito','Crédito'] as $m):?><label><?=h($m)?><input class="pay other-pay money-input" type="text" inputmode="decimal" name="pay[<?=h($m)?>]" value="0,00"></label><?php endforeach;?>
<div class="payment-summary"><div>Total da venda: <b id="sale-total" data-total="<?=number_format($cartTotal,2,'.','')?>"><?=money($cartTotal)?></b></div><div>Falta pagar: <b id="remaining-due"><?=money($cartTotal)?></b></div><div class="change-highlight">Troco: <b id="change-due"><?=money(0)?></b></div><small id="payment-status" class="payment-status">Informe os valores recebidos.</small></div><button class="success finish-button" id="finish-button" onclick="return confirm('Confirmar pagamento e finalizar venda?')">Confirmar pagamento e finalizar venda</button></form><?php endif;?></div></div></div><?php endif;?>
<?php elseif($page==='produtos'):?>
<h2>Produtos e adicionais</h2><div class="grid2"><section class="panel"><h3>Cadastrar / editar produto</h3><?php $edit=null;if(isset($_GET['edit'])){$st=$pdo->prepare('SELECT * FROM products WHERE id=?');$st->execute([(int)$_GET['edit']]);$edit=$st->fetch(PDO::FETCH_ASSOC);} ?><form method="post"><input type="hidden" name="action" value="save_product"><input type="hidden" name="id" value="<?=$edit['id']??0?>"><label>Nome<input name="name" required value="<?=h($edit['name']??'')?>"></label><label>Preço<input type="number" name="price" step=".01" min="0" required value="<?=h($edit['price']??'')?>"></label><label>Categoria<select name="category_id"><option value="">Sem categoria</option><?php foreach($pdo->query('SELECT * FROM categories ORDER BY name') as $c):?><option value="<?=$c['id']?>" <?=isset($edit['category_id'])&&$edit['category_id']==$c['id']?'selected':''?>><?=h($c['name'])?></option><?php endforeach;?></select></label><label>Código de barras<input name="barcode" value="<?=h($edit['barcode']??'')?>"></label><button>Salvar produto</button></form>
<h3>Produtos cadastrados</h3><div class="tablewrap"><table><tr><th>Produto</th><th>Preço</th><th>Status</th><th>Ações</th></tr><?php foreach($pdo->query('SELECT p.*,c.name cat FROM products p LEFT JOIN categories c ON c.id=p.category_id ORDER BY p.name') as $p):?><tr><td><?=h($p['name'])?><small class="block"><?=h($p['cat']??'')?></small></td><td><?=money($p['price'])?></td><td><?=$p['active']?'Ativo':'Inativo'?></td><td><a href="?p=produtos&edit=<?=$p['id']?>">Editar</a><form class="inline" method="post"><input type="hidden" name="action" value="toggle_product"><input type="hidden" name="id" value="<?=$p['id']?>"><button class="mini secondary">Ativar/desativar</button></form></td></tr><?php endforeach;?></table></div>
<h3>Nova categoria</h3><form method="post" class="inlineform"><input type="hidden" name="action" value="save_category"><input name="name" placeholder="Nome da categoria" required><button>Adicionar</button></form></section>
<section class="panel"><h3>Cadastrar / editar adicional</h3><?php $ae=null;if(isset($_GET['edit_addon'])){$st=$pdo->prepare('SELECT * FROM addons WHERE id=?');$st->execute([(int)$_GET['edit_addon']]);$ae=$st->fetch(PDO::FETCH_ASSOC);} ?><form method="post"><input type="hidden" name="action" value="save_addon"><input type="hidden" name="id" value="<?=$ae['id']??0?>"><label>Nome<input name="name" required value="<?=h($ae['name']??'')?>"></label><label>Grupo<select name="group_name"><?php foreach(['Gratuitos','Gratuitos Taça','Cremes','Frutas','Fitness','Toppings'] as $g):?><option <?=($ae['group_name']??'')===$g?'selected':''?>><?=$g?></option><?php endforeach;?></select></label><label>Preço por porção<input type="number" name="price" min="0" step=".01" value="<?=h($ae['price']??'0')?>"></label><button>Salvar adicional</button></form>
<h3>Adicionais cadastrados</h3><div class="tablewrap"><table><tr><th>Adicional</th><th>Grupo</th><th>Preço</th><th>Ações</th></tr><?php foreach($pdo->query('SELECT * FROM addons ORDER BY group_name,name') as $ad):?><tr><td><?=h($ad['name'])?></td><td><?=h($ad['group_name'])?></td><td><?=money($ad['price'])?></td><td><a href="?p=produtos&edit_addon=<?=$ad['id']?>">Editar</a><form class="inline" method="post"><input type="hidden" name="action" value="toggle_addon"><input type="hidden" name="id" value="<?=$ad['id']?>"><button class="mini secondary"><?= $ad['active']?'Desativar':'Ativar' ?></button></form></td></tr><?php endforeach;?></table></div></section></div>
<?php elseif($page==='cardapio'):?>
<h2>Cardápio</h2>
<div class="menu-section">
<div class="menu-heading"><div><span class="eyebrow">GARDEN AÇAÍ</span><h3>Açaí</h3></div><span class="menu-tag">SABOR QUE FAZ BEM</span></div>
<h4>Tamanhos e preços</h4><div class="menu-prices">
<div><b>250 ml</b><strong>R$ 15,00</strong></div><div><b>330 ml</b><strong>R$ 18,00</strong></div><div><b>440 ml</b><strong>R$ 22,00</strong></div><div><b>550 ml</b><strong>R$ 25,00</strong></div><div><b>700 ml</b><strong>R$ 32,00</strong></div></div>
<h4>Bases</h4><p>Açaí tradicional · Açaí + cupuaçu · Açaí + grego · Só cupuaçu · Só grego</p>
<h4>Complementos gratuitos</h4><p>Copos: Banana, Mamão, Manga, Aveia, Granulado, Leite em pó, Chocolate preto, Chocolate branco, Calda de chocolate, Calda de morango e Leite condensado. Taça: opções gratuitas próprias, incluindo Nutella, Morango, Bis, Creme de Ninho, Oreo, Creme Raffaello, Coco ralado, Granola, Mel, Pasta de amendoim e Paçoca, além de Banana, Granulado e Leite condensado.</p>
<h4>Adicionais pagos</h4>
<?php $menuGroups=$pdo->query("SELECT DISTINCT group_name FROM addons WHERE active=1 AND group_name NOT IN ('Gratuitos','Gratuitos Taça') ORDER BY group_name")->fetchAll(PDO::FETCH_COLUMN); foreach($menuGroups as $mg):?>
<h5><?=h($mg)?></h5><div class="menu-list"><?php $mst=$pdo->prepare("SELECT name,price FROM addons WHERE active=1 AND group_name=? ORDER BY name");$mst->execute([$mg]);foreach($mst as $ma):?><div><span><?=h($ma['name'])?></span><b><?=money($ma['price'])?></b></div><?php endforeach;?></div><?php endforeach;?>
<p class="menu-rule">No máximo 2 tipos diferentes de adicionais pagos por açaí. As porções podem ser repetidas.</p></div>
<div class="menu-section crepe-placeholder"><div class="menu-heading"><div><span class="eyebrow">GARDEN AÇAÍ</span><h3>Crepes</h3></div><span class="menu-tag">EM BREVE</span></div><p>O cardápio de crepes será incluído aqui assim que você enviar os sabores, opções e preços.</p></div>
<?php elseif($page==='historico'):?>
<h2>Histórico de vendas</h2><form class="filter" method="get"><input type="hidden" name="p" value="historico"><label>De<input type="date" name="from" value="<?=h($_GET['from']??date('Y-m-01'))?>"></label><label>Até<input type="date" name="to" value="<?=h($_GET['to']??date('Y-m-d'))?>"></label><button>Filtrar</button></form>
<?php $from=$_GET['from']??date('Y-m-01');$to=$_GET['to']??date('Y-m-d');$st=$pdo->prepare('SELECT * FROM sales WHERE date(created_at) BETWEEN ? AND ? ORDER BY id DESC');$st->execute([$from,$to]);?><div class="panel tablewrap"><table><tr><th>Venda</th><th>Data</th><th>Total</th><th>Pagamento</th><th>Status</th><th>Detalhes</th></tr><?php $lastDay='';foreach($st as $v):$day=substr($v['created_at'],0,10);if($day!==$lastDay):$lastDay=$day;?><tr class="history-day"><td colspan="6"><?=h(date('d/m/Y',strtotime($day)))?> — Vendas deste dia</td></tr><?php endif;?><tr><td>#<?=$v['id']?></td><td><?=h($v['created_at'])?></td><td><?=money($v['total'])?></td><td><?php $ps=$pdo->prepare('SELECT method,amount FROM payments WHERE sale_id=?');$ps->execute([$v['id']]);$pay=[];foreach($ps as $pp)$pay[]=$pp['method'].' '.money($pp['amount']);echo h(implode(' / ',$pay));?></td><td><?=$v['status']==='completed'?'Concluída':'Cancelada'?></td><td><a href="?p=comprovante&id=<?=$v['id']?>">Ver comprovante</a><?php if($v['status']==='completed'):?><form method="post" class="inline" onsubmit="return confirm('Cancelar esta venda?')"><input type="hidden" name="action" value="cancel_sale"><input type="hidden" name="sale_id" value="<?=$v['id']?>"><input name="reason" placeholder="Motivo obrigatório" required><button class="mini danger">Cancelar</button></form><?php else:?><small class="block">Motivo: <?=h($v['cancel_reason'])?></small><form method="post" class="inline" onsubmit="return confirm('Excluir permanentemente este pedido cancelado? Esta ação não pode ser desfeita.')"><input type="hidden" name="action" value="delete_cancelled_sale"><input type="hidden" name="sale_id" value="<?=$v['id']?>"><button class="mini danger">Excluir cancelado</button></form><?php endif;?></td></tr><?php endforeach;?></table></div>
<?php elseif($page==='comanda'):
$cart=$_SESSION['cart']??[]; if(!$cart):?><div class="notice">Não há itens no pedido para imprimir.</div><?php else: $cartTotal=array_sum(array_column($cart,'total'));?>
<div class="receipt kitchen-receipt"><div class="kitchen-title">GARDEN AÇAÍ</div><div class="kitchen-subtitle">COMANDA DA COZINHA</div><div class="kitchen-meta">Pedido em <?=h(date('d/m/Y H:i'))?></div><?php $kObs=trim((string)($_POST['observations']??''));if($kObs!==''):?><div class="kitchen-details"><b>OBSERVAÇÕES:</b> <?=nl2br(h($kObs))?></div><?php endif;?><hr><?php foreach($cart as $ix=>$item):?><section class="kitchen-item"><div class="kitchen-item-head"><strong><?=($ix+1)?>. <?=h($item['name'])?></strong><strong><?=((int)$item['qty'])?>x</strong></div><?php if(!empty($item['details'])):?><div class="kitchen-details"><?=nl2br(h(str_replace('; ',"\n",$item['details'])))?></div><?php endif;?><?php if(!empty($item['addons'])):?><ul class="kitchen-addons"><?php $grouped=[];foreach($item['addons'] as $ad){$key=$ad[0];$grouped[$key]=($grouped[$key]??0)+(int)$ad[1];}ksort($grouped,SORT_NATURAL|SORT_FLAG_CASE);foreach($grouped as $addonName=>$addonQty):?><li><?=h($addonName)?> — <?=$addonQty?> porção(ões)</li><?php endforeach;?></ul><?php endif;?></section><?php endforeach;?><hr><div class="kitchen-total">ITENS: <?=count($cart)?> · TOTAL: <?=money($cartTotal)?></div><p class="kitchen-footer">Conferir todos os itens antes de preparar.</p><div class="no-print kitchen-buttons"><button onclick="window.gardenDesktop ? window.gardenDesktop.print() : window.print()">Imprimir comanda</button> <a class="btn secondary" href="?p=vendas">Voltar à venda</a></div></div>
<?php endif;?>
<?php elseif($page==='comprovante'): $id=(int)($_GET['id']??0);$st=$pdo->prepare('SELECT * FROM sales WHERE id=?');$st->execute([$id]);$sale=$st->fetch(PDO::FETCH_ASSOC);if(!$sale):?><div class="notice">Venda não encontrada.</div><?php else:?>
<div class="receipt sale-receipt"><h2>Garden Açaí</h2><p>SABOR QUE FAZ BEM</p><hr><b>Comprovante não fiscal · Venda #<?=$sale['id']?></b><p><?=h($sale['created_at'])?></p><div class="receipt-section-title">PEDIDO</div><?php $it=$pdo->prepare('SELECT * FROM sale_items WHERE sale_id=?');$it->execute([$id]);foreach($it as $item):?><div class="receipt-product"><div class="receiptline"><b><?=h($item['qty'].'x '.$item['name'])?></b><b><?=money($item['total'])?></b></div><?php if($item['details']):?><div class="receipt-details"><?=nl2br(h(str_replace('; ',"\n",$item['details'])))?></div><?php endif;?><?php $ads=$pdo->prepare('SELECT name,qty,unit_price FROM sale_item_addons WHERE sale_item_id=?');$ads->execute([$item['id']]);foreach($ads as $ad):?><div class="receipt-addon">• <?=h($ad['name'])?> (<?=((int)$ad['qty'])?>x)</div><?php endforeach;?></div><?php endforeach;?><?php if((float)($sale['discount']??0)>0):?><div class="receiptline"><span>Desconto</span><span>- <?=money($sale['discount'])?></span></div><?php endif;?><?php if(trim((string)($sale['observations']??''))!==''):?><div class="receipt-section-title">OBSERVAÇÕES</div><div class="receipt-details"><?=nl2br(h($sale['observations']))?></div><?php endif;?><hr><div class="receiptline"><b>TOTAL</b><b><?=money($sale['total'])?></b></div><?php $ps=$pdo->prepare('SELECT * FROM payments WHERE sale_id=?');$ps->execute([$id]);foreach($ps as $p):?><div class="receiptline"><span><?=h($p['method'])?></span><span><?=money($p['amount'])?></span></div><?php endforeach;?><?php if((float)($sale['cash_received']??0)>0):?><div class="receiptline"><span>Dinheiro recebido</span><span><?=money($sale['cash_received'])?></span></div><?php if((float)($sale['change_due']??0)>0):?><div class="receiptline"><b>Troco</b><b><?=money($sale['change_due'])?></b></div><?php endif;?><?php endif;?><p class="muted">Este documento não é fiscal.</p><button class="no-print" onclick="window.gardenDesktop ? window.gardenDesktop.print() : window.print()">Imprimir comprovante</button> <a class="btn secondary no-print" href="?p=historico">Voltar</a></div><?php endif;?><?php elseif($page==='relatorios'):?>
<h2>Relatórios</h2>
<?php
$daily=$pdo->query("SELECT COUNT(*),COALESCE(SUM(total),0) FROM sales WHERE status='completed' AND date(created_at)=date('now','localtime')")->fetch(PDO::FETCH_NUM);
$monthly=$pdo->query("SELECT COUNT(*),COALESCE(SUM(total),0) FROM sales WHERE status='completed' AND strftime('%Y-%m',created_at)=strftime('%Y-%m','now','localtime')")->fetch(PDO::FETCH_NUM);
$paymentReport=['Dinheiro'=>0.0,'PIX'=>0.0,'Débito'=>0.0,'Crédito'=>0.0];
$paymentRows=$pdo->query("SELECT p.method,SUM(p.amount) total FROM payments p JOIN sales s ON s.id=p.sale_id WHERE s.status='completed' AND date(s.created_at)=date('now','localtime') GROUP BY p.method");
foreach($paymentRows as $pr){if(array_key_exists($pr['method'],$paymentReport))$paymentReport[$pr['method']]=(float)$pr['total'];}
$topToday=$pdo->query("SELECT i.name,SUM(i.qty) qty,SUM(i.total) total FROM sale_items i JOIN sales s ON s.id=i.sale_id WHERE s.status='completed' AND date(s.created_at)=date('now','localtime') GROUP BY i.name ORDER BY qty DESC LIMIT 10");
$recentSales=$pdo->query("SELECT id,created_at,total FROM sales WHERE status='completed' AND date(created_at)=date('now','localtime') ORDER BY created_at DESC,id DESC LIMIT 30");
?>
<div class="cards">
<div class="card"><span>Vendas de hoje</span><b><?=number_format((int)$daily[0],0,',','.')?></b></div>
<div class="card"><span>Total vendido hoje</span><b><?=money($daily[1])?></b></div>
<div class="card"><span>Vendas do mês</span><b><?=number_format((int)$monthly[0],0,',','.')?></b></div>
<div class="card"><span>Total vendido no mês</span><b><?=money($monthly[1])?></b></div>
</div>
<div class="cards">
<div class="card"><span>Dinheiro hoje</span><b><?=money($paymentReport['Dinheiro'])?></b></div>
<div class="card"><span>PIX hoje</span><b><?=money($paymentReport['PIX'])?></b></div>
<div class="card"><span>Débito hoje</span><b><?=money($paymentReport['Débito'])?></b></div>
<div class="card"><span>Crédito hoje</span><b><?=money($paymentReport['Crédito'])?></b></div>
</div>
<div class="grid2">
<section class="panel"><h3>Produtos mais vendidos hoje</h3><table><tr><th>Produto</th><th>Qtd.</th><th>Total</th></tr><?php $hasTop=false;foreach($topToday as $r):$hasTop=true;?><tr><td><?=h($r['name'])?></td><td><?=$r['qty']?> un.</td><td><?=money($r['total'])?></td></tr><?php endforeach;?><?php if(!$hasTop):?><tr><td colspan="3">Nenhuma venda hoje.</td></tr><?php endif;?></table></section>
<section class="panel"><h3>Vendas de hoje</h3><table><tr><th>Venda</th><th>Horário</th><th>Total</th></tr><?php $hasSales=false;foreach($recentSales as $r):$hasSales=true;?><tr><td>#<?=$r['id']?></td><td><?=h(date('H:i',strtotime($r['created_at'])))?></td><td><?=money($r['total'])?></td></tr><?php endforeach;?><?php if(!$hasSales):?><tr><td colspan="3">Nenhuma venda hoje.</td></tr><?php endif;?></table></section>
</div>
<?php elseif($page==='relatorio_caixa'):
$sessionId=(int)($_GET['session_id']??($open['id']??0));
$st=$pdo->prepare('SELECT * FROM cash_sessions WHERE id=?');$st->execute([$sessionId]);$reportSession=$st->fetch(PDO::FETCH_ASSOC);
if(!$reportSession):?><div class="notice">Sessão de caixa não encontrada.</div><?php else:
$reportDate=substr($reportSession['opened_at'],0,10);
$st=$pdo->prepare("SELECT COUNT(*),COALESCE(SUM(total),0) FROM sales WHERE session_id=? AND status='completed' AND date(created_at)=?");$st->execute([$sessionId,$reportDate]);[$reportCount,$reportTotal]=$st->fetch(PDO::FETCH_NUM);
$reportPayments=['Dinheiro'=>0.0,'PIX'=>0.0,'Débito'=>0.0,'Crédito'=>0.0];
$st=$pdo->prepare("SELECT p.method,COALESCE(SUM(p.amount),0) total FROM payments p JOIN sales s ON s.id=p.sale_id WHERE s.session_id=? AND s.status='completed' AND date(s.created_at)=? GROUP BY p.method");$st->execute([$sessionId,$reportDate]);foreach($st as $pr){if(isset($reportPayments[$pr['method']]))$reportPayments[$pr['method']]=(float)$pr['total'];}
$st=$pdo->prepare("SELECT COALESCE(SUM(CASE WHEN type='suprimento' THEN amount ELSE 0 END),0),COALESCE(SUM(CASE WHEN type='sangria' THEN amount ELSE 0 END),0) FROM cash_movements WHERE session_id=? AND date(created_at)=?");$st->execute([$sessionId,$reportDate]);[$reportEntries,$reportExits]=$st->fetch(PDO::FETCH_NUM);
$reportExpected=(float)$reportSession['opening_cash']+$reportPayments['Dinheiro']+(float)$reportEntries-(float)$reportExits;
?>
<div class="receipt sale-receipt cash-report">
<div class="cash-report-head"><div><h2>GARDEN AÇAÍ</h2><p>RELATÓRIO DE CONTROLE DE CAIXA</p></div><div class="cash-report-date"><b>Data:</b> <?=h(date('d/m/Y',strtotime($reportDate)))?><br><b>Emitido:</b> <?=h(date('d/m/Y H:i'))?></div></div>
<div class="cash-report-meta"><span><b>Abertura:</b> <?=h($reportSession['opened_at'])?></span><span><b>Fechamento:</b> <?=h($reportSession['closed_at']?:'Caixa ainda aberto')?></span><span><b>Sessão:</b> #<?=$reportSession['id']?></span></div>
<h3>Resumo do dia</h3><div class="cash-report-grid">
<div><small>Vendas concluídas</small><b><?=number_format((int)$reportCount,0,',','.')?></b></div><div><small>Total vendido</small><b><?=money($reportTotal)?></b></div><div><small>Dinheiro</small><b><?=money($reportPayments['Dinheiro'])?></b></div><div><small>PIX</small><b><?=money($reportPayments['PIX'])?></b></div><div><small>Cartão (débito + crédito)</small><b><?=money($reportPayments['Débito']+$reportPayments['Crédito'])?></b></div><div><small>Dinheiro esperado</small><b><?=money($reportExpected)?></b></div>
</div>
<h3>Detalhamento dos pagamentos</h3><table class="cash-report-table"><tr><th>Forma</th><th>Valor</th></tr><tr><td>Dinheiro</td><td><?=money($reportPayments['Dinheiro'])?></td></tr><tr><td>PIX</td><td><?=money($reportPayments['PIX'])?></td></tr><tr><td>Débito</td><td><?=money($reportPayments['Débito'])?></td></tr><tr><td>Crédito</td><td><?=money($reportPayments['Crédito'])?></td></tr><tr class="cash-report-total"><td>Total</td><td><?=money(array_sum($reportPayments))?></td></tr></table>
<h3>Movimentações em dinheiro</h3><table class="cash-report-table"><tr><th>Descrição</th><th>Valor</th></tr><tr><td>Saldo inicial</td><td><?=money($reportSession['opening_cash'])?></td></tr><tr><td>Entradas</td><td><?=money($reportEntries)?></td></tr><tr><td>Saídas</td><td><?=money($reportExits)?></td></tr><tr><td>Vendas em dinheiro</td><td><?=money($reportPayments['Dinheiro'])?></td></tr><tr class="cash-report-total"><td>Dinheiro esperado</td><td><?=money($reportExpected)?></td></tr><?php if($reportSession['closing_cash']!==null):?><tr><td>Dinheiro contado</td><td><?=money($reportSession['closing_cash'])?></td></tr><tr><td>Diferença</td><td><?=money($reportSession['difference'])?></td></tr><?php endif;?></table>
<h3>Vendas do dia</h3><table class="cash-report-table"><tr><th>Venda</th><th>Horário</th><th>Pagamento</th><th>Total</th></tr><?php $st=$pdo->prepare("SELECT * FROM sales WHERE session_id=? AND status='completed' AND date(created_at)=? ORDER BY created_at,id");$st->execute([$sessionId,$reportDate]);foreach($st as $sale):?><tr><td>#<?=$sale['id']?></td><td><?=h(date('H:i',strtotime($sale['created_at'])))?></td><td><?php $paySt=$pdo->prepare('SELECT method,amount FROM payments WHERE sale_id=?');$paySt->execute([$sale['id']]);$payLabels=[];foreach($paySt as $payRow)$payLabels[]=$payRow['method'].' '.money($payRow['amount']);echo h(implode(' / ',$payLabels));?></td><td><?=money($sale['total'])?></td></tr><?php endforeach;?></table>
<p class="cash-report-foot">Relatório interno de conferência. Não possui valor fiscal.</p>
<div class="no-print cash-report-actions"><button onclick="window.gardenDesktop ? window.gardenDesktop.print() : window.print()">Imprimir relatório</button> <a class="btn secondary" href="?p=caixa">Voltar ao caixa</a></div>
</div>
<?php endif;?>
<?php elseif($page==='backup'):?>
<h2>Backup e restauração</h2><div class="panel narrow"><p>Faça uma cópia dos dados antes de alterações importantes. Ao fechar o caixa, o sistema cria um backup automaticamente.</p><form method="post"><input type="hidden" name="action" value="backup"><button>Criar backup agora</button></form><h3>Backups disponíveis</h3><?php $backups=glob(BACKUP_DIR.'/garden-*.sqlite')?:[];rsort($backups);if(!$backups):?><p class="muted">Nenhum backup encontrado.</p><?php else:foreach($backups as $b):?><div class="backup-row"><span><?=h(basename($b))?></span><form method="post" onsubmit="return confirm('Restaurar este backup? Os dados atuais serão substituídos.')"><input type="hidden" name="action" value="restore"><input type="hidden" name="file" value="<?=h(basename($b))?>"><button class="mini danger">Restaurar</button></form></div><?php endforeach;endif;?></div>
<?php else:?><div class="notice">Página não encontrada.</div><?php endif;?>
</main><footer>Garden Açaí · Sistema local · Comprovante não fiscal</footer>
<script>

 const payForm=document.getElementById('payform');
 if(payForm){
   const cash=document.getElementById('cash_received');
   const subtotal=Number(document.getElementById('sale-total').dataset.total||0);
   const discountInput=document.getElementById('sale-discount');
   const currentTotal=()=>Math.max(0,subtotal-parseMoney(discountInput?.value||0));
   const fields=[...payForm.querySelectorAll('.other-pay')];
   const parseMoney=value=>{
     const raw=String(value??'').trim();
     if(!raw) return 0;
     let normalized=raw.replace(/[^0-9,.-]/g,'');
     if(normalized.includes(',')) normalized=normalized.replace(/\./g,'').replace(',','.');
     const amount=Number(normalized);
     return Number.isFinite(amount) ? Math.max(0,amount) : 0;
   };
   const moneyFmt=n=>'R$ '+Math.max(0,Number.isFinite(n)?n:0).toLocaleString('pt-BR',{minimumFractionDigits:2,maximumFractionDigits:2});
   const formatInput=input=>{
     if(!String(input.value??'').trim()) return;
     input.value=parseMoney(input.value).toLocaleString('pt-BR',{minimumFractionDigits:2,maximumFractionDigits:2});
   };
   function updatePayment(){
     const total=currentTotal();document.getElementById('sale-total').textContent=moneyFmt(total);
     const nonCash=fields.reduce((sum,input)=>sum+parseMoney(input.value),0);
     const cashReceived=parseMoney(cash.value);
     const cashNeeded=Math.max(0,total-nonCash), remaining=Math.max(0,total-nonCash-cashReceived), change=Math.max(0,cashReceived-cashNeeded);
     document.getElementById('remaining-due').textContent=moneyFmt(remaining);
     document.getElementById('change-due').textContent=moneyFmt(change);
     const status=document.getElementById('payment-status');
     if(nonCash>total+0.009){status.textContent='PIX/cartões ultrapassam o total da venda.';status.className='payment-status invalid';}
     else if(remaining>0.009){status.textContent='Ainda falta receber '+moneyFmt(remaining)+'.';status.className='payment-status invalid';}
     else {status.textContent=change>0?'Pagamento completo. Devolver '+moneyFmt(change)+' de troco.':'Pagamento completo. Sem troco.';status.className='payment-status valid';}
   }
   // Máscara monetária em tempo real: os dígitos entram como centavos.
   const maskMoney=input=>{
     const digits=String(input.value??'').replace(/\D/g,'').slice(0,12);
     if(!digits){input.value='0,00';return;}
     const cents=Number(digits);
     input.value=(cents/100).toLocaleString('pt-BR',{minimumFractionDigits:2,maximumFractionDigits:2});
   };
   payForm.querySelectorAll('.money-input').forEach(input=>{
     input.addEventListener('focus',()=>{if(!String(input.value??'').trim())input.value='0,00';});
     input.addEventListener('input',()=>{maskMoney(input);updatePayment();});
     input.addEventListener('paste',()=>setTimeout(()=>{maskMoney(input);updatePayment();},0));
     input.addEventListener('blur',()=>{maskMoney(input);updatePayment();});
   });
   payForm.addEventListener('submit',()=>{
     payForm.querySelectorAll('.money-input').forEach(input=>{input.value=parseMoney(input.value).toFixed(2);});
   });
   updatePayment();
 }

document.querySelectorAll('.cash-movement-money').forEach(input=>{
  const mask=()=>{const digits=String(input.value||'').replace(/\D/g,'').slice(0,12);input.value=digits?(Number(digits)/100).toLocaleString('pt-BR',{minimumFractionDigits:2,maximumFractionDigits:2}):'0,00';};
  input.addEventListener('focus',()=>{if(!input.value.trim())input.value='0,00';});
  input.addEventListener('input',mask);
  input.addEventListener('paste',()=>setTimeout(mask,0));
  input.addEventListener('blur',mask);
  input.closest('form')?.addEventListener('submit',()=>{const raw=input.value;const normalized=raw.replace(/\./g,'').replace(',','.');const amount=Number(normalized.replace(/[^0-9.-]/g,''));input.value=(Number.isFinite(amount)?amount:0).toFixed(2);});
});

document.querySelectorAll('.weight-kg-input').forEach(input=>{
  // Mantém o valor digitado intacto enquanto o usuário está editando.
  input.addEventListener('input',()=>{});
  input.addEventListener('blur',()=>{
    const raw=String(input.value||'').trim();
    if(!raw)return;
    const normalized=raw.includes(',')?raw.replace(/\./g,'').replace(',','.'):raw;
    const amount=Number(normalized.replace(/[^0-9.-]/g,''));
    if(Number.isFinite(amount)&&amount>0){
      input.value=amount.toLocaleString('pt-BR',{minimumFractionDigits:3,maximumFractionDigits:3});
    }
  });
});

document.querySelectorAll('.kitchen-send-form').forEach(form=>{
  form.addEventListener('submit',()=>{
    const source=document.querySelector('#payform textarea[name=observations]');const target=form.querySelector('.kitchen-observations');if(target&&source)target.value=source.value;
    if(form.querySelector('input[name=action]')?.value!=='send_kitchen')return;
    try{const C=window.AudioContext||window.webkitAudioContext;if(!C)return;const c=new C();if(c.state==='suspended')c.resume();[0,0.75,1.5].forEach((delay)=>[880,1320].forEach((f,i)=>{const o=c.createOscillator(),g=c.createGain(),t=c.currentTime+delay+i*.09;o.type='sine';o.frequency.value=f;g.gain.setValueAtTime(.0001,t);g.gain.exponentialRampToValueAtTime(.42,t+.025);g.gain.exponentialRampToValueAtTime(.0001,t+.62);o.connect(g);g.connect(c.destination);o.start(t);o.stop(t+.68);}));setTimeout(()=>c.close(),2600);}catch(e){}
  });
});
if(new URLSearchParams(window.location.search).get('p')==='comanda') window.addEventListener('load',()=>window.gardenDesktop ? window.gardenDesktop.print() : window.print());
document.addEventListener('click', function(e) {
  const btn=e.target.closest('.qty-plus,.qty-minus');
  if(!btn) return;
  const step=btn.closest('.qty-stepper');
  const input=step && step.querySelector('input[type="hidden"]');
  if(!input) return;
  const form=step.closest('form');
  const kind=step.dataset.kind;
  let value=Number(input.value||0);
  if(btn.classList.contains('qty-minus')) value=Math.max(0,value-1);
  else {
    if(kind==='free') {
      const total=[...form.querySelectorAll('.qty-stepper[data-kind="free"] input')].reduce((n,x)=>n+Number(x.value||0),0);
      const sizeInput=form.querySelector('input[name="size"]');
      const size=sizeInput ? sizeInput.value : '440';
      const customLimit=step.dataset.freeLimit;
      const limit=customLimit ? Number(customLimit) : (({'250':2,'330':2,'440':3,'550':3,'700':4,'350t':3})[size] || 2);
      if(total>=limit) { alert('Este tamanho permite até '+limit+' opções gratuitas.'); return; }
      value++;
    } else {
      const limit=Number(step.dataset.limit||0);
      if(limit>0) {
        const paid=[...form.querySelectorAll('.qty-stepper[data-kind="paid"] input')];
        const total=paid.reduce((n,x)=>n+Number(x.value||0),0);
        if(total>=limit) { alert('Limite de '+limit+' acompanhamentos adicionais.'); return; }
        value++;
      } else {
        const paid=[...form.querySelectorAll('.qty-stepper[data-kind="paid"] input')];
        const selected=paid.filter(x=>Number(x.value||0)>0);
        if(Number(input.value||0)===0 && selected.length>=2) { alert('Você pode escolher no máximo 2 tipos diferentes de adicionais pagos.'); return; }
        value=Math.min(20,value+1);
      }
    }
  }
  input.value=value;
  step.querySelector('.qty-value').textContent=String(value);
});
</script>

</body></html>