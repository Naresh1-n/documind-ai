<?php

namespace App\Repositories;

use App\Models\Document;
use App\Repositories\Contracts\DocumentRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;

class DocumentRepository implements DocumentRepositoryInterface
{
    public function create(array $data): Document
    {
        return Document::create($data);
    }

    public function findForUser(int $userId, int $perPage = 20): LengthAwarePaginator
    {
        return Document::forUser($userId)
            ->latest()
            ->paginate($perPage);
    }

    public function findWithChunks(int $id): ?Document
    {
        return Document::with('chunks')->find($id);
    }
}
