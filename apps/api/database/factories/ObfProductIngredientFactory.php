<?php

namespace Database\Factories;

use App\Models\ObfProduct;
use App\Models\ObfProductIngredient;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ObfProductIngredient> SYNTHETIC rows only. */
class ObfProductIngredientFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['obf_product_id' => ObfProduct::factory(), 'position' => 1, 'name' => 'Synthetic ingredient', 'tag' => null];
    }
}
