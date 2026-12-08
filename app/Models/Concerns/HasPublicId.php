<?php

namespace App\Models\Concerns;

trait HasPublicId
{
    protected static function bootHasPublicId(): void
    {
        static::creating(function ($model) {
            $model->public_id ??= bin2hex(random_bytes(16));
        });
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        // Previously shared URLs used the numeric primary key.
        if ($field === null && (string) (int) $value === (string) $value && (int) $value > 0) {
            $field = $this->getKeyName();
        }

        return parent::resolveRouteBindingQuery($query, $value, $field);
    }
}
