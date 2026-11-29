<?php

namespace SQLiteHub\Laravel\Platform;

use RuntimeException;

/** An error from the SQLiteHub platform API: its code (see https://sqlitehub.in/docs/errors), HTTP status and docs link. */
class PlatformException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 0,
        public readonly ?string $docs = null,
    ) {
        parent::__construct($message);
    }
}
