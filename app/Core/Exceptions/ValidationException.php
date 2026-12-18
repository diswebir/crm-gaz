<?php

declare(strict_types=1);

namespace App\Core\Exceptions;

class ValidationException extends HttpException
{
    /** @param array<string, string[]> $errors */
    public function __construct(
        private readonly array $errors,
        string $message = 'اطلاعات واردشده معتبر نیست.'
    ) {
        parent::__construct(422, $message, 'VALIDATION_ERROR');
    }

    /** @return array<string, string[]> */
    public function errors(): array
    {
        return $this->errors;
    }
}
