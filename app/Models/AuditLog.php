<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/** Append-only: rows can be created but never changed or removed. */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['old_values' => 'array', 'new_values' => 'array', 'meta' => 'array'];
    }

    public function save(array $options = []): bool
    {
        if ($this->exists) {
            throw new LogicException('Audit log rows are append-only.');
        }

        return parent::save($options);
    }

    public function delete(): never
    {
        throw new LogicException('Audit log rows are append-only.');
    }

    public function forceDelete(): never
    {
        throw new LogicException('Audit log rows are append-only.');
    }

    public static function destroy($ids): never
    {
        throw new LogicException('Audit log rows are append-only.');
    }

    public function scopeForProject($query, int $projectId)
    {
        return $query->where('project_id', $projectId);
    }
}
