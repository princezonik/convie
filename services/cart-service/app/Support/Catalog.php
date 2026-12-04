<?php

namespace App\Support;

use App\Platform\Http\Internal;
use Illuminate\Support\Collection;

/** Current product data from product-service. */
class Catalog
{
    /** @return Collection<int, array> keyed by product id */
    public function lookup(array $ids): Collection
    {
        if (! $ids) {
            return collect();
        }

        $response = Internal::call('product', fn ($http) => $http->post('/api/internal/products/lookup', ['ids' => array_values(array_unique($ids))]));

        return collect($response->json('data'))->keyBy('id');
    }
}
