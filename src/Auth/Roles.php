<?php

declare(strict_types=1);

namespace App\Auth;

/**
 * Definición centralizada de roles operativos del portal.
 */
final class Roles
{
    public const ADMIN = 'admin';
    public const SUPERVISOR = 'supervisor';
    public const OPERADOR = 'operador';
    public const VISUALIZADOR = 'visualizador';

    /** @return list<string> */
    public static function all(): array
    {
        return [
            self::ADMIN,
            self::SUPERVISOR,
            self::OPERADOR,
            self::VISUALIZADOR,
        ];
    }

    /** @return list<string> */
    public static function fieldReporters(): array
    {
        return [
            self::ADMIN,
            self::SUPERVISOR,
            self::OPERADOR,
        ];
    }

    public static function isValid(string $role): bool
    {
        return in_array($role, self::all(), true);
    }

    public static function label(string $role): string
    {
        return match ($role) {
            self::ADMIN => 'Administrador',
            self::SUPERVISOR => 'Supervisor',
            self::OPERADOR => 'Operador',
            self::VISUALIZADOR => 'Visualizador (Solo Lectura)',
            default => 'Desconocido',
        };
    }
}
