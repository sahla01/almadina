<?php
 
namespace App\Contracts\Repositories;
 
use App\Models\Branch;
use Illuminate\Pagination\LengthAwarePaginator;
 
interface BranchRepositoryInterface
{
    public function paginate(string $search, string $status, int $page, int $perPage): LengthAwarePaginator;
 
    public function stats(): array;
 
    public function nextCode(): string;
 
    public function create(array $attributes): Branch;
 
    public function update(Branch $branch, array $attributes): Branch;
 
    public function delete(Branch $branch): void;
}