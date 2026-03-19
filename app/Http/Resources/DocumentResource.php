<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DocumentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                  => $this->id,
            'name'                => $this->name,
            'mime_type'           => $this->mime_type,
            'file_size'           => $this->file_size,
            'file_size_formatted' => $this->file_size_formatted,
            'status'              => $this->status,
            'chunk_count'         => $this->chunk_count,
            'processed_at'        => $this->processed_at?->toISOString(),
            'created_at'          => $this->created_at->toISOString(),
        ];
    }
}
