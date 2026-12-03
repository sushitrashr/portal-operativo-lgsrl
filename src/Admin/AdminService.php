<?php

declare(strict_types=1);

namespace App\Admin;

use App\Auth\Roles;
use PDO;
use Throwable;

/**
 * Lógica de negocio y persistencia exclusiva para el rol admin:
 * usuarios/asignaciones, proyectos/estados y catálogo de equipos.
 */
final class AdminService
{
    public const PROJECT_STATES = ['activo', 'pendiente', 'pausado', 'cerrado'];
    public const EQUIPMENT_TYPES = ['maquinaria_pesada', 'transporte', 'chancado', 'auxiliar'];

    public function __construct(private readonly PDO $pdo)
    {
    }

    /** @return list<array<string, mixed>> */
    public function listUsers(): array
    {
        $users = $this->pdo->query(
            'SELECT id, nombre_completo, usuario, email, rol, activo, ultimo_acceso
             FROM usuarios
             ORDER BY id ASC'
        )->fetchAll();

        $assignStmt = $this->pdo->query(
            'SELECT up.usuario_id, p.id AS proyecto_id, p.codigo, p.nombre
             FROM usuario_proyectos up
             INNER JOIN proyectos p ON p.id = up.proyecto_id
             ORDER BY p.nombre ASC'
        );
        $byUser = [];
        foreach ($assignStmt->fetchAll() as $row) {
            $uid = (int) $row['usuario_id'];
            $byUser[$uid][] = [
                'id' => (int) $row['proyecto_id'],
                'codigo' => (string) $row['codigo'],
                'nombre' => (string) $row['nombre'],
            ];
        }

        foreach ($users as &$u) {
            $uid = (int) $u['id'];
            $u['proyectos'] = $byUser[$uid] ?? [];
            $u['proyecto_ids'] = array_map(static fn (array $p): int => $p['id'], $u['proyectos']);
        }
        unset($u);

        return $users;
    }

    /** @return array<string, mixed>|null */
    public function findUser(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, nombre_completo, usuario, email, rol, activo
             FROM usuarios
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $user = $stmt->fetch();
        if (!$user) {
            return null;
        }

        $pStmt = $this->pdo->prepare('SELECT proyecto_id FROM usuario_proyectos WHERE usuario_id = :uid');
        $pStmt->execute([':uid' => $id]);
        $user['proyecto_ids'] = array_map(static fn (array $r): int => (int) $r['proyecto_id'], $pStmt->fetchAll());

        return $user;
    }

    /**
     * @param array<string, mixed> $data
     * @return array{ok: bool, message: string, id?: int}
     */
    public function createUser(array $data, int $adminId): array
    {
        $nombre = trim((string) ($data['nombre_completo'] ?? ''));
        $usuario = trim((string) ($data['usuario'] ?? ''));
        $email = trim((string) ($data['email'] ?? ''));
        $password = (string) ($data['password'] ?? '');
        $rol = trim((string) ($data['rol'] ?? ''));
        $activo = !empty($data['activo']) ? 1 : 0;
        $projectIds = $this->normalizeProjectIds($data['proyecto_ids'] ?? []);

        if ($nombre === '' || $usuario === '' || $email === '' || $password === '') {
            return ['ok' => false, 'message' => 'Completa nombre, usuario, correo y contraseña.'];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'message' => 'El correo electrónico no tiene un formato válido.'];
        }
        if (strlen($password) < 8) {
            return ['ok' => false, 'message' => 'La contraseña debe tener al menos 8 caracteres.'];
        }
        if (!Roles::isValid($rol)) {
            return ['ok' => false, 'message' => 'Rol seleccionado no válido.'];
        }
        if ($this->userDuplicateExists($usuario, $email, null)) {
            return ['ok' => false, 'message' => 'El nombre de usuario o correo ya está registrado.'];
        }

        try {
            $this->pdo->beginTransaction();

            $stmt = $this->pdo->prepare(
                'INSERT INTO usuarios (nombre_completo, usuario, email, password_hash, rol, activo, creado_por)
                 VALUES (:nombre, :usuario, :email, :hash, :rol, :activo, :creado_por)'
            );
            $stmt->execute([
                ':nombre' => $nombre,
                ':usuario' => $usuario,
                ':email' => $email,
                ':hash' => password_hash($password, PASSWORD_BCRYPT),
                ':rol' => $rol,
                ':activo' => $activo,
                ':creado_por' => $adminId,
            ]);

            $newId = (int) $this->pdo->lastInsertId();
            $this->syncUserProjects($newId, $projectIds, $adminId);
            $this->pdo->commit();

            return ['ok' => true, 'message' => 'Usuario creado correctamente.', 'id' => $newId];
        } catch (Throwable) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return ['ok' => false, 'message' => 'No se pudo guardar el usuario.'];
        }
    }

    /**
     * @param array<string, mixed> $data
     * @return array{ok: bool, message: string}
     */
    public function updateUser(int $id, array $data, int $currentAdminId): array
    {
        $existing = $this->findUser($id);
        if ($existing === null) {
            return ['ok' => false, 'message' => 'Usuario no encontrado.'];
        }

        $nombre = trim((string) ($data['nombre_completo'] ?? ''));
        $usuario = trim((string) ($data['usuario'] ?? ''));
        $email = trim((string) ($data['email'] ?? ''));
        $password = (string) ($data['password'] ?? '');
        $rol = trim((string) ($data['rol'] ?? ''));
        $activo = !empty($data['activo']) ? 1 : 0;
        $projectIds = $this->normalizeProjectIds($data['proyecto_ids'] ?? []);

        if ($nombre === '' || $usuario === '' || $email === '') {
            return ['ok' => false, 'message' => 'Nombre, usuario y correo son obligatorios.'];
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'message' => 'El correo electrónico no tiene un formato válido.'];
        }
        if ($password !== '' && strlen($password) < 8) {
            return ['ok' => false, 'message' => 'Si cambias la contraseña, debe tener al menos 8 caracteres.'];
        }
        if (!Roles::isValid($rol)) {
            return ['ok' => false, 'message' => 'Rol seleccionado no válido.'];
        }
        if ($id === $currentAdminId && ($rol !== Roles::ADMIN || $activo !== 1)) {
            return ['ok' => false, 'message' => 'No puedes quitarte el rol admin ni desactivar tu propia cuenta en sesión.'];
        }
        if ($this->userDuplicateExists($usuario, $email, $id)) {
            return ['ok' => false, 'message' => 'Otro usuario ya utiliza ese nombre de usuario o correo.'];
        }

        try {
            $this->pdo->beginTransaction();

            if ($password !== '') {
                $stmt = $this->pdo->prepare(
                    'UPDATE usuarios
                     SET nombre_completo = :nombre, usuario = :usuario, email = :email,
                         password_hash = :hash, rol = :rol, activo = :activo
                     WHERE id = :id'
                );
                $stmt->execute([
                    ':nombre' => $nombre,
                    ':usuario' => $usuario,
                    ':email' => $email,
                    ':hash' => password_hash($password, PASSWORD_BCRYPT),
                    ':rol' => $rol,
                    ':activo' => $activo,
                    ':id' => $id,
                ]);
            } else {
                $stmt = $this->pdo->prepare(
                    'UPDATE usuarios
                     SET nombre_completo = :nombre, usuario = :usuario, email = :email,
                         rol = :rol, activo = :activo
                     WHERE id = :id'
                );
                $stmt->execute([
                    ':nombre' => $nombre,
                    ':usuario' => $usuario,
                    ':email' => $email,
                    ':rol' => $rol,
                    ':activo' => $activo,
                    ':id' => $id,
                ]);
            }

            $this->syncUserProjects($id, $projectIds, $currentAdminId);
            $this->pdo->commit();

            return ['ok' => true, 'message' => 'Usuario actualizado correctamente.'];
        } catch (Throwable) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            return ['ok' => false, 'message' => 'No se pudo actualizar el usuario.'];
        }
    }

    /** @return list<array<string, mixed>> */
    public function listProjects(): array
    {
        return $this->pdo->query(
            'SELECT p.id, p.nombre, p.codigo, p.ubicacion, p.estado, p.fecha_inicio, p.fecha_fin_estimada,
                    u.nombre_completo AS creador
             FROM proyectos p
             LEFT JOIN usuarios u ON u.id = p.creado_por
             ORDER BY p.id ASC'
        )->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function findProject(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, nombre, codigo, ubicacion, estado, fecha_inicio, fecha_fin_estimada
             FROM proyectos
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /**
     * @param array<string, mixed> $data
     * @return array{ok: bool, message: string, id?: int}
     */
    public function createProject(array $data, int $adminId): array
    {
        $nombre = trim((string) ($data['nombre'] ?? ''));
        $codigo = strtoupper(trim((string) ($data['codigo'] ?? '')));
        $ubicacion = trim((string) ($data['ubicacion'] ?? ''));
        $estado = trim((string) ($data['estado'] ?? 'pendiente'));
        $fechaInicio = $this->normalizeDate($data['fecha_inicio'] ?? null);
        $fechaFin = $this->normalizeDate($data['fecha_fin_estimada'] ?? null);

        if ($nombre === '' || $codigo === '' || $ubicacion === '') {
            return ['ok' => false, 'message' => 'Nombre, código y ubicación del proyecto son obligatorios.'];
        }
        if (!in_array($estado, self::PROJECT_STATES, true)) {
            return ['ok' => false, 'message' => 'Estado de proyecto no válido.'];
        }
        if ($fechaInicio !== null && $fechaFin !== null && $fechaFin < $fechaInicio) {
            return ['ok' => false, 'message' => 'La fecha fin estimada no puede ser anterior a la fecha de inicio.'];
        }
        if ($this->projectCodeExists($codigo, null)) {
            return ['ok' => false, 'message' => 'Ya existe un proyecto con ese código.'];
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO proyectos (nombre, codigo, ubicacion, estado, fecha_inicio, fecha_fin_estimada, creado_por)
             VALUES (:nombre, :codigo, :ubicacion, :estado, :inicio, :fin, :creado_por)'
        );
        $stmt->execute([
            ':nombre' => $nombre,
            ':codigo' => $codigo,
            ':ubicacion' => $ubicacion,
            ':estado' => $estado,
            ':inicio' => $fechaInicio,
            ':fin' => $fechaFin,
            ':creado_por' => $adminId,
        ]);

        return ['ok' => true, 'message' => 'Proyecto creado correctamente.', 'id' => (int) $this->pdo->lastInsertId()];
    }

    /**
     * @param array<string, mixed> $data
     * @return array{ok: bool, message: string}
     */
    public function updateProject(int $id, array $data): array
    {
        if ($this->findProject($id) === null) {
            return ['ok' => false, 'message' => 'Proyecto no encontrado.'];
        }

        $nombre = trim((string) ($data['nombre'] ?? ''));
        $codigo = strtoupper(trim((string) ($data['codigo'] ?? '')));
        $ubicacion = trim((string) ($data['ubicacion'] ?? ''));
        $estado = trim((string) ($data['estado'] ?? 'pendiente'));
        $fechaInicio = $this->normalizeDate($data['fecha_inicio'] ?? null);
        $fechaFin = $this->normalizeDate($data['fecha_fin_estimada'] ?? null);

        if ($nombre === '' || $codigo === '' || $ubicacion === '') {
            return ['ok' => false, 'message' => 'Nombre, código y ubicación del proyecto son obligatorios.'];
        }
        if (!in_array($estado, self::PROJECT_STATES, true)) {
            return ['ok' => false, 'message' => 'Estado de proyecto no válido.'];
        }
        if ($fechaInicio !== null && $fechaFin !== null && $fechaFin < $fechaInicio) {
            return ['ok' => false, 'message' => 'La fecha fin estimada no puede ser anterior a la fecha de inicio.'];
        }
        if ($this->projectCodeExists($codigo, $id)) {
            return ['ok' => false, 'message' => 'Otro proyecto ya utiliza ese código.'];
        }

        $stmt = $this->pdo->prepare(
            'UPDATE proyectos
             SET nombre = :nombre, codigo = :codigo, ubicacion = :ubicacion,
                 estado = :estado, fecha_inicio = :inicio, fecha_fin_estimada = :fin
             WHERE id = :id'
        );
        $stmt->execute([
            ':nombre' => $nombre,
            ':codigo' => $codigo,
            ':ubicacion' => $ubicacion,
            ':estado' => $estado,
            ':inicio' => $fechaInicio,
            ':fin' => $fechaFin,
            ':id' => $id,
        ]);

        return ['ok' => true, 'message' => 'Proyecto actualizado correctamente.'];
    }

    /** @return array{ok: bool, message: string} */
    public function changeProjectState(int $id, string $estado): array
    {
        $cleanState = trim($estado);
        if (!in_array($cleanState, self::PROJECT_STATES, true)) {
            return ['ok' => false, 'message' => 'Estado no permitido.'];
        }

        if ($this->findProject($id) === null) {
            return ['ok' => false, 'message' => 'Proyecto no encontrado.'];
        }

        $stmt = $this->pdo->prepare('UPDATE proyectos SET estado = :estado WHERE id = :id');
        $stmt->execute([
            ':estado' => $cleanState,
            ':id' => $id,
        ]);

        return ['ok' => true, 'message' => 'Estado del proyecto actualizado a ' . $cleanState . '.'];
    }

    /** @return list<array<string, mixed>> */
    public function listEquipment(): array
    {
        return $this->pdo->query(
            'SELECT e.id, e.proyecto_id, e.codigo_interno, e.nombre_modelo, e.tipo_equipo,
                    e.requiere_telemetria, e.activo, p.nombre AS proyecto_nombre, p.codigo AS proyecto_codigo
             FROM equipos e
             LEFT JOIN proyectos p ON p.id = e.proyecto_id
             ORDER BY e.id ASC'
        )->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function findEquipment(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, proyecto_id, codigo_interno, nombre_modelo, tipo_equipo, requiere_telemetria, activo
             FROM equipos
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();

        return $row ?: null;
    }

    /**
     * @param array<string, mixed> $data
     * @return array{ok: bool, message: string, id?: int}
     */
    public function createEquipment(array $data): array
    {
        $proyectoId = $this->normalizeOptionalId($data['proyecto_id'] ?? null);
        $codigo = strtoupper(trim((string) ($data['codigo_interno'] ?? '')));
        $modelo = trim((string) ($data['nombre_modelo'] ?? ''));
        $tipo = trim((string) ($data['tipo_equipo'] ?? ''));
        $reqTelemetria = !empty($data['requiere_telemetria']) ? 1 : 0;
        $activo = !empty($data['activo']) ? 1 : 0;

        if ($codigo === '' || $modelo === '') {
            return ['ok' => false, 'message' => 'Código interno y modelo del equipo son obligatorios.'];
        }
        if (!in_array($tipo, self::EQUIPMENT_TYPES, true)) {
            return ['ok' => false, 'message' => 'Tipo de equipo no válido.'];
        }
        if ($proyectoId !== null && $this->findProject($proyectoId) === null) {
            return ['ok' => false, 'message' => 'El proyecto seleccionado no existe.'];
        }
        if ($this->equipmentCodeExists($codigo, null)) {
            return ['ok' => false, 'message' => 'Ya existe un equipo con ese código interno/placa.'];
        }

        $stmt = $this->pdo->prepare(
            'INSERT INTO equipos (proyecto_id, codigo_interno, nombre_modelo, tipo_equipo, requiere_telemetria, activo)
             VALUES (:pid, :codigo, :modelo, :tipo, :tel, :activo)'
        );
        $stmt->execute([
            ':pid' => $proyectoId,
            ':codigo' => $codigo,
            ':modelo' => $modelo,
            ':tipo' => $tipo,
            ':tel' => $reqTelemetria,
            ':activo' => $activo,
        ]);

        return ['ok' => true, 'message' => 'Equipo registrado correctamente.', 'id' => (int) $this->pdo->lastInsertId()];
    }

    /**
     * @param array<string, mixed> $data
     * @return array{ok: bool, message: string}
     */
    public function updateEquipment(int $id, array $data): array
    {
        if ($this->findEquipment($id) === null) {
            return ['ok' => false, 'message' => 'Equipo no encontrado.'];
        }

        $proyectoId = $this->normalizeOptionalId($data['proyecto_id'] ?? null);
        $codigo = strtoupper(trim((string) ($data['codigo_interno'] ?? '')));
        $modelo = trim((string) ($data['nombre_modelo'] ?? ''));
        $tipo = trim((string) ($data['tipo_equipo'] ?? ''));
        $reqTelemetria = !empty($data['requiere_telemetria']) ? 1 : 0;
        $activo = !empty($data['activo']) ? 1 : 0;

        if ($codigo === '' || $modelo === '') {
            return ['ok' => false, 'message' => 'Código interno y modelo del equipo son obligatorios.'];
        }
        if (!in_array($tipo, self::EQUIPMENT_TYPES, true)) {
            return ['ok' => false, 'message' => 'Tipo de equipo no válido.'];
        }
        if ($proyectoId !== null && $this->findProject($proyectoId) === null) {
            return ['ok' => false, 'message' => 'El proyecto seleccionado no existe.'];
        }
        if ($this->equipmentCodeExists($codigo, $id)) {
            return ['ok' => false, 'message' => 'Otro equipo ya utiliza ese código interno/placa.'];
        }

        $stmt = $this->pdo->prepare(
            'UPDATE equipos
             SET proyecto_id = :pid, codigo_interno = :codigo, nombre_modelo = :modelo,
                 tipo_equipo = :tipo, requiere_telemetria = :tel, activo = :activo
             WHERE id = :id'
        );
        $stmt->execute([
            ':pid' => $proyectoId,
            ':codigo' => $codigo,
            ':modelo' => $modelo,
            ':tipo' => $tipo,
            ':tel' => $reqTelemetria,
            ':activo' => $activo,
            ':id' => $id,
        ]);

        return ['ok' => true, 'message' => 'Equipo actualizado correctamente.'];
    }

    private function userDuplicateExists(string $usuario, string $email, ?int $excludeId): bool
    {
        $sql = 'SELECT id FROM usuarios WHERE (usuario = :u OR email = :e)';
        $params = [':u' => $usuario, ':e' => $email];
        if ($excludeId !== null) {
            $sql .= ' AND id != :id';
            $params[':id'] = $excludeId;
        }
        $sql .= ' LIMIT 1';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (bool) $stmt->fetchColumn();
    }

    private function projectCodeExists(string $codigo, ?int $excludeId): bool
    {
        $sql = 'SELECT id FROM proyectos WHERE codigo = :c';
        $params = [':c' => $codigo];
        if ($excludeId !== null) {
            $sql .= ' AND id != :id';
            $params[':id'] = $excludeId;
        }
        $sql .= ' LIMIT 1';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (bool) $stmt->fetchColumn();
    }

    private function equipmentCodeExists(string $codigo, ?int $excludeId): bool
    {
        $sql = 'SELECT id FROM equipos WHERE codigo_interno = :c';
        $params = [':c' => $codigo];
        if ($excludeId !== null) {
            $sql .= ' AND id != :id';
            $params[':id'] = $excludeId;
        }
        $sql .= ' LIMIT 1';
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return (bool) $stmt->fetchColumn();
    }

    /** @param list<int> $projectIds */
    private function syncUserProjects(int $userId, array $projectIds, int $assignedBy): void
    {
        $del = $this->pdo->prepare('DELETE FROM usuario_proyectos WHERE usuario_id = :uid');
        $del->execute([':uid' => $userId]);

        if ($projectIds === []) {
            return;
        }

        $ins = $this->pdo->prepare(
            'INSERT INTO usuario_proyectos (usuario_id, proyecto_id, asignado_por)
             VALUES (:uid, :pid, :by)'
        );
        foreach ($projectIds as $pid) {
            if ($this->findProject($pid) !== null) {
                $ins->execute([
                    ':uid' => $userId,
                    ':pid' => $pid,
                    ':by' => $assignedBy,
                ]);
            }
        }
    }

    /** @return list<int> */
    private function normalizeProjectIds(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }

        $ids = [];
        foreach ($raw as $val) {
            $id = (int) $val;
            if ($id > 0) {
                $ids[$id] = $id;
            }
        }

        return array_values($ids);
    }

    private function normalizeDate(mixed $raw): ?string
    {
        $str = trim((string) ($raw ?? ''));
        if ($str === '') {
            return null;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $str) !== 1) {
            return null;
        }

        return $str;
    }

    private function normalizeOptionalId(mixed $raw): ?int
    {
        $val = (int) ($raw ?? 0);
        return $val > 0 ? $val : null;
    }
}
