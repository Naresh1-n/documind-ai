<?php

namespace App\Repositories\Contracts;

use App\Models\Document;
use App\Models\DocumentChunk;

interface DocumentRepositoryInterface
{
    public function create(array $data): Document;
    public function findForUser(int $userId, int $perPage = 20): \Illuminate\Pagination\LengthAwarePaginator;
    public function findWithChunks(int $id): ?Document;
}
