<?php

declare(strict_types=1);

namespace App\Career\Support;

use App\Core\Database;

/**
 * Vlastnictví kariéry (ADR-2). user_id vždy pochází z ověřené session/tokenu,
 * career_id z URL se bez něj nikdy nepoužije.
 */
final class CareerAccess
{
    public function __construct(private readonly Database $careerDb)
    {
    }

    /** @return array<string, mixed> */
    public function own(int $userId, string $publicId, bool $forUpdate = false): array
    {
        if ($userId < 1 || !preg_match('/^[a-f0-9]{24}$/', $publicId)) {
            throw CareerException::notFound();
        }
        $row = $this->careerDb->fetch(
            'SELECT * FROM career_saves WHERE public_id = ? AND user_id = ? AND status = \'active\'' . ($forUpdate ? ' FOR UPDATE' : ''),
            [$publicId, $userId]
        );

        return $row ?? throw CareerException::notFound();
    }
}
