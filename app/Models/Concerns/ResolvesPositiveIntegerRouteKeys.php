<?php

namespace App\Models\Concerns;

use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * Makes malformed or out-of-range bigint keys resolve to no record (404) instead of failing PostgreSQL's cast.
 * Covers implicit route binding and Filament's {record} binding, which both call resolveRouteBindingQuery().
 */
trait ResolvesPositiveIntegerRouteKeys
{
    /**
     * @param  Model|Builder|Relation  $query
     * @param  mixed  $value
     * @param  string|null  $field
     * @return Model|Builder|Relation
     */
    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        if (($field ?? $this->getRouteKeyName()) === $this->getKeyName()) {
            $key = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

            if ($key === false || (string) $key !== (string) $value) {
                return $query->whereRaw('1 = 0');
            }
        }

        return parent::resolveRouteBindingQuery($query, $value, $field);
    }
}
