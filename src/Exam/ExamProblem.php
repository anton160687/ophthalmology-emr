<?php

declare(strict_types=1);

namespace App\Exam;

use Symfony\Component\HttpKernel\Exception\HttpException;

final class ExamProblem extends HttpException
{
    /** @param array<string, string> $fields */
    public function __construct(int $status, string $message, public readonly array $fields = [])
    {
        parent::__construct($status, $message);
    }
}
