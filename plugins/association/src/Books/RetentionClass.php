<?php declare(strict_types=1);

namespace Plugin\Association\Books;

final class RetentionClass
{
    public const string BOOKS = 'books';
    public const string VOUCHERS = 'vouchers';
    public const string LETTERS = 'letters';

    public const array ALL = [self::BOOKS, self::VOUCHERS, self::LETTERS];
}
