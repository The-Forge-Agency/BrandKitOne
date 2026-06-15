<?php

namespace App\Models;

use Database\Factories\GenerationFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Generation extends Model
{
    /** @use HasFactory<GenerationFactory> */
    use HasFactory;

    use HasUuids;

    protected $fillable = [
        'uuid',
        'brand_name',
        'original_filename',
        'original_mime',
        'source_format',
        'palette',
        'zip_filename',
        'zip_size',
    ];

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'palette' => 'array',
            'zip_size' => 'integer',
        ];
    }

    public function storageDir(): string
    {
        return storage_path("app/tmp/{$this->uuid}");
    }
}
