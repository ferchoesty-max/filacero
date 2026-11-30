<?php
declare(strict_types=1);

function find_operador_por_usuario(string $usuario): ?array
{
    $stmt = db()->prepare('SELECT * FROM operadores WHERE usuario = :usuario');
    $stmt->execute([':usuario' => $usuario]);
    return $stmt->fetch() ?: null;
}

function find_operador(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM operadores WHERE id = :id');
    $stmt->execute([':id' => $id]);
    return $stmt->fetch() ?: null;
}

function create_operador(string $nombre, string $usuario, string $password, string $rol, int $ventanilla): int
{
    if (!in_array($rol, ['operador', 'admin'], true)) {
        throw new InvalidArgumentException('Rol inválido.');
    }
    $stmt = db()->prepare('INSERT INTO operadores(nombre, usuario, password_hash, rol, ventanilla, created_at)
                           VALUES(:nombre, :usuario, :hash, :rol, :ventanilla, :created_at)');
    $stmt->execute([
        ':nombre' => $nombre,
        ':usuario' => $usuario,
        ':hash' => password_hash($password, PASSWORD_DEFAULT),
        ':rol' => $rol,
        ':ventanilla' => $ventanilla,
        ':created_at' => now(),
    ]);
    return (int) db()->lastInsertId();
}

function verificar_credenciales(string $usuario, string $password): ?array
{
    $operador = find_operador_por_usuario($usuario);
    if ($operador === null || (int) $operador['activo'] !== 1) {
        return null;
    }
    return password_verify($password, (string) $operador['password_hash']) ? $operador : null;
}

const LOGIN_INTENTOS_MAXIMOS = 5;
const LOGIN_SEGUNDOS_BLOQUEO = 60;

function segundos_bloqueo_restantes(): int
{
    $hasta = (int) ($_SESSION['bloqueado_hasta'] ?? 0);
    return max(0, $hasta - time());
}

function login_bloqueado(): bool
{
    return segundos_bloqueo_restantes() > 0;
}

function registrar_intento_fallido(): void
{
    $intentos = (int) ($_SESSION['intentos_login'] ?? 0) + 1;
    if ($intentos >= LOGIN_INTENTOS_MAXIMOS) {
        $_SESSION['bloqueado_hasta'] = time() + LOGIN_SEGUNDOS_BLOQUEO;
        $intentos = 0;
    }
    $_SESSION['intentos_login'] = $intentos;
}

function limpiar_intentos_login(): void
{
    unset($_SESSION['intentos_login'], $_SESSION['bloqueado_hasta']);
}

function iniciar_sesion(array $operador): void
{
    session_regenerate_id(true);
    limpiar_intentos_login();
    $_SESSION['operador'] = [
        'id' => (int) $operador['id'],
        'nombre' => (string) $operador['nombre'],
        'usuario' => (string) $operador['usuario'],
        'rol' => (string) $operador['rol'],
        'ventanilla' => (int) $operador['ventanilla'],
    ];
}

function cerrar_sesion(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

function operador_actual(): ?array
{
    return isset($_SESSION['operador']['id']) ? $_SESSION['operador'] : null;
}

function require_login(): array
{
    $operador = operador_actual();
    if ($operador === null) {
        set_flash('Inicia sesión para entrar al panel.', 'error');
        redirect('login.php');
    }
    return $operador;
}

function es_admin(): bool
{
    $operador = operador_actual();
    return $operador !== null && $operador['rol'] === 'admin';
}

function require_admin(): array
{
    $operador = require_login();
    if (es_admin()) {
        return $operador;
    }

    http_response_code(403);
    $pageTitle = 'Acceso denegado';
    require __DIR__ . '/views/header.php';
    ?>
    <main class="max-w-6xl mx-auto w-full px-4 py-8">
      <div class="max-w-md mx-auto bg-white rounded-2xl shadow-sm border border-slate-200 p-8 text-center">
        <p class="text-6xl font-extrabold text-slate-300">403</p>
        <h1 class="text-xl font-bold mt-2">No tienes permiso para entrar aquí</h1>
        <p class="text-slate-500 mt-2">Sección solo disponible para administradores.</p>
        <a
          href="panel.php"
          class="inline-block mt-6 bg-indigo-600 hover:bg-indigo-700 text-white font-semibold px-4 py-2.5 rounded-xl transition">
          Volver al panel
        </a>
      </div>
    </main>
    <?php
    require __DIR__ . '/views/footer.php';
    exit;
}
