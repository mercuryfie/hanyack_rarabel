<?php

namespace App\DTOs;

use JsonSerializable;

/**
 * Port of CI4 App\DTOs\ResultDTO (+ BaseDTO).
 * Serialises to the JSON contract the front-end expects: {"result", "info", "message"}.
 */
final class ResultDTO implements JsonSerializable
{
    public function __construct(
        public string $result,
        public mixed $info,
        public string $message = '',
    ) {
    }

    public static function success(mixed $info = null): self
    {
        return new self('ok', $info, '');
    }

    public static function fail(string $result = 'error', mixed $info = null, string $msg = ''): self
    {
        return new self($result, $info, $msg);
    }

    public function jsonSerialize(): array
    {
        return ['result' => $this->result, 'info' => $this->info, 'message' => $this->message];
    }
}
