<?php
// --- ПАРАМЕТРИ ПІДКЛЮЧЕНЬ ---
// окремо оголошуємо «main» для запису і «replica» для читання
$main  = ['host' => 'mysql-main',  'user' => 'app', 'pass' => 'app_pass', 'db' => 'demo', 'port' => 3306];
$read  = ['host' => 'mysql-replica','user' => 'app', 'pass' => 'app_pass', 'db' => 'demo', 'port' => 3306];

function db($cfg) {
  // створюємо підключення mysqli; якщо не вийшло — вмираємо з повідомленням
  $mysqli = new mysqli($cfg['host'], $cfg['user'], $cfg['pass'], $cfg['db'], $cfg['port']);
  if ($mysqli->connect_errno) {
    die("Connect failed ({$cfg['host']}): " . $mysqli->connect_error);
  }
  $mysqli->set_charset("utf8mb4");        // нормальна кодування
  return $mysqli;
}

// --- ЗАПИС НА MAIN (тільки при POST) ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $w = db($main);                            // підключення до main
  $content = 'Hello from PHP @ ' . date('H:i:s');    // тестовий текст
  $w->query("INSERT INTO messages(content) VALUES ('".$w->real_escape_string($content)."')");  // INSERT -> main
  header("Location: " . $_SERVER['PHP_SELF']);
  exit;
}

// --- ЧИТАННЯ З REPLICA ---
$r = db($read);                            // підключення до replica
$res = $r->query("SELECT id, content, created_at FROM messages ORDER BY id DESC LIMIT 10");  // SELECT -> replica
$rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];

?>
<!doctype html>
<html lang="uk">
<head><meta charset="utf-8"><title>R/W Split Demo</title></head>
<body>
<h1>PHP + MySQL: записи -> main, читання -> replica</h1>
<p>Натисни кнопку, щоб додати запис. INSERT іде на <b>mysql-main</b>, SELECT — на <b>mysql-replica</b>.</p>

<form method="POST">
  <button type="submit">➕ Додати запис</button>
</form>

<h2>Останні 10 записів</h2>
<pre><?php foreach ($rows as $r) { echo "{$r['id']} | {$r['content']} | {$r['created_at']}\n"; } ?></pre>
</body>
</html>