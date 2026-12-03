<?php

declare(strict_types=1);

namespace App\Auth;

use App\Support\Csrf;
use App\Support\Session;
use PDO;

/**
 * Servicio de autenticación cerrada (sin registro público) y consulta de permisos.
 */
final class AuthService
{
    private const SESSION_USER_KEY = 'auth_user';
    private ?array $cachedUser = null;
    private bool $userResolved = false;

    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * @return array{ok: bool, message: string, user?: array<string, mixed>}
     */
    public function attempt(string $identifier, string $password): array
    {
        $cleanId = trim($identifier);
        if ($cleanId === '' || $password === '') {
            return ['ok' => false, 'message' => 'Ingresa tu usuario/correo y contraseña.'];
        }

        $stmt = $this->pdo->prepare(
            'SELECT id, nombre_completo, usuario, email, password_hash, rol, activo
             FROM usuarios
             WHERE usuario = :usuario OR email = :email
             LIMIT 1'
        );
        $stmt->execute([
            ':usuario' => $cleanId,
            ':email' => $cleanId,
        ]);
        $row = $stmt->fetch();

        if (!$row || (int) $row['activo'] !== 1 || !password_verify($password, (string) $row['password_hash'])) {
            return ['ok' => false, 'message' => 'Credenciales inválidas o usuario inactivo.'];
        }

        $update = $this->pdo->prepare('UPDATE usuarios SET ultimo_acceso = CURRENT_TIMESTAMP WHERE id = :id');
        $update->execute([':id' => (int) $row['id']]);

        $user = [
            'id' => (int) $row['id'],
            'nombre_completo' => (string) $row['nombre_completo'],
            'usuario' => (string) $row['usuario'],
            'email' => (string) $row['email'],
            'rol' => (string) $row['rol'],
        ];

        Session::regenerate();
        Csrf::regenerate();
        $_SESSION[self::SESSION_USER_KEY] = $user;

        $this->cachedUser = $user;
        $this->userResolved = true;

        return ['ok' => true, 'message' => 'Sesión iniciada.', 'user' => $user];
    }

    /** @return array<string, mixed>|null */
    public function user(): ?array
    {
        if ($this->userResolved) {
            return $this->cachedUser;
        }

        $this->userResolved = true;
        $sessionUser = $_SESSION[self::SESSION_USER_KEY] ?? null;

        if (!is_array($sessionUser) || empty($sessionUser['id'])) {
            $this->cachedUser = null;
            return null;
        }

        // Revalidar en base de datos para bloquear cuentas desactivadas en caliente
        $stmt = $this->pdo->prepare(
            'SELECT id, nombre_completo, usuario, email, rol, activo
             FROM usuarios
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => (int) $sessionUser['id']]);
        $row = $stmt->fetch();

        if (!$row || (int) $row['activo'] !== 1) {
            $this->logout();
            $this->cachedUser = null;
            return null;
        }

        $freshUser = [
            'id' => (int) $row['id'],
            'nombre_completo' => (string) $row['nombre_completo'],
            'usuario' => (string) $row['usuario'],
            'email' => (string) $row['email'],
            'rol' => (string) $row['rol'],
        ];
        $_SESSION[self::SESSION_USER_KEY] = $freshUser;
        $this->cachedUser = $freshUser;

        return $this->cachedUser;
    }

    public function check(): bool
    {
        return $this->user() !== null;
    }

    public function logout(): void
    {
        unset($_SESSION[self::SESSION_USER_KEY]);
        $this->cachedUser = null;
        $this->userResolved = true;
        Session::regenerate();
        Csrf::regenerate();
    }

    /** @return list<int> */
    public function assignedProjectIds(int $userId): array
    {
        $stmt = $this->pdo->prepare('SELECT proyecto_id FROM usuario_proyectos WHERE usuario_id = :uid');
        $stmt->execute([':uid' => $userId]);
        $rows = $stmt->fetchAll();

        return array_map(static fn (array $r): int => (int) $r['proyecto_id'], $rows);
    }

    public function canAccessProject(array $user, int $projectId): bool
    {
        $role = (string) ($user['rol'] ?? '');
        if ($role === Roles::ADMIN || $role === Roles::VISUALIZADOR) {
            return true;
        }

        if ($role === Roles::SUPERVISOR || $role === Roles::OPERADOR) {
            return in_array($projectId, $this->assignedProjectIds((int) $user['id']), true);
        }

        return false;
    }
}
