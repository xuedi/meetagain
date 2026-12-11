<?php declare(strict_types=1);

namespace App\Comment;

use InvalidArgumentException;

final class InvalidContentException extends InvalidArgumentException
{
    public const string REASON_EMPTY = 'empty';
    public const string REASON_TOO_LONG = 'too_long';
    public const string REASON_FILE_TYPE = 'file_type';
    public const string REASON_FILE_SIZE = 'file_size';
    public const string REASON_FILE_COUNT = 'file_count';
    public const string REASON_UPLOAD_BUDGET = 'upload_budget';

    public function __construct(
        public readonly string $reason,
    ) {
        parent::__construct('Comment content rejected: ' . $reason);
    }
}
