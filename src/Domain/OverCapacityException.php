<?php

declare(strict_types=1);

namespace VenueFlow\Core\Domain;

final class OverCapacityException extends \RuntimeException
{
    public function __construct(int $slotId, int $requested)
    {
        parent::__construct(
            "Cannot reserve {$requested} cupos for slot {$slotId}: capacity exceeded."
        );
    }
}
