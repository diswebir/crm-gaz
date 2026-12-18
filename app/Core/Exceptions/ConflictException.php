<?php

declare(strict_types=1);

namespace App\Core\Exceptions;

class ConflictException extends HttpException
{
    public function __construct(string $message = 'این عملیات به دلیل تعارض با وضعیت فعلی قابل انجام نیست.')
    {
        parent::__construct(409, $message, 'CONFLICT');
    }
}
