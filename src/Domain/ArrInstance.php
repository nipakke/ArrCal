<?php

declare(strict_types=1);

namespace ArrCal\Domain;

final readonly class ArrInstance
{
    public function __construct(
        public string $id,
        public ArrInstanceType $type,
        public ?string $label,
        public ?string $url,
        public ?string $publicUrl,
        #[\SensitiveParameter]
        public ?string $apiKey,
        public ?string $error,
    ) {}

    public function isEnabled(): bool
    {
        return $this->error === null;
    }
}
