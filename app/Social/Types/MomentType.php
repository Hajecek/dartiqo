<?php

declare(strict_types=1);

namespace App\Social\Types;

use App\Repositories\MomentRepository;
use App\Social\SocialPayload;
use InvalidArgumentException;

final class MomentType extends AbstractType
{
    public function kind(): string
    {
        return 'moment';
    }

    public function validate(array $input, string $body): array
    {
        $momentId = strtolower((string) ($input['momentId'] ?? ''));
        if (!SocialPayload::isUuid($momentId)) {
            throw new InvalidArgumentException('Chybí Moment ke sdílení.');
        }

        return ['moment_id' => $momentId];
    }

    public function fill(array &$row, array $data, CreateContext $ctx): void
    {
        $moment = $ctx->people->moment($ctx->authorId, (string) $data['moment_id']);
        if ($moment === null) {
            throw new InvalidArgumentException('Moment na serveru není. Nech ho nejdřív uložit.');
        }
        $row['moment_client_id'] = $moment['client_id'];
        $row['moment_snapshot'] = json_encode(MomentRepository::present($moment), JSON_UNESCAPED_UNICODE);
    }

    public function present(array $row, PresentContext $ctx): array
    {
        if ($row['moment_snapshot'] === null) {
            return [];
        }
        $moment = json_decode((string) $row['moment_snapshot'], true) ?: [];
        $files = $ctx->media[$row['author_id'] . ':' . $row['moment_client_id']] ?? ['video' => false, 'thumbnail' => false];
        $moment['hasVideo'] = $files['video'];
        $moment['hasThumbnail'] = $files['thumbnail'];

        return ['moment' => $moment];
    }
}
