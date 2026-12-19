<?php
declare(strict_types=1);

date_default_timezone_set('America/Bogota');
header('Content-Type: text/html; charset=UTF-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; style-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");

session_name('reservalab');
session_start([
    'use_strict_mode' => 1,
    'use_only_cookies' => 1,
    'cookie_httponly' => true,
    'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'cookie_samesite' => 'Lax',
]);
$_SESSION['csrf'] ??= bin2hex(random_bytes(32));

function esc(string|int $value): string {
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function field(string $key): string {
    return is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
}
function finish(string $message, string $type = 'ok', string $location = '/'): never {
    $_SESSION['flash'] = ['text' => $message, 'type' => $type];
    header('Location: ' . $location, true, 303);
    exit;
}
function db(): PDO {
    $dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data';
    if (!is_dir($dir) && !mkdir($dir, 0700) && !is_dir($dir)) {
        throw new RuntimeException('No se pudo crear el directorio de datos.');
    }
    $pdo = new PDO('sqlite:' . $dir . DIRECTORY_SEPARATOR . 'reservalab.sqlite');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON; PRAGMA busy_timeout = 3000;');
    if (!$pdo->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='reservations'")->fetchColumn()) {
        $pdo->beginTransaction();
        $pdo->exec(<<<'SQL'
CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY, name TEXT NOT NULL, email TEXT NOT NULL UNIQUE, password_hash TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS equipment (
    id INTEGER PRIMARY KEY, name TEXT NOT NULL, category TEXT NOT NULL, description TEXT NOT NULL
);
CREATE TABLE IF NOT EXISTS reservations (
    id INTEGER PRIMARY KEY, user_id INTEGER NOT NULL REFERENCES users(id),
    equipment_id INTEGER NOT NULL REFERENCES equipment(id),
    day TEXT NOT NULL, slot TEXT NOT NULL, UNIQUE (equipment_id, day, slot)
);
CREATE INDEX IF NOT EXISTS reservations_by_user ON reservations (user_id, day, slot);
INSERT OR IGNORE INTO equipment VALUES
    (1, 'Portátil Lab 01', 'Cómputo', 'Estación portátil para programación, talleres y presentaciones.'),
    (2, 'Kit Arduino Uno', 'Electrónica', 'Placa, protoboard y componentes básicos para prototipos.'),
    (3, 'Proyector Sala A', 'Audiovisual', 'Equipo para exposiciones y demostraciones de clase.');
SQL);
        $pdo->commit();
    }
    return $pdo;
}

$today = new DateTimeImmutable('today');
$lastDay = $today->modify('+30 days')->format('Y-m-d');
$slots = ['08:00', '10:00', '14:00', '16:00'];
$slotLabels = ['08:00' => '08:00 a 09:00', '10:00' => '10:00 a 11:00', '14:00' => '14:00 a 15:00', '16:00' => '16:00 a 17:00'];
$user = $_SESSION['user'] ?? null;
$equipment = $reservations = [];
try {
    $pdo = db();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = field('action');
        if (!hash_equals($_SESSION['csrf'], field('csrf'))) {
            finish('Esta página se venció. Vuelve a intentarlo.', 'error');
        }
        if ($action === 'register' && !$user) {
            $name = trim(field('name'));
            $email = strtolower(trim(field('email')));
            $password = field('password');
            if ($name === '' || strlen($name) > 100 || strlen($email) > 254 ||
                !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 10 ||
                strlen($password) > 72 || str_contains($password, "\0")) {
                finish('Revisa tus datos. La contraseña debe tener entre 10 y 72 bytes.', 'error', '/?vista=registro');
            }
            $stmt = $pdo->prepare('INSERT OR IGNORE INTO users (name, email, password_hash) VALUES (?, ?, ?)');
            $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
            if ($stmt->rowCount() !== 1) {
                finish('Ese correo ya está registrado. Puedes iniciar sesión.', 'error', '/?vista=registro');
            }
            finish('Cuenta creada. Ya puedes iniciar sesión.', 'ok');
        }
        if ($action === 'login' && !$user) {
            $email = strtolower(trim(field('email')));
            $password = field('password');
            $stmt = $pdo->prepare('SELECT id, name, password_hash FROM users WHERE email = ?');
            $stmt->execute([$email]);
            $account = $stmt->fetch();
            if (!$account || strlen($password) > 72 || str_contains($password, "\0") ||
                !password_verify($password, $account['password_hash'])) {
                finish('Correo o contraseña incorrectos.', 'error');
            }
            session_regenerate_id(true);
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            $_SESSION['user'] = ['id' => (int) $account['id'], 'name' => $account['name']];
            finish('Sesión iniciada.');
        }
        if ($action === 'logout' && $user) {
            $_SESSION = [];
            session_regenerate_id(true);
            finish('Sesión cerrada.');
        }
        if ($action === 'book' && $user) {
            $equipmentId = filter_var(field('equipment_id'), FILTER_VALIDATE_INT);
            $day = field('day');
            $slot = field('slot');
            $date = DateTimeImmutable::createFromFormat('!Y-m-d', $day);
            if (!$equipmentId || !$date || $date->format('Y-m-d') !== $day ||
                $day > $lastDay || !in_array($slot, $slots, true) ||
                "$day $slot" <= date('Y-m-d H:i')) {
                finish('Elige una fecha y una hora futuras dentro de los próximos 30 días.', 'error');
            }
            $stmt = $pdo->prepare(
                'INSERT OR IGNORE INTO reservations (user_id, equipment_id, day, slot)
                 SELECT ?, id, ?, ? FROM equipment WHERE id = ?'
            );
            $stmt->execute([$user['id'], $day, $slot, $equipmentId]);
            if ($stmt->rowCount() !== 1) {
                finish('El equipo no existe o ya está reservado en ese turno. Prueba otro.', 'error');
            }
            finish('Reserva confirmada. La encuentras en Mis reservas.');
        }
        finish('La acción no está disponible para esta sesión.', 'error');
    }
    if ($user) {
        $equipment = $pdo->query('SELECT id, name, category, description FROM equipment ORDER BY id')->fetchAll();
        $stmt = $pdo->prepare(
            'SELECT e.name, r.day, r.slot FROM reservations r
             JOIN equipment e ON e.id = r.equipment_id WHERE r.user_id = ? ORDER BY r.day, r.slot, r.id'
        );
        $stmt->execute([$user['id']]);
        $reservations = $stmt->fetchAll();
    }
} catch (PDOException | RuntimeException $e) {
    error_log('ReservaLab: ' . $e->getMessage());
    http_response_code(503);
    echo '<!doctype html><html lang="es"><meta charset="utf-8"><title>ReservaLab</title><p>No se pudo acceder a los datos. Comprueba que PDO SQLite esté habilitado y que se pueda escribir en la carpeta data. Vuelve a intentarlo.</p></html>';
    exit;
}

$register = !$user && ($_GET['vista'] ?? '') === 'registro';
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);
$token = esc($_SESSION['csrf']);
?>
<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>ReservaLab · Equipos de laboratorio</title>
<link rel="stylesheet" href="/style.css">
</head>
<body>
<header class="top">
  <div class="wrap top-inner">
    <a class="brand" href="/"><span class="mark" aria-hidden="true">RL</span> ReservaLab</a>
    <?php if ($user): ?>
      <form method="post" action="/">
        <input type="hidden" name="csrf" value="<?= $token ?>">
        <button class="secondary" type="submit" name="action" value="logout">Cerrar sesión</button>
      </form>
    <?php else: ?>
      <span class="demo">Prototipo académico</span>
    <?php endif; ?>
  </div>
</header>
<main class="wrap">
<?php if ($flash): ?>
  <p class="notice <?= esc($flash['type']) ?>" role="status"><?= esc($flash['text']) ?></p>
<?php endif; ?>
<?php if (!$user): ?>
  <div class="intro">
    <section class="hero">
      <p class="kicker">Laboratorio · Reservas</p>
      <h1>El equipo que necesitas, a tiempo.</h1>
      <p>Reserva equipos de laboratorio para tus prácticas y consulta tus turnos en un solo lugar.</p>
    </section>
    <section class="card auth">
      <h2><?= $register ? 'Crear cuenta' : 'Iniciar sesión' ?></h2>
      <form method="post" action="/">
        <input type="hidden" name="csrf" value="<?= $token ?>">
        <?php if ($register): ?>
          <label>Nombre de prueba<input name="name" maxlength="100" required autocomplete="name"></label>
        <?php endif; ?>
        <label>Correo de prueba<input name="email" type="email" maxlength="254" required autocomplete="username"></label>
        <label>Contraseña<input name="password" type="password" <?= $register ? 'minlength="10"' : '' ?> maxlength="72" required autocomplete="<?= $register ? 'new-password' : 'current-password' ?>"></label>
        <button type="submit" name="action" value="<?= $register ? 'register' : 'login' ?>"><?= $register ? 'Registrarme' : 'Entrar' ?></button>
      </form>
      <p class="subtle"><?= $register ? '¿Ya tienes cuenta? <a href="/">Inicia sesión</a>' : '¿Primera vez? <a href="/?vista=registro">Crea una cuenta</a>' ?></p>
    </section>
  </div>
<?php else: ?>
  <section class="hero compact">
    <p class="kicker">Panel de aprendiz</p>
    <h1>Hola, <?= esc($user['name']) ?>.</h1>
    <p>Elige un equipo, una fecha y un turno de una hora.</p>
  </section>
  <h2>Equipos del laboratorio</h2>
  <div class="equipment">
    <?php foreach ($equipment as $item): ?>
      <article class="card">
        <p class="tag"><?= esc($item['category']) ?></p>
        <h3><?= esc($item['name']) ?></h3>
        <p class="subtle"><?= esc($item['description']) ?></p>
        <form method="post" action="/">
          <input type="hidden" name="csrf" value="<?= $token ?>">
          <input type="hidden" name="equipment_id" value="<?= esc($item['id']) ?>">
          <label>Fecha<input name="day" type="date" min="<?= esc($today->format('Y-m-d')) ?>" max="<?= esc($lastDay) ?>" required></label>
          <label>Turno<select name="slot" required>
            <?php foreach ($slots as $slot): ?>
              <option value="<?= esc($slot) ?>"><?= esc($slotLabels[$slot]) ?></option>
            <?php endforeach; ?>
          </select></label>
          <button type="submit" name="action" value="book">Reservar</button>
        </form>
      </article>
    <?php endforeach; ?>
  </div>
  <section class="card history">
    <h2>Mis reservas</h2>
    <?php if (!$reservations): ?>
      <p class="subtle">Todavía no tienes reservas.</p>
    <?php else: ?>
      <table><thead><tr><th scope="col">Equipo</th><th scope="col">Fecha</th><th scope="col">Turno</th></tr></thead>
      <tbody><?php foreach ($reservations as $row): ?>
        <tr><td><?= esc($row['name']) ?></td><td><?= esc($row['day']) ?></td><td><?= esc($slotLabels[$row['slot']] ?? $row['slot']) ?></td></tr>
      <?php endforeach; ?></tbody></table>
    <?php endif; ?>
  </section>
<?php endif; ?>
</main>
<footer class="wrap">Demostración con equipos ficticios. No uses datos institucionales ni contraseñas reales.</footer>
</body>
</html>
