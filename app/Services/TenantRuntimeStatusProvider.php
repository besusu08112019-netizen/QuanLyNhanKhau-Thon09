<?php

namespace App\Services;

interface TenantRuntimeStatusProvider
{
    public function statusForHost(string $host): array;

    public function platformMaintenance(): array;
}
