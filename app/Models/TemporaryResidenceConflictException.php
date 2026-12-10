<?php

namespace App\Models;

final class TemporaryResidenceConflictException extends \RuntimeException
{
    public function __construct(public readonly array $conflicts)
    {
        parent::__construct('Dữ liệu tạm trú đã thay đổi kể từ lúc xem trước.');
    }
}
