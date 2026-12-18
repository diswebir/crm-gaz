<?php

declare(strict_types=1);

namespace App\Core\Exceptions;

class NotFoundException extends HttpException
{
    public function __construct(string $message = 'مورد درخواستی یافت نشد یا به آن دسترسی ندارید.')
    {
        parent::__construct(404, $message, 'NOT_FOUND');
    }
}
