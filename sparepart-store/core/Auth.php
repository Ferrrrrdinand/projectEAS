<?php
/**
 * Konteks aktor untuk audit log (REST API tidak memakai session/UI).
 */

declare(strict_types=1);

class Auth
{
    private static ?int $actorId = null;

    public static function setActor(?int $userId): void
    {
        self::$actorId = $userId !== null && $userId > 0 ? $userId : null;
    }

    public static function id(): ?int
    {
        return self::$actorId;
    }
}
