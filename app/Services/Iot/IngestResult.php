<?php

namespace App\Services\Iot;

use App\Models\General\MqttLog;

final class IngestResult
{
    public const STORED          = 'stored';
    public const INVALID_FORMAT  = 'invalid_format';
    public const UNKNOWN_DEVICE  = 'unknown_device';
    public const INVALID_VALUES  = 'invalid_values';

    private function __construct(
        public readonly string $status,
        public readonly ?MqttLog $log = null,
        public readonly array $errors = [],
    ) {}

    public static function stored(MqttLog $log): self { return new self(self::STORED, $log); }
    public static function invalidFormat(): self { return new self(self::INVALID_FORMAT); }
    public static function unknownDevice(): self { return new self(self::UNKNOWN_DEVICE); }
    public static function invalidValues(array $errors): self { return new self(self::INVALID_VALUES, null, $errors); }

    public function ok(): bool
    {
        return $this->status === self::STORED;
    }
}
