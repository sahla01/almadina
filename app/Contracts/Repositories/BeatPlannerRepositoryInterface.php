<?php

namespace App\Contracts\Repositories;

use Illuminate\Support\Collection;

interface BeatPlannerRepositoryInterface
{
    public function salesmen(): Collection;

    public function planFor(int $salesmanId, string $date): array;
}
